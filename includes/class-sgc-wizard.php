<?php
/**
 * First-run dashboard onboarding (Google → Growth Cloud → Profile → Refresh).
 * Also: site inventory helpers for Advisor (wp_inventory_core / site_inventory / brand_regex).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Wizard {

	/** Minimum Growth Cloud balance before onboarding lets the user start the AI site-profile build. */
	const MIN_CREDITS = 100;

	public static function init() {
		add_action( 'admin_post_shamgrco_wizard_start', array( __CLASS__, 'start_claude' ) );
		add_action( 'admin_post_shamgrco_wizard_cloud', array( __CLASS__, 'save_cloud_key' ) );
		add_action( 'admin_post_shamgrco_wizard_recheck_credits', array( __CLASS__, 'recheck_credits' ) );
	}

	/**
	 * Onboarding credit gate: Growth Cloud mode needs MIN_CREDITS before the profile build starts.
	 * Not applicable in direct mode (own Anthropic key) or without a Cloud key.
	 *
	 * @param bool $force Bypass the cached /v1/me balance.
	 * @return array{applies:bool,ok:bool,balance:?int,error:string,portal:string}
	 */
	public static function credits_gate( $force = false ) {
		$gate = array(
			'applies' => false,
			'ok'      => true,
			'balance' => null,
			'error'   => '',
			'portal'  => '',
		);
		if ( ! class_exists( 'SHAMGRCO_Settings' ) || ! class_exists( 'SHAMGRCO_Cloud' ) || 'cloud' !== SHAMGRCO_Settings::ai_mode() ) {
			return $gate;
		}
		$cs              = SHAMGRCO_Cloud::ui_status( $force );
		$gate['applies'] = true;
		$gate['balance'] = $cs['balance'];
		$gate['error']   = (string) $cs['error'];
		$gate['portal']  = (string) $cs['portal'];
		$gate['ok']      = ! empty( $cs['connected'] ) && null !== $cs['balance'] && (int) $cs['balance'] >= self::MIN_CREDITS;
		return $gate;
	}

	/** User-facing explanation for a failed credits_gate(). */
	public static function credits_gate_message( array $gate ) {
		if ( null === $gate['balance'] ) {
			return sprintf(
				/* translators: %s: error message */
				__( 'Could not check your Growth Cloud credits: %s', 'shambix-growth-console' ),
				'' !== $gate['error'] ? $gate['error'] : __( 'no balance returned', 'shambix-growth-console' )
			);
		}
		return sprintf(
			/* translators: 1: current credit balance, 2: minimum credits required */
			__( 'This site has %1$d Growth Cloud credits. At least %2$d are needed to build your site profile. Add credits in the portal, then check again.', 'shambix-growth-console' ),
			(int) $gate['balance'],
			self::MIN_CREDITS
		);
	}

	/** Force a fresh balance check from the wizard, then return to the dashboard. */
	public static function recheck_credits() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_wizard_recheck_credits' );
		self::credits_gate( true );
		wp_safe_redirect( admin_url( 'admin.php?page=shamgrco' ) );
		exit;
	}

	/** True when there is no profile, or the default/current is not ready. */
	public static function needs_setup() {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return false;
		}
		$ids = SHAMGRCO_Profiles::list_ids();
		if ( ! $ids ) {
			return true;
		}
		$pid = SHAMGRCO_Profiles::current();
		if ( ! $pid ) {
			$pid = SHAMGRCO_Profiles::default_id();
		}
		return ! SHAMGRCO_Profiles::is_ready( $pid );
	}

	/**
	 * Dashboard onboarding until Google, Cloud, ready profile, and first dashboard exist.
	 * @return bool
	 */
	public static function show_onboarding() {
		$st = self::setup_status();
		return empty( $st['complete'] );
	}

	/**
	 * Google + Growth Cloud + ready profile (steps 1–3). Dashboard commands stay hidden until this.
	 * @return bool
	 */
	public static function core_ready() {
		$st = self::setup_status();
		return ! empty( $st['google'] ) && ! empty( $st['cloud'] ) && ! empty( $st['profile'] );
	}

	/**
	 * Ordered setup flags for the dashboard wizard.
	 * @return array{google:bool,cloud:bool,profile:bool,data:bool,complete:bool,profile_id:string,profile_status:string}
	 */
	public static function setup_status() {
		// First-run: need saved matching GSC + Test OK (wizard OAuth auto-tests). Existing sites with dashboard data keep passing.
		$configured = class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::is_configured();
		$no_match   = class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::google_no_matching_gsc();
		$data       = (bool) SHAMGRCO_Store::mtime( 'dashboard' );
		$google     = $configured && ! $no_match && ( SHAMGRCO_Settings::google_test_ok() || $data );
		$cloud   = class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::ai_ready();
		$pid     = '';
		$status  = '';
		$profile = false;
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pid     = SHAMGRCO_Profiles::current() ? SHAMGRCO_Profiles::current() : SHAMGRCO_Profiles::default_id();
			$status  = $pid ? SHAMGRCO_Profiles::profile_status( $pid ) : '';
			$profile = (bool) ( $pid && SHAMGRCO_Profiles::is_ready( $pid ) );
		}
		$complete = $google && $cloud && $profile && $data;
		return array(
			'google'         => $google,
			'cloud'          => $cloud,
			'profile'        => $profile,
			'data'           => $data,
			'complete'       => $complete,
			'profile_id'     => $pid ? (string) $pid : '',
			'profile_status' => $status ? (string) $status : '',
		);
	}

	/** Suggest profile id from site host. */
	public static function suggest_id() {
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$id   = sanitize_key( preg_replace( '/\.[a-z]{2,}$/i', '', $host ) );
		return $id ? $id : 'site';
	}

	/**
	 * Call a WPML filter by tag (third-party hook; variable tag avoids PrefixAllGlobals).
	 *
	 * @param string $tag   WPML filter name.
	 * @param mixed  $value Default value.
	 * @param mixed  ...$args Extra arguments.
	 * @return mixed
	 */
	private static function wpml_filter( $tag, $value = null, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WPML third-party API hooks.
		return apply_filters( $tag, $value, ...$args );
	}

	/**
	 * Call a WPML action by tag (third-party hook; variable tag avoids PrefixAllGlobals).
	 *
	 * @param string $tag WPML action name.
	 * @param mixed  ...$args Arguments.
	 */
	private static function wpml_action( $tag, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WPML third-party API hooks.
		do_action( $tag, ...$args );
	}

	/**
	 * Run inventory queries across all WPML languages (admin AJAX is often EN-only).
	 *
	 * @param callable $fn
	 * @return mixed
	 */
	private static function with_all_languages( $fn ) {
		$prev     = null;
		$switched = false;
		if ( has_action( 'wpml_switch_language' ) ) {
			$prev = self::wpml_filter( 'wpml_current_language', null );
			self::wpml_action( 'wpml_switch_language', 'all' );
			$switched = true;
		}
		try {
			return call_user_func( $fn );
		} finally {
			if ( $switched ) {
				self::wpml_action( 'wpml_switch_language', $prev ? $prev : self::wpml_filter( 'wpml_default_language', null ) );
			}
		}
	}

	/**
	 * Default language front page + WPML translations (page IDs).
	 *
	 * @return int[]
	 */
	private static function front_page_ids() {
		static $ids = null;
		if ( null !== $ids ) {
			return $ids;
		}
		$ids   = array();
		$front = (int) get_option( 'page_on_front' );
		if ( ! $front ) {
			return $ids;
		}
		$ids[] = $front;
		$trid  = self::wpml_filter( 'wpml_element_trid', null, $front, 'post_page' );
		if ( $trid ) {
			$translations = self::wpml_filter( 'wpml_get_element_translations', null, $trid, 'post_page' );
			if ( is_array( $translations ) ) {
				foreach ( $translations as $t ) {
					if ( ! empty( $t->element_id ) ) {
						$ids[] = (int) $t->element_id;
					}
				}
			}
		}
		$langs = self::wpml_filter( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		if ( is_array( $langs ) ) {
			foreach ( array_keys( $langs ) as $code ) {
				$tid = (int) self::wpml_filter( 'wpml_object_id', $front, 'page', false, $code );
				if ( $tid ) {
					$ids[] = $tid;
				}
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		return $ids;
	}

	/**
	 * Public path for inventory / fingerprint. Front-page translations use the language home
	 * (/ and /it/), never the page slug (/it/home/), which redirects and is not the canonical.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return string Path or ''.
	 */
	public static function inventory_post_path( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		if ( 'page' !== $post->post_type ) {
			$path = SHAMGRCO_Collector::path( get_permalink( $post ) );
			return $path ? $path : '';
		}
		$front_ids = self::front_page_ids();
		if ( $front_ids && in_array( (int) $post->ID, $front_ids, true ) ) {
			$lang = self::wpml_filter(
				'wpml_element_language_code',
				null,
				array(
					'element_id'   => $post->ID,
					'element_type' => 'post_page',
				)
			);
			$def = self::wpml_filter( 'wpml_default_language', null );
			if ( $lang && $def && $lang !== $def && has_action( 'wpml_switch_language' ) ) {
				$prev = self::wpml_filter( 'wpml_current_language', null );
				self::wpml_action( 'wpml_switch_language', $lang );
				$path = SHAMGRCO_Collector::path( home_url( '/' ) );
				self::wpml_action( 'wpml_switch_language', $prev ? $prev : $def );
				if ( $path ) {
					return $path;
				}
				return '/' . sanitize_title( $lang ) . '/';
			}
			return '/';
		}
		$path = SHAMGRCO_Collector::path( get_permalink( $post ) );
		return $path ? $path : '';
	}

	/** Shared get_posts flags so inventory is not filtered to the current admin language. */
	private static function inventory_list_args( $extra = array() ) {
		$args = array_merge(
			array(
				'post_status'            => array( 'publish', 'future' ),
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			),
			$extra
		);
		// All languages without suppress_filters (prohibited by Plugin Check / VIP sniff).
		if ( defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_active_languages' ) ) {
			$args['lang'] = 'all';
		} elseif ( function_exists( 'pll_languages_list' ) ) {
			$args['lang'] = '';
		}
		return $args;
	}

	/**
	 * Decide Woo "catalog mode" (products shown, no real cart/checkout sales) from probe flags.
	 * Pure helper for inventory + offline tests (no WP calls).
	 *
	 * @param array $probe {
	 *     @type bool     $catalog_plugin
	 *     @type int|null $payments_enabled Count of enabled gateways; null = unknown.
	 *     @type bool     $has_cart_page
	 *     @type bool     $has_checkout_page
	 *     @type int      $product_count
	 *     @type int|null $completed_orders null = unknown.
	 * }
	 * @return array{catalog_mode:bool,signals:string[]}
	 */
	public static function decide_catalog_mode( $probe ) {
		$probe = is_array( $probe ) ? $probe : array();
		$signals = array();
		$plugin  = ! empty( $probe['catalog_plugin'] );
		$pay     = array_key_exists( 'payments_enabled', $probe ) ? $probe['payments_enabled'] : null;
		$cart    = ! empty( $probe['has_cart_page'] );
		$checkout = ! empty( $probe['has_checkout_page'] );
		$products = isset( $probe['product_count'] ) ? (int) $probe['product_count'] : 0;
		$orders   = array_key_exists( 'completed_orders', $probe ) ? $probe['completed_orders'] : null;

		if ( $plugin ) {
			$signals[] = 'catalog_plugin';
		}
		if ( null !== $pay && (int) $pay <= 0 ) {
			$signals[] = 'no_payment_gateways';
		}
		if ( ! $cart ) {
			$signals[] = 'no_cart_page';
		}
		if ( ! $checkout ) {
			$signals[] = 'no_checkout_page';
		}
		if ( null !== $orders && (int) $orders <= 0 && $products >= 10 ) {
			$signals[] = 'no_completed_orders';
		}

		$no_pay = in_array( 'no_payment_gateways', $signals, true );
		$no_co  = in_array( 'no_checkout_page', $signals, true ) || in_array( 'no_cart_page', $signals, true );
		// Do not use "zero completed orders" alone: a new live shop with cart/checkout/payments
		// would false-positive. Require no payments (and usually no cart/checkout) or a catalog plugin.
		$mode   = $plugin
			|| ( $no_pay && $no_co )
			|| ( $no_pay && count( $signals ) >= 2 );

		return array(
			'catalog_mode' => (bool) $mode,
			'signals'      => $signals,
		);
	}

	/**
	 * Enrich Woo inventory with catalog_mode / signals / payments (live WP only).
	 *
	 * @param array $woo Woo block from wp_inventory_core (active=true).
	 * @return array
	 */
	public static function enrich_woo_catalog_mode( $woo ) {
		$woo = is_array( $woo ) ? $woo : array();
		if ( empty( $woo['active'] ) || ! class_exists( 'WooCommerce' ) ) {
			return $woo;
		}

		$cart_id     = (int) get_option( 'woocommerce_cart_page_id' );
		$checkout_id = (int) get_option( 'woocommerce_checkout_page_id' );
		$woo['cart_page_id']     = $cart_id;
		$woo['checkout_page_id'] = $checkout_id;
		$woo['has_cart_page']     = $cart_id > 0 && 'publish' === get_post_status( $cart_id );
		$woo['has_checkout_page'] = $checkout_id > 0 && 'publish' === get_post_status( $checkout_id );

		$plugin = false;
		$plugin_ids = array();
		$checks = array(
			'yith-woocommerce-catalog-mode/init.php' => 'yith-catalog-mode',
			'yith-woocommerce-catalog-mode-premium/init.php' => 'yith-catalog-mode',
			'woocommerce-catalog-mode/woocommerce-catalog-mode.php' => 'woo-catalog-mode',
			'catalog-visibility-options/catalog-visibility-options.php' => 'catalog-visibility-options',
		);
		if ( ! function_exists( 'is_plugin_active' ) ) {
			$plug = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_readable( $plug ) ) {
				require_once $plug;
			}
		}
		if ( function_exists( 'is_plugin_active' ) ) {
			foreach ( $checks as $file => $id ) {
				if ( is_plugin_active( $file ) ) {
					$plugin       = true;
					$plugin_ids[] = $id;
				}
			}
		}
		if ( defined( 'YITH_WCTM' ) || defined( 'YITH_WCTM_PREMIUM' ) || class_exists( 'YITH_WCTM' ) ) {
			$plugin       = true;
			$plugin_ids[] = 'yith-catalog-mode';
		}
		$woo['catalog_plugins'] = array_values( array_unique( $plugin_ids ) );

		$payments_enabled = null;
		if ( function_exists( 'WC' ) ) {
			try {
				$wc = WC();
				if ( $wc && isset( $wc->payment_gateways ) && is_object( $wc->payment_gateways ) && method_exists( $wc->payment_gateways, 'payment_gateways' ) ) {
					$n = 0;
					foreach ( (array) $wc->payment_gateways->payment_gateways() as $gw ) {
						if ( is_object( $gw ) && isset( $gw->enabled ) && 'yes' === $gw->enabled ) {
							$n++;
						}
					}
					$payments_enabled = $n;
				}
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$payments_enabled = null;
			}
		}
		$woo['payments_enabled'] = $payments_enabled;

		$product_count = 0;
		$pc = wp_count_posts( 'product' );
		if ( is_object( $pc ) && isset( $pc->publish ) ) {
			$product_count = (int) $pc->publish;
		}
		$woo['product_count'] = $product_count;

		$completed_orders = null;
		if ( function_exists( 'wc_orders_count' ) ) {
			$completed_orders = (int) wc_orders_count( 'completed' );
		} elseif ( function_exists( 'wc_get_orders' ) ) {
			$completed_orders = (int) count(
				wc_get_orders(
					array(
						'status' => array( 'wc-completed' ),
						'limit'  => 1,
						'return' => 'ids',
					)
				)
			);
			// count() of limit 1 only proves 0 vs ≥1; enough for catalog signal.
			if ( $completed_orders > 0 ) {
				$completed_orders = 1;
			}
		}
		$woo['completed_orders'] = $completed_orders;

		$decided = self::decide_catalog_mode(
			array(
				'catalog_plugin'    => $plugin,
				'payments_enabled'  => $payments_enabled,
				'has_cart_page'     => ! empty( $woo['has_cart_page'] ),
				'has_checkout_page' => ! empty( $woo['has_checkout_page'] ),
				'product_count'     => $product_count,
				'completed_orders'  => $completed_orders,
			)
		);
		$woo['catalog_mode']    = ! empty( $decided['catalog_mode'] );
		$woo['catalog_signals'] = isset( $decided['signals'] ) ? $decided['signals'] : array();
		return $woo;
	}

	/**
	 * Soft-cap product_cat rows for inventory / profiling.
	 * Always keep every non-junk root (parent=0), then highest-count children until $cap.
	 * Ancestors of kept children are always included. Count-DESC alone would drop empty parents
	 * and over-promote hot leaf tech subcategories.
	 *
	 * @param array    $terms       Rows: id, slug, name, parent, count (+ optional path).
	 * @param int      $default_id  default_product_cat term id to skip.
	 * @param int      $cap         Soft max rows (default 200).
	 * @param string[] $junk_slugs  Optional override of Uncategorized-style slugs.
	 * @return array Selected rows with parent_slug + is_root filled.
	 */
	public static function select_woo_cat_terms( $terms, $default_id = 0, $cap = 200, $junk_slugs = null ) {
		if ( null === $junk_slugs ) {
			$junk_slugs = array( 'uncategorized', 'senza-categoria', 'sans-categorie', 'sin-categoria', 'unkategorisiert' );
		}
		$default_id = (int) $default_id;
		$cap        = max( 1, (int) $cap );
		$by_id      = array();
		foreach ( (array) $terms as $t ) {
			if ( ! is_array( $t ) || empty( $t['id'] ) ) {
				continue;
			}
			$id = (int) $t['id'];
			$by_id[ $id ] = array(
				'id'     => $id,
				'slug'   => (string) ( isset( $t['slug'] ) ? $t['slug'] : '' ),
				'name'   => (string) ( isset( $t['name'] ) ? $t['name'] : '' ),
				'parent' => (int) ( isset( $t['parent'] ) ? $t['parent'] : 0 ),
				'count'  => (int) ( isset( $t['count'] ) ? $t['count'] : 0 ),
				'path'   => (string) ( isset( $t['path'] ) ? $t['path'] : '' ),
			);
		}
		$usable = array();
		foreach ( $by_id as $id => $t ) {
			if ( $default_id && $id === $default_id ) {
				continue;
			}
			if ( in_array( $t['slug'], $junk_slugs, true ) ) {
				continue;
			}
			$usable[ $id ] = $t;
		}
		$roots = array();
		$kids  = array();
		foreach ( $usable as $id => $t ) {
			if ( 0 === (int) $t['parent'] ) {
				$roots[] = $t;
			} else {
				$kids[] = $t;
			}
		}
		usort(
			$roots,
			function ( $a, $b ) {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] - $a['count'];
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		usort(
			$kids,
			function ( $a, $b ) {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] - $a['count'];
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		$kept = array();
		foreach ( $roots as $t ) {
			$kept[ (int) $t['id'] ] = $t;
		}
		foreach ( $kids as $t ) {
			if ( count( $kept ) >= $cap ) {
				break;
			}
			$kid_id = (int) $t['id'];
			$kept[ $kid_id ] = $t;
			// Ensure ancestors of this child stay in the set (may push slightly over cap).
			$walk = (int) $t['parent'];
			$guard = 0;
			while ( $walk && isset( $by_id[ $walk ] ) && $guard < 20 ) {
				if ( ! isset( $kept[ $walk ] ) && isset( $usable[ $walk ] ) ) {
					$kept[ $walk ] = $usable[ $walk ];
				}
				$walk = (int) $by_id[ $walk ]['parent'];
				$guard++;
			}
		}
		$out = array_values( $kept );
		usort(
			$out,
			function ( $a, $b ) {
				$ar = ( 0 === (int) $a['parent'] ) ? 0 : 1;
				$br = ( 0 === (int) $b['parent'] ) ? 0 : 1;
				if ( $ar !== $br ) {
					return $ar - $br;
				}
				if ( (int) $a['parent'] !== (int) $b['parent'] ) {
					return (int) $a['parent'] - (int) $b['parent'];
				}
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] - $a['count'];
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		foreach ( $out as &$row ) {
			$pid = (int) $row['parent'];
			$row['parent_slug'] = ( $pid && isset( $by_id[ $pid ] ) ) ? $by_id[ $pid ]['slug'] : '';
			$row['is_root']     = ( 0 === $pid );
		}
		unset( $row );
		return $out;
	}

	/**
	 * WP-only gather (no HTTP): pages, menus with titles, Woo cats, path set.
	 * Always all languages (WPML) so AI Recheck stamp matches Dashboard drift checks.
	 *
	 * @return array{pages:array,menus:array,woocommerce:array,path_set:array}
	 */
	public static function wp_inventory_core() {
		return self::with_all_languages(
			function () {
				$pages    = array();
				$path_set = array( '/' => true );
				$posts    = get_posts(
					self::inventory_list_args(
						array(
							'post_type'      => 'page',
							'posts_per_page' => 60,
							'orderby'        => 'menu_order title',
							'order'          => 'ASC',
						)
					)
				);
				foreach ( $posts as $p ) {
					$path = self::inventory_post_path( $p );
					if ( ! $path ) {
						continue;
					}
					$path_set[ $path ] = true;
					$row               = array(
						'title'    => get_the_title( $p ),
						'path'     => $path,
						'modified' => substr( $p->post_modified, 0, 10 ),
						'status'   => ( 'future' === $p->post_status ) ? 'scheduled' : 'live',
					);
					if ( 'future' === $p->post_status ) {
						$row['publish_on'] = substr( $p->post_date, 0, 10 );
						$row['note']       = 'Will be published soon (scheduled); not live yet.';
					}
					$pages[] = $row;
				}

				$menus = array();
				$locs  = get_nav_menu_locations();
				if ( $locs ) {
					$n = 0;
					foreach ( $locs as $location => $menu_id ) {
						if ( $n >= 8 ) {
							break;
						}
						$menu  = wp_get_nav_menu_object( $menu_id );
						$items = wp_get_nav_menu_items( $menu_id );
						$row   = array(
							'location' => (string) $location,
							'name'     => $menu ? (string) $menu->name : '',
							'items'    => array(),
						);
						if ( $items ) {
							$i = 0;
							foreach ( $items as $it ) {
								if ( $i >= 25 || empty( $it->url ) ) {
									continue;
								}
								$path = SHAMGRCO_Collector::path( $it->url );
								if ( ! $path || 0 !== strpos( $path, '/' ) ) {
									continue;
								}
								if ( preg_match( '~^/([a-z]{2}(?:-[a-z]{2})?)/home/?$~i', $path, $m ) ) {
									$path = '/' . strtolower( $m[1] ) . '/';
								}
								$path_set[ $path ] = true;
								$row['items'][]    = array(
									'title' => isset( $it->title ) ? (string) $it->title : '',
									'path'  => $path,
								);
								$i++;
							}
						}
						$menus[] = $row;
						$n++;
					}
				}

				$woo = array( 'active' => false, 'shop_path' => '', 'cats' => array() );
				if ( class_exists( 'WooCommerce' ) ) {
					$woo['active'] = true;
					$shop_id       = (int) get_option( 'woocommerce_shop_page_id' );
					if ( $shop_id ) {
						$woo['shop_path'] = SHAMGRCO_Collector::path( get_permalink( $shop_id ) );
						if ( $woo['shop_path'] ) {
							$path_set[ $woo['shop_path'] ] = true;
						}
					}
					// Full product_cat tree, then soft-cap: all roots first, then hot children (not count-DESC alone).
					$cat_cap    = 200;
					$default_id = (int) get_option( 'default_product_cat', 0 );
					$terms      = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => false,
							'number'     => 0,
							'orderby'    => 'name',
							'order'      => 'ASC',
						)
					);
					if ( ! is_wp_error( $terms ) && $terms ) {
						$raw = array();
						foreach ( $terms as $t ) {
							$link = get_term_link( $t );
							$path = ( ! is_wp_error( $link ) ) ? SHAMGRCO_Collector::path( $link ) : '';
							$raw[] = array(
								'id'     => (int) $t->term_id,
								'slug'   => (string) $t->slug,
								'name'   => (string) $t->name,
								'parent' => (int) $t->parent,
								'count'  => (int) $t->count,
								'path'   => $path ? $path : '',
							);
						}
						$cats = self::select_woo_cat_terms( $raw, $default_id, $cat_cap );
						foreach ( $cats as $c ) {
							if ( ! empty( $c['path'] ) ) {
								$path_set[ $c['path'] ] = true;
							}
						}
						$woo['cats'] = $cats;
						if ( count( $raw ) > count( $cats ) ) {
							$woo['cats_truncated'] = true;
						}
					}
					$woo = self::enrich_woo_catalog_mode( $woo );
				}

				return array(
					'pages'       => $pages,
					'menus'       => $menus,
					'woocommerce' => $woo,
					'path_set'    => $path_set,
				);
			}
		);
	}

	/** Brand regex hint from site title / host. */
	public static function brand_regex() {
		$bits = array();
		$name = get_bloginfo( 'name' );
		if ( $name ) {
			$bits[] = preg_quote( $name, '/' );
		}
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$base = preg_replace( '/\.[a-z]{2,}$/i', '', $host );
		if ( $base && strlen( $base ) > 2 ) {
			$bits[] = preg_quote( $base, '/' );
		}
		return $bits ? implode( '|', array_unique( $bits ) ) : '';
	}

	/** Plugin/stack flags via class_exists / defined / function_exists (same spirit as Woo). */
	public static function plugin_flags() {
		$seo = self::seo_flag_probes();
		return array(
			'woocommerce'   => class_exists( 'WooCommerce' ),
			'wpml'          => defined( 'ICL_SITEPRESS_VERSION' ) || class_exists( 'SitePress' ),
			'polylang'      => defined( 'POLYLANG_VERSION' ) || function_exists( 'pll_languages_list' ),
			'acf'           => class_exists( 'ACF' ) || function_exists( 'acf_get_field_groups' ),
			'wpforms'       => class_exists( 'WPForms' ) || defined( 'WPFORMS_VERSION' ),
			'cf7'           => defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7' ),
			'gravityforms'  => class_exists( 'GFForms' ) || class_exists( 'GFCommon' ),
			'elementor'     => defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin' ),
			'yoast'         => ! empty( $seo['yoast'] ),
			'rank_math'     => ! empty( $seo['rank_math'] ),
			'aioseo'        => ! empty( $seo['aioseo'] ),
			'seopress'      => ! empty( $seo['seopress'] ),
		);
	}

	/**
	 * SEO plugin probes (one writer for flags + seo_plugin).
	 *
	 * @return array<string,bool>
	 */
	private static function seo_flag_probes() {
		return array(
			'yoast'     => defined( 'WPSEO_VERSION' ),
			'rank_math' => class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ),
			'aioseo'    => defined( 'AIOSEO_VERSION' ) || class_exists( 'AIOSEO\\Plugin' ),
			'seopress'  => defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_init' ),
		);
	}

	/**
	 * Primary active SEO plugin for UI copy, or null.
	 * Priority: Yoast → Rank Math → AIOSEO → SEOPress.
	 *
	 * @return array{id:string,label:string}|null
	 */
	public static function seo_plugin() {
		$flags = self::seo_flag_probes();
		$order = array(
			'yoast'     => 'Yoast SEO',
			'rank_math' => 'Rank Math',
			'aioseo'    => 'All in One SEO',
			'seopress'  => 'SEOPress',
		);
		foreach ( $order as $id => $label ) {
			if ( ! empty( $flags[ $id ] ) ) {
				return array( 'id' => $id, 'label' => $label );
			}
		}
		return null;
	}

	/** @return bool */
	public static function has_seo() {
		return null !== self::seo_plugin();
	}

	/**
	 * Normalize a locale / WPML / Polylang code to a 2-letter lowercase language id.
	 *
	 * @param string $raw e.g. it_IT, en-US, it, EN.
	 * @return string
	 */
	public static function normalize_lang_code( $raw ) {
		$raw = strtolower( str_replace( '_', '-', trim( (string) $raw ) ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/^([a-z]{2})(?:-|$)/', $raw, $m ) ) {
			return $m[1];
		}
		return substr( $raw, 0, 2 );
	}

	/**
	 * Raw default-language slug from the active multilingual plugin (WPML, else Polylang), e.g. "pt-br".
	 * Empty when neither is active: callers fall back to the WordPress locale.
	 *
	 * @return string
	 */
	public static function default_language_raw() {
		$flags = self::plugin_flags();
		if ( ! empty( $flags['wpml'] ) ) {
			$def = self::wpml_filter( 'wpml_default_language', null );
			if ( is_string( $def ) && '' !== $def ) {
				return $def;
			}
		}
		if ( ! empty( $flags['polylang'] ) && function_exists( 'pll_default_language' ) ) {
			$def = pll_default_language( 'slug' );
			if ( is_string( $def ) && '' !== $def ) {
				return $def;
			}
		}
		return '';
	}

	/**
	 * Site primary language (never assume English).
	 * Order: WPML default → Polylang default → WPLANG / locale → bloginfo language.
	 *
	 * @return string 2-letter code
	 */
	public static function primary_lang_code() {
		$code = self::normalize_lang_code( self::default_language_raw() );
		if ( $code ) {
			return $code;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$code   = self::normalize_lang_code( $locale );
		if ( $code ) {
			return $code;
		}
		$code = self::normalize_lang_code( get_bloginfo( 'language' ) );
		return $code ? $code : 'en';
	}

	/**
	 * Active language codes for the site (WPML / Polylang / primary only).
	 *
	 * @return string[] Unique 2-letter codes, primary first.
	 */
	public static function active_lang_codes() {
		$flags    = self::plugin_flags();
		$primary  = self::primary_lang_code();
		$codes    = array();
		if ( ! empty( $flags['polylang'] ) && function_exists( 'pll_languages_list' ) ) {
			$list = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $list ) ) {
				foreach ( $list as $c ) {
					$n = self::normalize_lang_code( $c );
					if ( $n ) {
						$codes[] = $n;
					}
				}
			}
		} elseif ( ! empty( $flags['wpml'] ) ) {
			$icl = self::wpml_filter( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( ! is_array( $icl ) && function_exists( 'icl_get_languages' ) ) {
				$icl = icl_get_languages( 'skip_missing=0' );
			}
			if ( is_array( $icl ) ) {
				foreach ( $icl as $key => $row ) {
					$raw = '';
					if ( is_array( $row ) ) {
						$raw = isset( $row['code'] ) ? $row['code'] : ( isset( $row['language_code'] ) ? $row['language_code'] : '' );
					} elseif ( is_string( $key ) && ! is_numeric( $key ) ) {
						$raw = $key;
					}
					$n = self::normalize_lang_code( $raw );
					if ( $n ) {
						$codes[] = $n;
					}
				}
			}
		}
		if ( ! $codes ) {
			$codes = array( $primary );
		}
		$codes = array_values( array_unique( array_filter( $codes ) ) );
		// Primary first.
		$codes = array_values( array_unique( array_merge( array( $primary ), $codes ) ) );
		return $codes;
	}

	/**
	 * Map a hub path-side key to the real language code for labels / autocomplete.
	 * SCHEMA 3: side keys are already real ISO codes; keep a light dual-read for old en/it buckets.
	 *
	 * @param string $side Two-letter hub path side (or historical en|it).
	 * @return string 2-letter code
	 */
	public static function hub_side_lang_code( $side ) {
		$side = strtolower( preg_replace( '/[^a-z]/', '', (string) $side ) );
		if ( 2 === strlen( $side ) ) {
			return $side;
		}
		return self::primary_lang_code();
	}

	/**
	 * Detect language for a URL path (prefix, then hub side, then site primary).
	 *
	 * @param string      $path Path or URL.
	 * @param string|null $hub_side Optional hub language key from model (any site locale).
	 * @return string 2-letter code
	 */
	public static function path_lang_code( $path, $hub_side = null ) {
		$pk = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path_key( $path ) : (string) $path;
		if ( preg_match( '~^/([a-z]{2})(?:-[a-z]{2})?/~i', $pk, $m ) ) {
			$cand  = strtolower( $m[1] );
			$codes = self::active_lang_codes();
			if ( in_array( $cand, $codes, true ) ) {
				return $cand;
			}
			// Common directory prefixes even if not listed yet.
			if ( preg_match( '/^[a-z]{2}$/', $cand ) ) {
				return $cand;
			}
		}
		if ( null !== $hub_side && '' !== $hub_side ) {
			return self::hub_side_lang_code( $hub_side );
		}
		return self::primary_lang_code();
	}

	/**
	 * Inventory languages block for AI profiling + dashboard.
	 *
	 * @param array $pages Inventory pages (for URL prefix scan).
	 * @return array{primary:string,codes:string[],url_prefixes:string[],multilingual:bool,hint:string,locale:string}
	 */
	public static function languages_inventory( $pages = array() ) {
		$flags    = self::plugin_flags();
		$primary  = self::primary_lang_code();
		$codes    = self::active_lang_codes();
		$prefixes = array();
		foreach ( (array) $pages as $pg ) {
			$path = is_array( $pg ) && isset( $pg['path'] ) ? $pg['path'] : (string) $pg;
			if ( preg_match( '~^/([a-z]{2}(?:-[a-z]{2})?)/~i', $path, $m ) ) {
				$prefixes[ '/' . strtolower( $m[1] ) . '/' ] = true;
			}
		}
		// WPML / Polylang home URLs often expose prefixes even when pages list is thin.
		if ( ! empty( $flags['wpml'] ) ) {
			$icl = self::wpml_filter( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $icl ) ) {
				foreach ( $icl as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$url = isset( $row['url'] ) ? (string) $row['url'] : '';
					$p   = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path( $url ) : $url;
					if ( preg_match( '~^/([a-z]{2}(?:-[a-z]{2})?)/~i', $p, $m ) ) {
						$prefixes[ '/' . strtolower( $m[1] ) . '/' ] = true;
					}
				}
			}
		}
		if ( ! empty( $flags['polylang'] ) && function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
			foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
				$home = pll_home_url( $slug );
				$p    = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path( $home ) : (string) $home;
				if ( preg_match( '~^/([a-z]{2}(?:-[a-z]{2})?)/~i', $p, $m ) ) {
					$prefixes[ '/' . strtolower( $m[1] ) . '/' ] = true;
				}
			}
		}
		$plugin_multi = ( ! empty( $flags['wpml'] ) || ! empty( $flags['polylang'] ) ) && count( $codes ) > 1;
		$secondary_evidence = false;
		if ( $plugin_multi ) {
			foreach ( $codes as $code ) {
				if ( $code === $primary ) {
					continue;
				}
				$pref = '/' . $code . '/';
				if ( isset( $prefixes[ $pref ] ) ) {
					$secondary_evidence = true;
					break;
				}
				// Also accept longer locale prefixes like /de-de/.
				foreach ( array_keys( $prefixes ) as $p ) {
					if ( 0 === strpos( $p, '/' . $code ) ) {
						$secondary_evidence = true;
						break 2;
					}
				}
			}
		}
		$multi = $plugin_multi && $secondary_evidence;
		$hub_codes = $multi ? array_values( $codes ) : array( $primary );
		if ( $multi ) {
			$hint = 'Languages in use: ' . implode( ', ', $hub_codes ) . ' (primary=' . $primary . '). '
				. 'Put paths on matching hub keys (e.g. de[], it[]), with page_{code} and seeds_{code} for each language that has content. '
				. 'legacy[] is for old/redirect URLs only. Do not invent languages.';
		} else {
			$hint = 'Monolingual site (primary=' . $primary . '). Do not invent a second language. '
				. 'Put all paths and seeds on ' . $primary . '[] / seeds_' . $primary . ' / page_' . $primary . '. '
				. 'Leave other language sides empty. legacy[] is for redirects only.';
		}
		return array(
			'primary'      => $primary,
			'codes'        => $hub_codes,
			'url_prefixes' => array_keys( $prefixes ),
			'multilingual' => $multi,
			'hint'         => $hint,
			'locale'       => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
		);
	}

	/**
	 * Full SITE INVENTORY for AI profiling (may HTTP-fetch home once).
	 * Always returns a non-empty array (home.error on scrape fail).
	 */
	public static function site_inventory() {
		$c     = self::wp_inventory_core();
		$pages = $c['pages'];
		$woo   = $c['woocommerce'];

		$front_id = (int) get_option( 'page_on_front' );
		$posts_id = (int) get_option( 'page_for_posts' );
		$site     = array(
			'home_url'            => home_url( '/' ),
			'blogname'            => get_bloginfo( 'name' ),
			'tagline'             => get_bloginfo( 'description' ),
			'language'            => get_bloginfo( 'language' ),
			'show_on_front'       => (string) get_option( 'show_on_front' ),
			'page_on_front_path'  => $front_id ? self::inventory_post_path( $front_id ) : '/',
			'page_for_posts_path' => $posts_id ? SHAMGRCO_Collector::path( get_permalink( $posts_id ) ) : '',
		);

		$flags = self::plugin_flags();
		$langs = self::languages_inventory( $pages );


		$extra = array();
		foreach ( array_keys( $c['path_set'] ) as $path ) {
			$in_pages = false;
			foreach ( $pages as $pg ) {
				if ( $pg['path'] === $path ) {
					$in_pages = true;
					break;
				}
			}
			if ( ! $in_pages && '/' !== $path ) {
				$extra[] = $path;
			}
			if ( count( $extra ) >= 40 ) {
				break;
			}
		}

		$cat_terms = array();
		$terms     = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => true, 'number' => 15, 'orderby' => 'count', 'order' => 'DESC' ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$cat_terms[] = array( 'name' => $t->name, 'count' => (int) $t->count );
			}
		}
		$recent = array();
		$rp     = get_posts( array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'future' ),
			'posts_per_page' => 10,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		foreach ( $rp as $p ) {
			$row = array(
				'title'  => get_the_title( $p ),
				'status' => ( 'future' === $p->post_status ) ? 'scheduled' : 'live',
			);
			if ( 'future' === $p->post_status ) {
				$row['publish_on'] = substr( $p->post_date, 0, 10 );
			}
			$recent[] = $row;
		}

		$post_types = array();
		foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' ) as $pt ) {
			$q = new WP_Query( array(
				'post_type'      => $pt->name,
				'post_status'    => array( 'publish', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
			) );
			$post_types[] = array(
				'name'  => $pt->name,
				'label' => $pt->label,
				'count' => (int) $q->found_posts,
			);
			if ( count( $post_types ) >= 15 ) {
				break;
			}
		}

		$acf = array();
		if ( $flags['acf'] && function_exists( 'acf_get_field_groups' ) ) {
			$groups = acf_get_field_groups();
			if ( is_array( $groups ) ) {
				foreach ( array_slice( $groups, 0, 10 ) as $g ) {
					$acf[] = array(
						'title' => isset( $g['title'] ) ? $g['title'] : '',
						'key'   => isset( $g['key'] ) ? $g['key'] : '',
					);
				}
			}
		}

		$brand = '';
		if ( class_exists( 'SHAMGRCO_Settings' ) ) {
			$brand = trim( (string) SHAMGRCO_Settings::get( 'regex_brand' ) );
		}
		if ( '' === $brand ) {
			$brand = self::brand_regex();
		}

		$home = self::fetch_home_snapshot();

		if ( ! empty( $woo['active'] ) ) {
			$woo = self::enrich_woo_catalog_mode( $woo );
			$cap_note = ! empty( $woo['cats_truncated'] ) ? ' Note: cats list soft-capped (roots kept first, then highest-count children); prefer root hubs.' : '';
			$hub_recipe = ' Money hubs = top-level (is_root / parent=0) category archives from cats[] (id/slug/name/parent/parent_slug/path/count/is_root; junk Uncategorized omitted). Nest child category paths under the parent hub language-code arrays (and legacy for redirects). Do NOT promote tech/feature/finish/series leaf subcategories to peer money hubs (they belong under their parent). Do not hub every leaf, PDPs, attributes, or dump the catalog.';
			if ( ! empty( $woo['catalog_mode'] ) ) {
				$sig = ! empty( $woo['catalog_signals'] ) && is_array( $woo['catalog_signals'] )
					? implode( ',', $woo['catalog_signals'] )
					: 'detected';
				$woo['hint'] = 'CATALOG MODE detected (signals: ' . $sig . '). WooCommerce shows products but does not sell online (no real cart/checkout/payments). Set site_kind=shop AND catalog_mode=true (product-category hubs; leads/inquiry KPI, NOT purchases). Zero GA4 purchase/add_to_cart events are EXPECTED (not a tracking bug).'
					. $hub_recipe
					. ' Seeds/core/modifiers/regex_buyer = inquiry/project/quote/catalog-download (not buy/price/shipping/cart). Mention catalog-only Woo in context.'
					. $cap_note;
			} else {
				$woo['hint'] = 'If the business primarily sells products online (cart/checkout/payments), site_kind=shop and catalog_mode=false.'
					. $hub_recipe
					. ' If Woo is incidental on a services site, site_kind=services, catalog_mode=false, and do not hub these cats. If products are primary but there is no cart/checkout (B2B catalog), treat as CATALOG MODE: site_kind=shop + catalog_mode=true (category hubs; leads KPI; do not flag missing purchases as tracking).'
					. $cap_note;
			}
		}

		$regex_defaults = array(
			'services' => shamgrco_default_regex_buyer_for_kind( 'services', false ),
			'shop'     => shamgrco_default_regex_buyer_for_kind( 'shop', false ),
			'catalog'  => shamgrco_default_regex_buyer_for_kind( 'shop', true ),
			'content'  => shamgrco_default_regex_buyer_for_kind( 'content', false ),
			'hint'     => 'Generic buyer-regex templates by site_kind. Infer site-specific tokens from menus/pages/products first. '
				. 'If nothing useful can be inferred, ask_user their preference (or confirm Global vs local geo). '
				. 'Only then fall back to the matching template (services / shop / catalog). Never leave a mismatched factory pattern. '
				. 'For site_kind=content (blog / editorial) leave regex_buyer empty: the dashboard treats every non-brand, non-off-topic query as on-topic.',
		);

		return array(
			'site'          => $site,
			'languages'     => $langs,
			'plugins'       => $flags,
			'woocommerce'   => $woo,
			'menus'         => $c['menus'],
			'pages'         => $pages,
			'extra_paths'   => $extra,
			'posts_summary' => array(
				'category_terms' => $cat_terms,
				'recent'         => $recent,
			),
			'content_status_note' => 'Inventory lists publish (live) and future (scheduled / will be published soon) only. Drafts and other non-live statuses are omitted.',
			'post_types'    => $post_types,
			'acf'           => $acf,
			'brand_hint'    => $brand,
			'regex_defaults'=> $regex_defaults,
			'home'          => $home,
		);
	}

	/**
	 * Pure scope for inventory drift: which post types / taxonomies can change hubs or audit paths.
	 * Routine posts / news / portfolio / rubrica CPTs are excluded; body edits never enter the fingerprint.
	 *
	 * @param string $site_kind services|shop|content
	 * @param bool   $catalog_mode
	 * @param array  $available Optional flags: product, product_cat, category, post_tag (default true when omitted).
	 * @return array{post_types:string[],taxonomies:string[]}
	 */
	public static function inventory_drift_scope( $site_kind, $catalog_mode = false, $available = array() ) {
		$kind = class_exists( 'SHAMGRCO_Profiles' )
			? SHAMGRCO_Profiles::normalize_site_kind( $site_kind )
			: ( in_array( (string) $site_kind, array( 'services', 'shop', 'content' ), true ) ? (string) $site_kind : 'services' );
		$catalog = ! empty( $catalog_mode );
		if ( 'content' === $kind ) {
			$catalog = false;
		}
		$has = static function ( $key ) use ( $available ) {
			return ! array_key_exists( $key, $available ) || ! empty( $available[ $key ] );
		};
		$post_types = array( 'page' );
		$taxonomies = array();
		// Same gate as Profiles::is_product_site (shop or catalog_mode; content already forced off).
		$is_product = ( 'shop' === $kind ) || $catalog;
		if ( $is_product && $has( 'product' ) ) {
			$post_types[] = 'product';
		}
		if ( $is_product && $has( 'product_cat' ) ) {
			$taxonomies[] = 'product_cat';
		}
		if ( 'content' === $kind ) {
			if ( $has( 'category' ) ) {
				$taxonomies[] = 'category';
			}
			if ( $has( 'post_tag' ) ) {
				$taxonomies[] = 'post_tag';
			}
		}
		return array(
			'post_types' => array_values( array_unique( $post_types ) ),
			'taxonomies' => array_values( array_unique( $taxonomies ) ),
		);
	}

	/**
	 * Live drift scope for a profile (falls back to active profile when $id empty).
	 *
	 * @param string|null $id Profile id.
	 * @return array{post_types:string[],taxonomies:string[]}
	 */
	public static function inventory_drift_scope_for_profile( $id = null ) {
		$kind    = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::site_kind( $id ) : 'services';
		$catalog = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::catalog_mode( $id ) : false;
		$avail   = array(
			'product'     => post_type_exists( 'product' ),
			'product_cat' => taxonomy_exists( 'product_cat' ),
			'category'    => taxonomy_exists( 'category' ),
			'post_tag'    => taxonomy_exists( 'post_tag' ),
		);
		return self::inventory_drift_scope( $kind, $catalog, $avail );
	}

	/**
	 * Money / topic term rows for drift fingerprint and notice list.
	 *
	 * @param string[] $taxonomies
	 * @param string   $base Site base URL without trailing slash.
	 * @return array<int,array{path:string,title:string,status:string,type:string,type_label:string,url:string}>
	 */
	private static function inventory_drift_term_items( $taxonomies, $base ) {
		$items = array();
		$labels = array(
			'product_cat' => __( 'Product category', 'shambix-growth-console' ),
			'category'    => __( 'Category', 'shambix-growth-console' ),
			'post_tag'    => __( 'Tag', 'shambix-growth-console' ),
		);
		foreach ( (array) $taxonomies as $tax ) {
			$tax = sanitize_key( (string) $tax );
			if ( ! $tax || ! taxonomy_exists( $tax ) ) {
				continue;
			}
			$cap = ( 'product_cat' === $tax ) ? 120 : 80;
			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
					'number'     => $cap,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
				continue;
			}
			// product_cat: prefer roots + hot children via existing soft-cap helper when enough rows.
			if ( 'product_cat' === $tax ) {
				$raw = array();
				foreach ( $terms as $t ) {
					$raw[] = array(
						'id'     => (int) $t->term_id,
						'slug'   => (string) $t->slug,
						'name'   => (string) $t->name,
						'parent' => (int) $t->parent,
						'count'  => (int) $t->count,
					);
				}
				$default_cat = (int) get_option( 'default_product_cat' );
				$picked      = self::select_woo_cat_terms( $raw, $default_cat, 80 );
				$keep_ids    = array();
				foreach ( $picked as $row ) {
					if ( ! empty( $row['id'] ) ) {
						$keep_ids[ (int) $row['id'] ] = true;
					}
				}
				if ( $keep_ids ) {
					$terms = array_values(
						array_filter(
							$terms,
							static function ( $t ) use ( $keep_ids ) {
								return isset( $keep_ids[ (int) $t->term_id ] );
							}
						)
					);
				}
			}
			$type_label = isset( $labels[ $tax ] ) ? $labels[ $tax ] : $tax;
			foreach ( $terms as $t ) {
				$link = get_term_link( $t );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$path = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path( $link ) : '';
				if ( ! $path ) {
					continue;
				}
				$path = self::normalize_inventory_path( $path );
				$url  = ( '/' === $path ) ? $base . '/' : $base . $path;
				$items[] = array(
					'path'       => $path,
					'title'      => (string) $t->name,
					'status'     => 'live',
					'type'       => 'term:' . $tax,
					'type_label' => $type_label,
					'url'        => $url,
				);
			}
		}
		return $items;
	}

	/**
	 * Payload hashed by inventory_fp() (structural pages/products + money/topic terms).
	 *
	 * @param string|null $id Profile id (site-kind aware).
	 * @return array{pages:array,counts:array<string,int>,terms:array}
	 */
	public static function inventory_fp_payload( $id = null ) {
		$scope = self::inventory_drift_scope_for_profile( $id );
		// Pages already all-languages via wp_inventory_core; counts/terms match that scope.
		$c = self::wp_inventory_core();
		$rows = array();
		foreach ( isset( $c['pages'] ) ? $c['pages'] : array() as $pg ) {
			$rows[] = array(
				'path'   => isset( $pg['path'] ) ? $pg['path'] : '',
				'status' => isset( $pg['status'] ) ? $pg['status'] : 'live',
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return strcmp( $a['path'], $b['path'] );
			}
		);
		$extra = self::with_all_languages(
			function () use ( $scope ) {
				$types = array();
				$count_args = self::inventory_list_args(
					array(
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'no_found_rows'  => false,
					)
				);
				foreach ( $scope['post_types'] as $pt ) {
					if ( ! post_type_exists( $pt ) ) {
						continue;
					}
					$q            = new WP_Query( array_merge( $count_args, array( 'post_type' => $pt ) ) );
					$types[ $pt ] = (int) $q->found_posts;
				}
				ksort( $types );
				$base      = class_exists( 'SHAMGRCO_Settings' ) ? rtrim( (string) SHAMGRCO_Settings::get( 'site_base' ), '/' ) : rtrim( (string) home_url(), '/' );
				$term_rows = array();
				foreach ( self::inventory_drift_term_items( $scope['taxonomies'], $base ) as $row ) {
					$term_rows[] = array(
						'path'   => $row['path'],
						'status' => 'live',
						'type'   => $row['type'],
					);
				}
				usort(
					$term_rows,
					static function ( $a, $b ) {
						$c = strcmp( $a['type'], $b['type'] );
						return 0 !== $c ? $c : strcmp( $a['path'], $b['path'] );
					}
				);
				return array(
					'counts' => $types,
					'terms'  => $term_rows,
				);
			}
		);
		return array(
			'pages'  => $rows,
			'counts' => isset( $extra['counts'] ) ? $extra['counts'] : array(),
			'terms'  => isset( $extra['terms'] ) ? $extra['terms'] : array(),
		);
	}

	/**
	 * Cheap fingerprint of structural inventory identity (pages/products + money/topic terms).
	 * Ignores routine posts and body edits; those do not need AI Recheck.
	 *
	 * @param string|null $id Profile id.
	 * @return string sha256 hex or ''
	 */
	public static function inventory_fp( $id = null ) {
		$payload = self::inventory_fp_payload( $id );
		$json    = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return $json ? hash( 'sha256', $json ) : '';
	}

	/**
	 * Live structural content for drift detail (pages/products + money/topic terms).
	 *
	 * @param string|null $id Profile id.
	 * @return array<int,array{path:string,title:string,status:string,type:string,type_label:string,url:string}>
	 */
	public static function inventory_content_items( $id = null ) {
		$scope = self::inventory_drift_scope_for_profile( $id );
		return self::with_all_languages(
			function () use ( $scope ) {
				$base = class_exists( 'SHAMGRCO_Settings' ) ? rtrim( (string) SHAMGRCO_Settings::get( 'site_base' ), '/' ) : rtrim( (string) home_url(), '/' );
				$labels = array(
					'page'    => __( 'Page', 'shambix-growth-console' ),
					'product' => __( 'Product', 'shambix-growth-console' ),
				);
				$items = array();
				foreach ( $scope['post_types'] as $pt ) {
					if ( ! post_type_exists( $pt ) ) {
						continue;
					}
					$type_label = isset( $labels[ $pt ] ) ? $labels[ $pt ] : $pt;
					$obj        = get_post_type_object( $pt );
					if ( $obj && ! empty( $obj->labels->singular_name ) ) {
						$type_label = (string) $obj->labels->singular_name;
					}
					$limit = ( 'page' === $pt ) ? 60 : 40;
					$posts = get_posts(
						self::inventory_list_args(
							array(
								'post_type'      => $pt,
								'posts_per_page' => $limit,
								'orderby'        => ( 'page' === $pt ) ? 'menu_order title' : 'date',
								'order'          => ( 'page' === $pt ) ? 'ASC' : 'DESC',
							)
						)
					);
					foreach ( $posts as $p ) {
						$path = self::inventory_post_path( $p );
						if ( ! $path ) {
							continue;
						}
						$url = ( '/' === $path ) ? $base . '/' : $base . $path;
						$items[] = array(
							'path'       => $path,
							'title'      => get_the_title( $p ),
							'status'     => ( 'future' === $p->post_status ) ? 'scheduled' : 'live',
							'type'       => $pt,
							'type_label' => $type_label,
							'url'        => $url,
						);
					}
				}
				foreach ( self::inventory_drift_term_items( $scope['taxonomies'], $base ) as $row ) {
					$items[] = $row;
				}
				return $items;
			}
		);
	}

	/**
	 * Compact snap stored on profile meta when inventory_fp is stamped (path + status + title + type).
	 *
	 * @return array<int,array{path:string,title:string,status:string,type:string}>
	 */
	public static function inventory_items_snap_compact( $items ) {
		$out = array();
		foreach ( $items as $row ) {
			if ( empty( $row['path'] ) ) {
				continue;
			}
			$out[] = array(
				'path'   => self::normalize_inventory_path( (string) $row['path'] ),
				'title'  => isset( $row['title'] ) ? (string) $row['title'] : '',
				'status' => isset( $row['status'] ) ? (string) $row['status'] : 'live',
				'type'   => isset( $row['type'] ) ? (string) $row['type'] : '',
			);
		}
		return $out;
	}

	/**
	 * Map legacy language-home slug paths (/it/home/) to the real home (/it/).
	 *
	 * @param string $path
	 * @return string
	 */
	public static function normalize_inventory_path( $path ) {
		$path = (string) $path;
		if ( preg_match( '~^/([a-z]{2}(?:-[a-z]{2})?)/home/?$~i', $path, $m ) ) {
			return '/' . strtolower( $m[1] ) . '/';
		}
		return $path;
	}

	/**
	 * Items in live inventory that were not in the last stamped snap (or changed to scheduled).
	 *
	 * @param array<int,array{path:string,title:string,status:string,type:string}> $stored_snap
	 * @return array<int,array{path:string,title:string,status:string,type:string,type_label:string,url:string,change:string}>
	 */
	public static function inventory_drift_new_items( $stored_snap, $live_items = null, $id = null ) {
		if ( null === $live_items ) {
			$live_items = self::inventory_content_items( $id );
		}
		if ( ! is_array( $stored_snap ) ) {
			$stored_snap = array();
		}
		$by_path = array();
		foreach ( $stored_snap as $row ) {
			if ( empty( $row['path'] ) ) {
				continue;
			}
			$path = self::normalize_inventory_path( (string) $row['path'] );
			$by_path[ $path ] = array(
				'status' => isset( $row['status'] ) ? (string) $row['status'] : 'live',
			);
		}
		$new = array();
		foreach ( $live_items as $row ) {
			$path = self::normalize_inventory_path( isset( $row['path'] ) ? (string) $row['path'] : '' );
			if ( '' === $path ) {
				continue;
			}
			$row['path'] = $path;
			$status      = isset( $row['status'] ) ? (string) $row['status'] : 'live';
			if ( ! isset( $by_path[ $path ] ) ) {
				$row['change'] = 'new';
				$new[]         = $row;
				continue;
			}
			if ( $by_path[ $path ]['status'] !== $status ) {
				$row['change'] = 'status';
				$new[]         = $row;
			}
		}
		usort(
			$new,
			function ( $a, $b ) {
				return strcmp( $a['path'], $b['path'] );
			}
		);
		return $new;
	}

	const INVENTORY_DRIFT_DISMISS_META = 'shamgrco_inv_drift_dismiss';

	/** Whether the current user dismissed the drift notice for this profile at the current live fingerprint. */
	public static function inventory_drift_is_dismissed( $id ) {
		$id = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::sanitize_id( $id ) : '';
		if ( ! $id ) {
			return false;
		}
		$live = self::inventory_fp( $id );
		if ( '' === $live ) {
			return false;
		}
		$dismiss = get_user_meta( get_current_user_id(), self::INVENTORY_DRIFT_DISMISS_META, true );
		if ( ! is_array( $dismiss ) || ! isset( $dismiss[ $id ] ) ) {
			return false;
		}
		return (string) $dismiss[ $id ] === $live;
	}

	/** Dismiss drift notice until inventory changes again (stores live fingerprint per profile). */
	public static function dismiss_inventory_drift( $id ) {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return false;
		}
		$id = SHAMGRCO_Profiles::sanitize_id( $id );
		if ( ! $id ) {
			return false;
		}
		$live = self::inventory_fp( $id );
		if ( '' === $live ) {
			return false;
		}
		$uid     = get_current_user_id();
		$dismiss = get_user_meta( $uid, self::INVENTORY_DRIFT_DISMISS_META, true );
		if ( ! is_array( $dismiss ) ) {
			$dismiss = array();
		}
		$dismiss[ $id ] = $live;
		return (bool) update_user_meta( $uid, self::INVENTORY_DRIFT_DISMISS_META, $dismiss );
	}

	/** Clear per-user dismiss when inventory is re-stamped after AI Recheck. */
	public static function clear_inventory_drift_dismissals( $id ) {
		$id = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::sanitize_id( $id ) : '';
		if ( ! $id ) {
			return;
		}
		$uids = get_users(
			array(
				'fields' => 'ID',
				'role'   => 'administrator',
			)
		);
		foreach ( $uids as $uid ) {
			$dismiss = get_user_meta( (int) $uid, self::INVENTORY_DRIFT_DISMISS_META, true );
			if ( is_array( $dismiss ) && isset( $dismiss[ $id ] ) ) {
				unset( $dismiss[ $id ] );
				update_user_meta( (int) $uid, self::INVENTORY_DRIFT_DISMISS_META, $dismiss );
			}
		}
	}

	/**
	 * Drop cached drift result so the next inventory_drift() re-reads live inventory.
	 *
	 * @param string $id Profile id.
	 */
	public static function clear_inventory_drift_cache( $id ) {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return;
		}
		$id = SHAMGRCO_Profiles::sanitize_id( $id );
		if ( $id ) {
			delete_transient( 'shamgrco_inv_drift_' . $id );
		}
	}

	/**
	 * Stamp inventory_fp on profile meta (after ready). Does not change profile_status.
	 *
	 * @param string $id Profile id.
	 * @return bool
	 */
	public static function stamp_inventory_fp( $id ) {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return false;
		}
		$id = SHAMGRCO_Profiles::sanitize_id( $id );
		if ( ! $id || ! SHAMGRCO_Profiles::exists( $id ) ) {
			return false;
		}
		$m = SHAMGRCO_Profiles::read_meta( $id );
		if ( ! is_array( $m ) ) {
			return false;
		}
		$fp = self::inventory_fp( $id );
		if ( '' === $fp ) {
			return false;
		}
		$m['inventory_fp']         = $fp;
		$m['inventory_fp_at']      = gmdate( 'c' );
		$m['inventory_fp_ver']     = 4;
		$m['inventory_items_snap'] = self::inventory_items_snap_compact( self::inventory_content_items( $id ) );
		$ok = SHAMGRCO_Profiles::write_meta( $id, $m );
		if ( $ok ) {
			delete_transient( 'shamgrco_inv_drift_' . $id );
			self::clear_inventory_drift_dismissals( $id );
		}
		return $ok;
	}

	/**
	 * Compare live inventory_fp to stored meta.
	 * Missing stored fp → quiet stamp, no notice (bootstrap).
	 * Result cached ~6h per profile to keep Dashboard loads light.
	 *
	 * @param string $id Profile id.
	 * @return array{drift:bool,stamped?:bool,items?:array}
	 */
	public static function inventory_drift( $id ) {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return array( 'drift' => false );
		}
		$id = SHAMGRCO_Profiles::sanitize_id( $id );
		if ( ! $id || ! SHAMGRCO_Profiles::is_ready( $id ) ) {
			return array( 'drift' => false );
		}
		$cache_key = 'shamgrco_inv_drift_' . $id;
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && array_key_exists( 'drift', $cached ) ) {
			return $cached;
		}
		$m = SHAMGRCO_Profiles::read_meta( $id );
		if ( ! is_array( $m ) ) {
			return array( 'drift' => false );
		}
		// v1: modified dates. v2: path identity. v3: all-languages + language-home paths.
		// v4: structural only (pages/products + money/topic terms; ignore routine posts/CPTs).
		$ver = isset( $m['inventory_fp_ver'] ) ? (int) $m['inventory_fp_ver'] : 1;
		if ( $ver < 4 ) {
			self::stamp_inventory_fp( $id );
			$out = array( 'drift' => false, 'stamped' => true );
			set_transient( $cache_key, array( 'drift' => false ), 6 * HOUR_IN_SECONDS );
			return $out;
		}
		$live = self::inventory_fp( $id );
		if ( '' === $live ) {
			return array( 'drift' => false );
		}
		$stored = isset( $m['inventory_fp'] ) ? (string) $m['inventory_fp'] : '';
		if ( '' === $stored ) {
			self::stamp_inventory_fp( $id );
			$out = array( 'drift' => false, 'stamped' => true );
			set_transient( $cache_key, array( 'drift' => false ), 6 * HOUR_IN_SECONDS );
			return $out;
		}
		$out = array( 'drift' => ( $live !== $stored ) );
		if ( $out['drift'] ) {
			$snap         = isset( $m['inventory_items_snap'] ) && is_array( $m['inventory_items_snap'] ) ? $m['inventory_items_snap'] : array();
			$out['items'] = self::inventory_drift_new_items( $snap, null, $id );
		}
		set_transient( $cache_key, $out, 6 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Dashboard notice markup for inventory drift (list + dismiss).
	 *
	 * @param string $id Profile id.
	 */
	public static function render_inventory_drift_notice( $id ) {
		$id = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::sanitize_id( $id ) : '';
		if ( ! $id || ! SHAMGRCO_Profiles::is_ready( $id ) ) {
			return;
		}
		$drift = self::inventory_drift( $id );
		if ( empty( $drift['drift'] ) || self::inventory_drift_is_dismissed( $id ) ) {
			return;
		}
		$recheck  = admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $id ) );
		$meta     = SHAMGRCO_Profiles::read_meta( $id );
		$has_snap = is_array( $meta ) && ! empty( $meta['inventory_items_snap'] );
		$items    = isset( $drift['items'] ) && is_array( $drift['items'] ) ? $drift['items'] : array();
		if ( ! $items && $has_snap ) {
			$items = self::inventory_drift_new_items( $meta['inventory_items_snap'], null, $id );
		}
		?>
		<div class="notice notice-info is-dismissible inline sgc-inv-drift-notice" data-profile="<?php echo esc_attr( $id ); ?>">
			<button type="button" class="notice-dismiss"><span class="screen-reader-text"><?php echo esc_html__( 'Dismiss this notice.', 'shambix-growth-console' ); ?></span></button>
			<p><?php
			echo wp_kses(
				sprintf(
					/* translators: %s: URL to Profiles edit page */
					__( 'Structural site changes (pages, products, or key categories/topics) since the last AI profile check. Run <strong>AI Recheck</strong> on <a href="%s">Profiles</a> if hubs or audit paths should follow them. Routine posts and similar editorial content do not need Recheck. Refresh still works while the profile stays ready. Body edits alone: use <strong>Regenerate AI advice</strong>. After Recheck, Regenerate if the Action plan still targets outdated draft paths.', 'shambix-growth-console' ),
					esc_url( $recheck )
				),
				array(
					'strong' => array(),
					'a'      => array( 'href' => true ),
				)
			);
			?></p>
			<?php if ( $items ) : ?>
				<p class="sgc-inv-drift-list-h"><strong><?php echo esc_html__( 'Changed since last profile check', 'shambix-growth-console' ); ?></strong> (<?php echo (int) count( $items ); ?>)</p>
				<ul class="sgc-inv-drift-list">
					<?php foreach ( array_slice( $items, 0, 25 ) as $row ) : ?>
						<li>
							<a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $row['title'] ? $row['title'] : $row['path'] ); ?></a>
							<span class="sgc-meta"><?php
							echo esc_html( $row['path'] );
							if ( ! empty( $row['type_label'] ) ) {
								echo ' · ' . esc_html( $row['type_label'] );
							}
							if ( 'scheduled' === $row['status'] ) {
								echo ' · ' . esc_html__( 'scheduled', 'shambix-growth-console' );
							}
							?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( count( $items ) > 25 ) : ?>
					<p class="description"><?php
					echo esc_html(
						sprintf(
							/* translators: %d: total number of changed items */
							__( 'Showing 25 of %d. Run AI Recheck for the full inventory update.', 'shambix-growth-console' ),
							count( $items )
						)
					);
					?></p>
				<?php endif; ?>
			<?php elseif ( ! $has_snap ) : ?>
				<p class="description"><?php echo esc_html__( 'Run AI Recheck once to store an inventory snapshot; new structural items will be listed here afterward.', 'shambix-growth-console' ); ?></p>
			<?php else : ?>
				<p class="description"><?php echo esc_html__( 'Structural inventory changed since the last profile check, but no new URLs were found in the stored snapshot. Run AI Recheck to refresh hubs and audit paths.', 'shambix-growth-console' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Truncated homepage scrape for inventory (failures → error object + SHAMGRCO_Log). */
	private static function fetch_home_snapshot() {
		$url = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::get( 'site_base' ) . '/' : home_url( '/' );
		$t0  = microtime( true );
		$r   = wp_remote_get( $url, array(
			'timeout' => 40,
			'headers' => array( 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/128 Safari/537.36 SGC-Inventory' ),
		) );
		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $r ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'http', false, $r->get_error_code(), 'inventory home failed', array( 'path' => '/' ), $r->get_error_message(), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
			}
			return array( 'error' => $r->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		if ( $code >= 400 && class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'http', false, $code, 'inventory home HTTP ' . $code, array( 'path' => '/' ), null, array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
		}
		if ( $code >= 400 ) {
			return array( 'error' => 'HTTP ' . $code, 'status' => $code );
		}
		$x = SHAMGRCO_Collector::parse_html( wp_remote_retrieve_body( $r ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$host = preg_replace( '/^www\./i', '', $host );
		$tld  = '';
		if ( preg_match( '/\.([a-z]{2,})$/i', $host, $m ) ) {
			$tld = strtolower( $m[1] );
		}
		$geo = array(
			'locale'       => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
			'host_tld'     => $tld,
			'addresses'    => isset( $x['addresses'] ) ? $x['addresses'] : array(),
			'footer_text'  => isset( $x['footer_text'] ) ? $x['footer_text'] : '',
			'footer_paths' => array(),
			'hint'         => 'Infer SEO geo targeting from addresses (JSON-LD), footer_text, tagline/body, locale, and host_tld. '
				. 'If still unsure whether the site is local, regional, or global, ask_user once with options like Local city, Country-wide, Global / no geo. '
				. 'Leave regex_geo empty when the owner wants non-local / global ranking for a language.',
		);
		if ( ! empty( $x['links_footer'] ) && is_array( $x['links_footer'] ) ) {
			foreach ( array_slice( $x['links_footer'], 0, 15 ) as $row ) {
				if ( is_array( $row ) ) {
					$geo['footer_paths'][] = array(
						'path' => isset( $row['path'] ) ? $row['path'] : '',
						'text' => isset( $row['text'] ) ? $row['text'] : '',
					);
				}
			}
		}
		return array(
			'status'       => $code,
			'title'        => isset( $x['title'] ) ? $x['title'] : '',
			'desc'         => isset( $x['desc'] ) ? $x['desc'] : '',
			'h1'           => isset( $x['h1'] ) ? $x['h1'] : array(),
			'h2'           => isset( $x['h2'] ) ? array_slice( (array) $x['h2'], 0, 20 ) : array(),
			'hreflang'     => isset( $x['hreflang'] ) ? $x['hreflang'] : array(),
			'schema'       => isset( $x['schema'] ) ? array_slice( (array) $x['schema'], 0, 10 ) : array(),
			'text'         => isset( $x['text'] ) ? mb_substr( $x['text'], 0, 3000 ) : '',
			'links_header' => isset( $x['links_header'] ) ? $x['links_header'] : array(),
			'links_footer' => isset( $x['links_footer'] ) ? $x['links_footer'] : array(),
			'geo_clues'    => $geo,
		);
	}

	public static function render() {
		if ( ! self::show_onboarding() ) {
			return;
		}
		$st       = self::setup_status();
		$settings = admin_url( 'admin.php?page=shamgrco-settings' );
		$profiles = admin_url( 'admin.php?page=shamgrco-profiles' );
		$portal   = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : '';
		$help_g   = class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url( 'google' ) : $settings;
		$help_c   = class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url( 'claude' ) : $settings;

		$google_auth = class_exists( 'SHAMGRCO_Settings' ) && ( SHAMGRCO_Settings::google_oauth_connected() || (bool) SHAMGRCO_Settings::google_sa() );
		$gsc         = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::saved_gsc_site() : '';
		if ( ! $gsc && class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::google_sa() && ! SHAMGRCO_Settings::google_oauth_connected() ) {
			$gsc = (string) SHAMGRCO_Settings::get( 'gsc_site' );
		}
		$ga4         = class_exists( 'SHAMGRCO_Settings' ) ? (string) SHAMGRCO_Settings::get( 'ga4_property' ) : '';
		$email       = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::google_account_email() : '';
		$host        = class_exists( 'SHAMGRCO_Google' ) ? SHAMGRCO_Google::expected_host() : '';
		$client_ok   = class_exists( 'SHAMGRCO_Google' ) && SHAMGRCO_Google::oauth_client_id() && SHAMGRCO_Google::oauth_redirect_uri();
		$oauth_url   = wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_google_oauth_start&return=shamgrco' ), 'shamgrco_google_oauth_start' );
		$disc_url    = wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_google_oauth_disconnect&return=shamgrco' ), 'shamgrco_google_oauth_disconnect' );
		$refresh_url = wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_google_refresh_props&return=shamgrco' ), 'shamgrco_google_refresh_props' );
		$settings_g  = admin_url( 'admin.php?page=shamgrco-settings#sgc-google' );
		$reauth      = class_exists( 'SHAMGRCO_Google' ) && SHAMGRCO_Google::needs_reauth();
		$gtest       = class_exists( 'SHAMGRCO_Settings' ) ? get_option( 'shamgrco_google_test' ) : null;
		$gtest_fail  = $google_auth && is_array( $gtest ) && ! SHAMGRCO_Settings::google_test_ok();
		$no_match    = $google_auth && class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::google_no_matching_gsc();

		$suggest_id   = self::suggest_id();
		$suggest_name = get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : $suggest_id;
		$exist        = ! empty( $st['profile_id'] ) ? $st['profile_id'] : '';
		$edit         = $exist
			? admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $exist ) )
			: $profiles;
		$pstatus = $st['profile_status'] ? $st['profile_status'] : 'draft';
		$cta     = ( 'needs_claude_check' === $pstatus ) ? __( 'Start AI Recheck', 'shambix-growth-console' ) : __( 'Start AI Build', 'shambix-growth-console' );

		// Cloud step only counts as done once the balance covers the profile build. Sites that already
		// have a ready profile or dashboard data are never pushed back (existing installs, low balance).
		$gate = null;
		if ( ! empty( $st['cloud'] ) && empty( $st['profile'] ) && empty( $st['data'] ) ) {
			$gate = self::credits_gate();
		}
		$credits_block = $gate && ! $gate['ok'];

		$steps = array(
			'google'  => ! empty( $st['google'] ),
			'cloud'   => ! empty( $st['cloud'] ) && ! $credits_block,
			'profile' => ! empty( $st['profile'] ),
			'data'    => ! empty( $st['data'] ),
		);
		$current = 'google';
		foreach ( array( 'google', 'cloud', 'profile', 'data' ) as $key ) {
			if ( empty( $steps[ $key ] ) ) {
				$current = $key;
				break;
			}
		}
		$done_n = count( array_filter( $steps ) );
		$step_class = function ( $key ) use ( $steps, $current ) {
			if ( ! empty( $steps[ $key ] ) ) {
				return 'is-done';
			}
			return ( $key === $current ) ? 'is-current' : 'is-todo';
		};
		?>
		<div class="sgc-card sgc-wizard" id="sgc-wizard">
			<div class="sgc-wizard-head">
				<h2><?php echo esc_html__( 'Get started', 'shambix-growth-console' ); ?></h2>
				<p class="sgc-wizard-lede"><?php echo esc_html__( 'Four short steps. Finish them in order, then your dashboard fills in.', 'shambix-growth-console' ); ?></p>
				<p class="sgc-wizard-progress" aria-live="polite"><strong><?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of completed steps (0-4) */
						__( '%d of 4', 'shambix-growth-console' ),
						(int) $done_n
					)
				);
				?></strong> <?php echo esc_html__( 'complete', 'shambix-growth-console' ); ?></p>
			</div>
			<ol class="sgc-wizard-steps">
				<li class="sgc-wizard-step <?php echo esc_attr( $step_class( 'google' ) ); ?>" data-step="google">
					<div class="sgc-wizard-step-mark" aria-hidden="true"><?php echo ! empty( $steps['google'] ) ? '✓' : '1'; ?></div>
					<div class="sgc-wizard-step-body">
						<h3><?php echo esc_html__( 'Connect Google', 'shambix-growth-console' ); ?></h3>
						<?php if ( ! empty( $steps['google'] ) ) : ?>
							<p class="sgc-wizard-ok"><?php
							echo esc_html__( 'Search Console is linked', 'shambix-growth-console' );
							if ( $email ) {
								echo ' ';
								echo wp_kses(
									sprintf(
										/* translators: %s: Google account email */
										__( 'as <code>%s</code>', 'shambix-growth-console' ),
										esc_html( $email )
									),
									array( 'code' => array() )
								);
							}
							if ( $gsc ) {
								echo ' · <code>' . esc_html( $gsc ) . '</code>';
							}
							if ( $ga4 ) {
								echo ' · ';
								echo wp_kses(
									sprintf(
										/* translators: %s: GA4 property ID */
										__( 'GA4 <code>%s</code>', 'shambix-growth-console' ),
										esc_html( $ga4 )
									),
									array( 'code' => array() )
								);
							}
							echo '.';
							?></p>
						<?php elseif ( $reauth ) : ?>
							<p><?php echo esc_html__( 'Google needs to reconnect (token expired or revoked).', 'shambix-growth-console' ); ?></p>
							<p class="sgc-wizard-actions">
								<?php if ( $client_ok ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( $oauth_url ); ?>"><?php echo esc_html__( 'Reconnect with Google', 'shambix-growth-console' ); ?></a>
								<?php endif; ?>
								<a class="button" href="<?php echo esc_url( $settings_g ); ?>"><?php echo esc_html__( 'Open Settings', 'shambix-growth-console' ); ?></a>
							</p>
						<?php elseif ( $no_match ) : ?>
							<p class="sgc-wizard-err"><?php
							$snap     = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::google_props_snapshot() : null;
							$also_ga4 = is_array( $snap ) && isset( $snap['ga4_matches'] ) && (int) $snap['ga4_matches'] === 0;
							$kses     = array( 'code' => array() );
							if ( $email && $host && $also_ga4 ) {
								echo wp_kses(
									sprintf(
										/* translators: 1: Google account email, 2: site host */
										__( 'Google signed in as <code>%1$s</code>, but no Search Console or GA4 property matches this site (<code>%2$s</code>). Connect using the account that has access to this website on Google Analytics and Google Search Console. If you just created the property, click Refresh properties.', 'shambix-growth-console' ),
										esc_html( $email ),
										esc_html( $host )
									),
									$kses
								);
							} elseif ( $email && $host ) {
								echo wp_kses(
									sprintf(
										/* translators: 1: Google account email, 2: site host */
										__( 'Google signed in as <code>%1$s</code>, but no Search Console property matches this site (<code>%2$s</code>). Connect using the account that has access to this website on Google Analytics and Google Search Console. If you just created the property, click Refresh properties.', 'shambix-growth-console' ),
										esc_html( $email ),
										esc_html( $host )
									),
									$kses
								);
							} elseif ( $also_ga4 ) {
								echo esc_html__( 'Google signed in, but no Search Console or GA4 property matches this site. Connect using the account that has access to this website on Google Analytics and Google Search Console. If you just created the property, click Refresh properties.', 'shambix-growth-console' );
							} else {
								echo esc_html__( 'Google signed in, but no Search Console property matches this site. Connect using the account that has access to this website on Google Analytics and Google Search Console. If you just created the property, click Refresh properties.', 'shambix-growth-console' );
							}
							?></p>
							<p class="sgc-wizard-actions">
								<a class="button button-primary" href="<?php echo esc_url( $refresh_url ); ?>"><?php echo esc_html__( 'Refresh properties', 'shambix-growth-console' ); ?></a>
								<?php if ( $client_ok ) : ?>
									<a class="button" href="<?php echo esc_url( $oauth_url ); ?>"><?php echo esc_html__( 'Connect with another account', 'shambix-growth-console' ); ?></a>
								<?php endif; ?>
								<a class="button" href="<?php echo esc_url( $disc_url ); ?>"><?php echo esc_html__( 'Disconnect', 'shambix-growth-console' ); ?></a>
								<a class="button" href="<?php echo esc_url( $settings_g ); ?>"><?php echo esc_html__( 'Settings · Google', 'shambix-growth-console' ); ?></a>
								<a class="button-link" href="<?php echo esc_url( $help_g ); ?>"><?php echo esc_html__( 'How this works', 'shambix-growth-console' ); ?></a>
							</p>
						<?php elseif ( $gtest_fail ) : ?>
							<p class="sgc-wizard-err"><?php
							echo esc_html__( 'Google signed in', 'shambix-growth-console' );
							if ( $email ) {
								echo ' ';
								echo wp_kses(
									sprintf(
										/* translators: %s: Google account email */
										__( 'as <code>%s</code>', 'shambix-growth-console' ),
										esc_html( $email )
									),
									array( 'code' => array() )
								);
							}
							echo ', ';
							echo esc_html__( 'but the connection test failed', 'shambix-growth-console' );
							if ( ! empty( $gtest['gsc'] ) ) {
								echo ': ' . esc_html( (string) $gtest['gsc'] );
							}
							echo '. ';
							echo esc_html__( 'Confirm properties in Settings, Refresh properties, or Connect with another account.', 'shambix-growth-console' );
							?></p>
							<p class="sgc-wizard-actions">
								<a class="button button-primary" href="<?php echo esc_url( $refresh_url ); ?>"><?php echo esc_html__( 'Refresh properties', 'shambix-growth-console' ); ?></a>
								<?php if ( $client_ok ) : ?>
									<a class="button" href="<?php echo esc_url( $oauth_url ); ?>"><?php echo esc_html__( 'Connect with another account', 'shambix-growth-console' ); ?></a>
								<?php endif; ?>
								<a class="button" href="<?php echo esc_url( $disc_url ); ?>"><?php echo esc_html__( 'Disconnect', 'shambix-growth-console' ); ?></a>
								<a class="button" href="<?php echo esc_url( $settings_g ); ?>"><?php echo esc_html__( 'Settings · Google', 'shambix-growth-console' ); ?></a>
								<a class="button-link" href="<?php echo esc_url( $help_g ); ?>"><?php echo esc_html__( 'How this works', 'shambix-growth-console' ); ?></a>
							</p>
						<?php elseif ( ! $google_auth ) : ?>
							<p><?php echo esc_html__( 'Sign in with a Google account that can read this site in Search Console and GA4.', 'shambix-growth-console' ); ?></p>
							<p class="sgc-wizard-actions">
								<?php if ( $client_ok ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( $oauth_url ); ?>"><?php echo esc_html__( 'Connect with Google', 'shambix-growth-console' ); ?></a>
								<?php else : ?>
									<a class="button button-primary" href="<?php echo esc_url( $settings_g ); ?>"><?php echo esc_html__( 'Open Settings', 'shambix-growth-console' ); ?></a>
								<?php endif; ?>
								<a class="button-link" href="<?php echo esc_url( $help_g ); ?>"><?php echo esc_html__( 'How this works', 'shambix-growth-console' ); ?></a>
							</p>
						<?php else : ?>
							<p><?php
							echo esc_html__( 'Google is signed in', 'shambix-growth-console' );
							if ( $email ) {
								echo ' ';
								echo wp_kses(
									sprintf(
										/* translators: %s: Google account email */
										__( 'as <code>%s</code>', 'shambix-growth-console' ),
										esc_html( $email )
									),
									array( 'code' => array() )
								);
							}
							echo '. ';
							echo esc_html__( 'Pick the matching Search Console property (required) and GA4 property in Settings, or Refresh properties to auto-detect.', 'shambix-growth-console' );
							?></p>
							<p class="sgc-wizard-actions">
								<a class="button button-primary" href="<?php echo esc_url( $refresh_url ); ?>"><?php echo esc_html__( 'Refresh properties', 'shambix-growth-console' ); ?></a>
								<a class="button" href="<?php echo esc_url( $settings_g ); ?>"><?php echo esc_html__( 'Choose properties in Settings', 'shambix-growth-console' ); ?></a>
								<a class="button" href="<?php echo esc_url( $disc_url ); ?>"><?php echo esc_html__( 'Disconnect', 'shambix-growth-console' ); ?></a>
								<a class="button-link" href="<?php echo esc_url( $help_g ); ?>"><?php echo esc_html__( 'How this works', 'shambix-growth-console' ); ?></a>
							</p>
						<?php endif; ?>
					</div>
				</li>

				<li class="sgc-wizard-step <?php echo esc_attr( $step_class( 'cloud' ) ); ?>" data-step="cloud">
					<div class="sgc-wizard-step-mark" aria-hidden="true"><?php echo ! empty( $steps['cloud'] ) ? '✓' : '2'; ?></div>
					<div class="sgc-wizard-step-body">
						<h3><?php echo esc_html__( 'Connect Growth Cloud', 'shambix-growth-console' ); ?></h3>
						<?php if ( ! empty( $steps['cloud'] ) ) : ?>
							<p class="sgc-wizard-ok"><?php echo esc_html__( 'AI credits are ready for profiling and analysis.', 'shambix-growth-console' ); ?></p>
						<?php elseif ( $credits_block ) : ?>
							<p><?php echo esc_html__( 'Growth Cloud is connected.', 'shambix-growth-console' ); ?> <strong><?php echo esc_html( self::credits_gate_message( $gate ) ); ?></strong></p>
							<p class="sgc-wizard-actions">
								<?php if ( ! empty( $gate['portal'] ) ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( $gate['portal'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Add credits', 'shambix-growth-console' ); ?></a>
								<?php endif; ?>
								<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_wizard_recheck_credits' ), 'shamgrco_wizard_recheck_credits' ) ); ?>"><?php echo esc_html__( 'Check again', 'shambix-growth-console' ); ?></a>
								<a class="button-link" href="<?php echo esc_url( $help_c ); ?>"><?php echo esc_html__( 'About credits', 'shambix-growth-console' ); ?></a>
								<a class="button-link" href="<?php echo esc_url( $settings ); ?>"><?php echo esc_html__( 'Settings', 'shambix-growth-console' ); ?></a>
							</p>
						<?php elseif ( 'google' === $current ) : ?>
							<p class="sgc-meta"><?php echo esc_html__( 'Next: paste a site API key from the Growth Cloud portal (powers AI Build and advice).', 'shambix-growth-console' ); ?></p>
						<?php else : ?>
							<p><?php echo esc_html__( 'Create a site key in the portal, paste it below, and save. Credits power AI profiling and advice (not plain Refresh).', 'shambix-growth-console' ); ?></p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sgc-wizard-form">
								<input type="hidden" name="action" value="shamgrco_wizard_cloud"><?php wp_nonce_field( 'shamgrco_wizard_cloud' ); ?>
								<p class="sgc-wizard-fields">
									<label><?php echo esc_html__( 'Site API key', 'shambix-growth-console' ); ?> <input type="password" name="cloud_api_key" class="regular-text" autocomplete="new-password" placeholder="sgc_…" required></label>
								</p>
								<p class="sgc-wizard-actions">
									<button type="submit" class="button button-primary"><?php echo esc_html__( 'Save API key', 'shambix-growth-console' ); ?></button>
									<?php if ( $portal ) : ?>
										<a class="button" href="<?php echo esc_url( $portal ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Open portal', 'shambix-growth-console' ); ?></a>
									<?php endif; ?>
									<a class="button-link" href="<?php echo esc_url( $help_c ); ?>"><?php echo esc_html__( 'About credits', 'shambix-growth-console' ); ?></a>
									<a class="button-link" href="<?php echo esc_url( $settings ); ?>"><?php echo esc_html__( 'Settings', 'shambix-growth-console' ); ?></a>
								</p>
							</form>
						<?php endif; ?>
					</div>
				</li>

				<li class="sgc-wizard-step <?php echo esc_attr( $step_class( 'profile' ) ); ?>" data-step="profile">
					<div class="sgc-wizard-step-mark" aria-hidden="true"><?php echo ! empty( $steps['profile'] ) ? '✓' : '3'; ?></div>
					<div class="sgc-wizard-step-body">
						<h3><?php echo esc_html__( 'Build your site profile', 'shambix-growth-console' ); ?></h3>
						<?php if ( ! empty( $steps['profile'] ) ) : ?>
							<p class="sgc-wizard-ok"><?php
							echo wp_kses(
								sprintf(
									/* translators: %s: profile id */
									__( 'Profile <code>%s</code> is ready.', 'shambix-growth-console' ),
									esc_html( $exist )
								),
								array( 'code' => array() )
							);
							?></p>
						<?php elseif ( in_array( $current, array( 'google', 'cloud' ), true ) ) : ?>
							<p class="sgc-meta"><?php echo esc_html__( 'Next: AI builds hubs, seeds, and context so Refresh knows what your money pages are.', 'shambix-growth-console' ); ?></p>
						<?php else : ?>
							<p><?php echo esc_html__( 'AI invents your site model (hubs, keywords, context). Keep this tab open and answer any questions it asks.', 'shambix-growth-console' ); ?></p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sgc-wizard-form">
								<input type="hidden" name="action" value="shamgrco_wizard_start"><?php wp_nonce_field( 'shamgrco_wizard_start' ); ?>
								<?php if ( ! $exist ) : ?>
									<p class="sgc-wizard-fields">
										<label><?php echo esc_html__( 'Profile id', 'shambix-growth-console' ); ?> <input type="text" name="profile_id" value="<?php echo esc_attr( $suggest_id ); ?>" pattern="[a-z0-9_-]+" required></label>
										<label><?php echo esc_html__( 'Display name', 'shambix-growth-console' ); ?> <input type="text" name="profile_name" value="<?php echo esc_attr( $suggest_name ); ?>" required></label>
									</p>
								<?php else : ?>
									<input type="hidden" name="profile_id" value="<?php echo esc_attr( $exist ); ?>">
									<p><?php
									echo wp_kses(
										sprintf(
											/* translators: 1: profile id, 2: profile status key */
											__( 'Profile <code>%1$s</code> is <em>%2$s</em>, not ready yet.', 'shambix-growth-console' ),
											esc_html( $exist ),
											esc_html( $pstatus )
										),
										array(
											'code' => array(),
											'em'   => array(),
										)
									);
									?></p>
								<?php endif; ?>
								<p class="sgc-wizard-actions">
									<button type="submit" class="button button-primary"><?php echo esc_html( $cta ); ?></button>
									<a class="button" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html__( 'Open Profiles', 'shambix-growth-console' ); ?></a>
								</p>
							</form>
							<p class="sgc-meta"><?php echo esc_html__( 'Already have an export? Import it under Profiles, then run AI Recheck before Refresh.', 'shambix-growth-console' ); ?></p>
						<?php endif; ?>
					</div>
				</li>

				<li class="sgc-wizard-step <?php echo esc_attr( $step_class( 'data' ) ); ?>" data-step="data">
					<div class="sgc-wizard-step-mark" aria-hidden="true"><?php echo ! empty( $steps['data'] ) ? '✓' : '4'; ?></div>
					<div class="sgc-wizard-step-body">
						<h3><?php echo esc_html__( 'Pull your first dashboard', 'shambix-growth-console' ); ?></h3>
						<?php if ( ! empty( $steps['data'] ) ) : ?>
							<p class="sgc-wizard-ok"><?php echo esc_html__( 'Dashboard data is ready.', 'shambix-growth-console' ); ?></p>
						<?php elseif ( 'data' !== $current ) : ?>
							<p class="sgc-meta"><?php echo esc_html__( 'Last step: Refresh pulls Search Console and GA4 (a few minutes; keyword research is the slow part).', 'shambix-growth-console' ); ?></p>
						<?php else : ?>
							<?php $wiz_ai = class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::ai_ready(); ?>
							<p><?php
							echo wp_kses(
								__( 'Run <strong>Refresh data</strong> once. Keep this tab open while it works. Leave <strong>+ AI</strong> on for the first Action plan in the same pass (uses credits).', 'shambix-growth-console' ),
								array( 'strong' => array() )
							);
							?></p>
							<p class="sgc-wizard-actions">
								<label class="sgc-inline"><input type="checkbox" id="sgc-with-ai" value="1" <?php checked( $wiz_ai ); ?> <?php disabled( ! $wiz_ai ); ?>> <?php echo esc_html__( '+ AI', 'shambix-growth-console' ); ?></label>
								<button type="button" class="button button-primary" data-job="refresh"><?php echo esc_html__( 'Refresh data', 'shambix-growth-console' ); ?></button>
							</p>
						<?php endif; ?>
					</div>
				</li>
			</ol>
		</div>
		<?php
	}

	/** Save Growth Cloud API key from Get started step 2, then return to the Dashboard wizard. */
	public static function save_cloud_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_wizard_cloud' );
		$key   = isset( $_POST['cloud_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cloud_api_key'] ) ) : '';
		$saved = SHAMGRCO_Settings::save_cloud_api_key( $key );
		if ( is_wp_error( $saved ) ) {
			set_transient( 'shamgrco_notice_' . get_current_user_id(), $saved->get_error_message(), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=shamgrco' ) );
			exit;
		}
		$msg = __( 'Growth Cloud API key saved.', 'shambix-growth-console' );
		if ( class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled() ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::set_activity_override( 'settings' );
			}
			try {
				SHAMGRCO_Cloud::invalidate_account_cache();
				$me = SHAMGRCO_Cloud::account_cached( true );
				if ( is_wp_error( $me ) ) {
					$msg = sprintf(
						/* translators: %s: error message */
						__( 'Key saved, but the connection test failed: %s', 'shambix-growth-console' ),
						$me->get_error_message()
					);
				} else {
					$bal = isset( $me['balance'] ) ? (int) $me['balance'] : null;
					$msg = ( null !== $bal )
						? sprintf(
							/* translators: %d: credit balance */
							__( 'Growth Cloud connected. Credits: %d.', 'shambix-growth-console' ),
							$bal
						)
						: __( 'Growth Cloud connected.', 'shambix-growth-console' );
					if ( null !== $bal && $bal < self::MIN_CREDITS && 'cloud' === SHAMGRCO_Settings::ai_mode() ) {
						$msg .= ' ' . sprintf(
							/* translators: %d: minimum credits required */
							__( 'At least %d credits are needed to build your site profile.', 'shambix-growth-console' ),
							self::MIN_CREDITS
						);
					}
				}
			} finally {
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::clear_activity_override();
				}
			}
		}
		set_transient( 'shamgrco_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=shamgrco' ) );
		exit;
	}

	/** Create empty draft (if needed) and start profile job → Profiles edit. */
	public static function start_claude() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_wizard_start' );
		if ( ! SHAMGRCO_Settings::ai_ready() ) {
			set_transient( 'shamgrco_notice_' . get_current_user_id(), __( 'Add a Growth Cloud API key in the Get started wizard (step 2) first.', 'shambix-growth-console' ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=shamgrco' ) );
			exit;
		}
		// Fresh balance (not the 5-min cache): block the build until the Cloud site has MIN_CREDITS.
		$gate = self::credits_gate( true );
		if ( ! $gate['ok'] ) {
			set_transient( 'shamgrco_notice_' . get_current_user_id(), self::credits_gate_message( $gate ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=shamgrco' ) );
			exit;
		}
		$id   = SHAMGRCO_Profiles::sanitize_id( isset( $_POST['profile_id'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_id'] ) ) : '' );
		$name = isset( $_POST['profile_name'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_name'] ) ) : $id;
		if ( ! $id ) {
			$id = self::suggest_id();
		}
		if ( ! $name ) {
			$name = get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : $id;
		}
		if ( ! SHAMGRCO_Profiles::exists( $id ) ) {
			$r = SHAMGRCO_Profiles::create( $id, $name, SHAMGRCO_Profiles::empty_model() );
			if ( is_wp_error( $r ) ) {
				set_transient(
					'shamgrco_notice_' . get_current_user_id(),
					sprintf(
						/* translators: %s: error message */
						__( 'Setup: %s', 'shambix-growth-console' ),
						$r->get_error_message()
					),
					60
				);
				wp_safe_redirect( admin_url( 'admin.php?page=shamgrco-profiles' ) );
				exit;
			}
			SHAMGRCO_Profiles::set_default( $id );
		}
		SHAMGRCO_Profiles::set_current( $id );
		if ( (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) < 2 ) {
			update_option( SHAMGRCO_Profiles::SCHEMA_OPT, SHAMGRCO_Profiles::SCHEMA, false );
		}
		$status = SHAMGRCO_Profiles::profile_status( $id );
		$mode   = ( 'needs_claude_check' === $status ) ? 'check' : 'build';
		$job = SHAMGRCO_Jobs::create( 'profile', array(
			'mode'       => $mode,
			'profile_id' => $id,
			'source'     => 'wizard',
		) );
		if ( is_wp_error( $job ) ) {
			set_transient( 'shamgrco_notice_' . get_current_user_id(), $job->get_error_message(), 60 );
		} else {
			$label = ( 'check' === $mode ) ? __( 'AI Recheck', 'shambix-growth-console' ) : __( 'AI Build', 'shambix-growth-console' );
			set_transient(
				'shamgrco_notice_' . get_current_user_id(),
				sprintf(
					/* translators: %s: AI Recheck or AI Build */
					__( '%s started, answer any questions on this page.', 'shambix-growth-console' ),
					$label
				),
				60
			);
		}
		wp_safe_redirect( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $id ) ) );
		exit;
	}
}
