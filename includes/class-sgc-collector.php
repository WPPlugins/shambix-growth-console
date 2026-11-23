<?php
/**
 * Data collection, split into resumable steps (shared hosting kills long requests).
 * PHP port of _kpi_pull_v2.py, _site_audit.py and _kw_research.py.
 * Every step receives the job array by reference and a deadline (unix time); it returns true when finished.
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Collector {

	/* ================================================================ helpers */
	public static function today() {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	public static function d( $n ) {
		return self::today()->modify( '-' . (int) $n . ' days' )->format( 'Y-m-d' );
	}

	public static function path( $u ) {
		$p = preg_replace( '~^https?://[^/]+~i', '', (string) $u );
		return '' === $p ? '/' : $p;
	}

	/**
	 * Normalize a path for map keys / lookup: leading slash, no query/hash, trailing slash except root.
	 *
	 * @param string $path
	 * @return string
	 */
	public static function path_key( $path ) {
		$path = self::path( $path );
		$path = preg_replace( '~[?#].*$~', '', $path );
		if ( '' === $path || '/' === $path ) {
			return '/';
		}
		if ( '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		return trailingslashit( $path );
	}

	/** @var array<string,array|false> Request cache for resolve_path_object (false = miss). */
	private static $path_obj_cache = array();

	/** @var array<string,array>|null path_key → term object, built once per request. */
	private static $term_by_path = null;

	/**
	 * Resolve a site path to a post or public taxonomy term (exact link match).
	 * Home `/` → static front page when set. Terms: one-shot path index (WPML/Polylang languages).
	 *
	 * @param string $path
	 * @return array{type:string,id:int,taxonomy?:string}|null
	 */
	public static function resolve_path_object( $path ) {
		$key = self::path_key( $path );
		if ( isset( self::$path_obj_cache[ $key ] ) ) {
			$hit = self::$path_obj_cache[ $key ];
			return false === $hit ? null : $hit;
		}
		$obj = self::resolve_path_object_uncached( $key );
		self::$path_obj_cache[ $key ] = $obj ? $obj : false;
		return $obj;
	}

	/**
	 * @param string $key path_key() form.
	 * @return array{type:string,id:int,taxonomy?:string}|null
	 */
	private static function resolve_path_object_uncached( $key ) {
		if ( '/' === $key ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$id = (int) get_option( 'page_on_front' );
				if ( $id > 0 ) {
					return array( 'type' => 'post', 'id' => $id );
				}
			}
			return null;
		}

		// Skip obvious non-content probes (assets, feeds, tech paths).
		if ( preg_match( '~\.(?:php|xml|txt|js|css|map|json|jpg|jpeg|png|gif|webp|svg|ico|woff2?|ttf|eot|pdf|zip)(?:$|[?#])~i', $key ) ) {
			return null;
		}
		if ( preg_match( '~^/(?:wp-admin|wp-json|wp-content|wp-includes|feed|comments/feed)(?:/|$)~i', $key ) ) {
			return null;
		}

		$abs = home_url( $key );
		$id  = (int) url_to_postid( $abs );
		if ( ! $id ) {
			$id = (int) url_to_postid( home_url( untrailingslashit( $key ) ) );
		}
		if ( $id > 0 ) {
			return array( 'type' => 'post', 'id' => $id );
		}

		$idx = self::term_path_index();
		return isset( $idx[ $key ] ) ? $idx[ $key ] : null;
	}

	/**
	 * Third-party filter by variable tag (WPML/Polylang; avoids PrefixAllGlobals on literal hooks).
	 *
	 * @param string $tag Filter name.
	 * @param mixed  $value Default.
	 * @param mixed  ...$args Extra args.
	 * @return mixed
	 */
	private static function third_party_filter( $tag, $value = null, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WPML/Polylang API hooks.
		return apply_filters( $tag, $value, ...$args );
	}

	/**
	 * Third-party action by variable tag (WPML/Polylang).
	 *
	 * @param string $tag Action name.
	 * @param mixed  ...$args Args.
	 */
	private static function third_party_action( $tag, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WPML/Polylang API hooks.
		do_action( $tag, ...$args );
	}

	/**
	 * Language codes to index term links under (current only when monolingual).
	 *
	 * @return string[] Empty string means "no switch".
	 */
	private static function term_index_lang_codes() {
		$wpml_active = 'wpml_active_languages';
		if ( has_filter( $wpml_active ) ) {
			$langs = self::third_party_filter( $wpml_active, null, array( 'skip_missing' => 0 ) );
			if ( is_array( $langs ) && $langs ) {
				$codes = array();
				foreach ( $langs as $code => $row ) {
					$c = is_array( $row ) && isset( $row['code'] ) ? (string) $row['code'] : (string) $code;
					if ( '' !== $c ) {
						$codes[] = $c;
					}
				}
				$codes = array_values( array_unique( $codes ) );
				if ( $codes ) {
					return $codes;
				}
			}
		}
		if ( function_exists( 'pll_languages_list' ) ) {
			$list = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $list ) && $list ) {
				return array_values( array_filter( array_map( 'strval', $list ) ) );
			}
		}
		return array( '' );
	}

	/**
	 * One-shot map of public term archive paths → term refs (skip Woo attribute taxonomies).
	 *
	 * @return array<string,array{type:string,id:int,taxonomy:string}>
	 */
	private static function term_path_index() {
		if ( is_array( self::$term_by_path ) ) {
			return self::$term_by_path;
		}
		self::$term_by_path = array();
		// Money / content archives only (skip Woo attributes and other public noise that blow object-cache).
		$prefer = array( 'product_cat', 'product_tag', 'category', 'post_tag' );
		$taxes  = array();
		foreach ( $prefer as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$taxes[] = $tax;
			}
		}
		if ( ! $taxes ) {
			return self::$term_by_path;
		}

		$wpml_switch  = 'wpml_switch_language';
		$wpml_current = 'wpml_current_language';
		$wpml_default = 'wpml_default_language';
		$pll_switch   = 'pll_switch_language';
		$can_wpml     = has_action( $wpml_switch );
		$codes        = self::term_index_lang_codes();

		foreach ( $codes as $code ) {
			$prev_lang = null;
			$lang_mode = null;
			if ( '' !== $code && $can_wpml ) {
				$prev_lang = self::third_party_filter( $wpml_current, null );
				self::third_party_action( $wpml_switch, $code );
				$lang_mode = 'wpml';
			} elseif ( '' !== $code && function_exists( 'PLL' ) && function_exists( 'pll_current_language' ) ) {
				$pll = PLL();
				$prev_lang = pll_current_language( 'slug' );
				if ( is_object( $pll ) && method_exists( $pll, 'set_current_language' ) ) {
					$pll->set_current_language( $code );
					$lang_mode = 'pll';
				} elseif ( has_action( $pll_switch ) ) {
					self::third_party_action( $pll_switch, $code );
					$lang_mode = 'pll';
				}
			}
			try {
				foreach ( $taxes as $tax ) {
					$terms = get_terms(
						array(
							'taxonomy'   => $tax,
							'hide_empty' => false,
							'number'     => 1500,
						)
					);
					if ( is_wp_error( $terms ) || empty( $terms ) ) {
						continue;
					}
					foreach ( $terms as $term ) {
						$link = get_term_link( $term );
						if ( is_wp_error( $link ) ) {
							continue;
						}
						$pk = self::path_key( $link );
						if ( '/' === $pk || isset( self::$term_by_path[ $pk ] ) ) {
							continue;
						}
						self::$term_by_path[ $pk ] = array(
							'type'     => 'term',
							'id'       => (int) $term->term_id,
							'taxonomy' => (string) $tax,
						);
					}
				}
			} finally {
				if ( 'wpml' === $lang_mode ) {
					$restore = $prev_lang ? $prev_lang : self::third_party_filter( $wpml_default, null );
					self::third_party_action( $wpml_switch, $restore );
				} elseif ( 'pll' === $lang_mode && $prev_lang ) {
					$pll = function_exists( 'PLL' ) ? PLL() : null;
					if ( is_object( $pll ) && method_exists( $pll, 'set_current_language' ) ) {
						$pll->set_current_language( $prev_lang );
					} elseif ( has_action( $pll_switch ) ) {
						self::third_party_action( $pll_switch, $prev_lang );
					}
				}
			}
		}

		return self::$term_by_path;
	}

	/**
	 * Map a URL path to WP live status for digest/AI: live|scheduled|draft|private|pending|unknown.
	 * Home `/` is always live. Posts via resolve; public taxonomy terms count as live.
	 *
	 * @param string $path
	 * @return string
	 */
	public static function path_post_status( $path ) {
		$key = self::path_key( $path );
		if ( '/' === $key ) {
			return 'live';
		}
		$obj = self::resolve_path_object( $key );
		if ( ! $obj ) {
			return 'unknown';
		}
		if ( 'term' === $obj['type'] ) {
			return 'live';
		}
		$st = get_post_status( (int) $obj['id'] );
		if ( 'publish' === $st ) {
			return 'live';
		}
		if ( 'future' === $st ) {
			return 'scheduled';
		}
		if ( in_array( $st, array( 'draft', 'private', 'pending' ), true ) ) {
			return $st;
		}
		return 'unknown';
	}

	/**
	 * Resolve unique paths → WP admin edit URLs (keys via path_key).
	 * Posts/pages and public taxonomy terms the current user can edit.
	 *
	 * @param string[] $paths
	 * @return array<string,string>
	 */
	public static function path_edit_map( $paths ) {
		$out = array();
		foreach ( (array) $paths as $p ) {
			$key = self::path_key( $p );
			if ( isset( $out[ $key ] ) ) {
				continue;
			}
			$obj = self::resolve_path_object( $key );
			if ( ! $obj ) {
				continue;
			}
			if ( 'term' === $obj['type'] ) {
				$tid = (int) $obj['id'];
				$tax = isset( $obj['taxonomy'] ) ? (string) $obj['taxonomy'] : '';
				if ( ! $tid || ! $tax || ! current_user_can( 'edit_term', $tid ) ) {
					continue;
				}
				$link = get_edit_term_link( $tid, $tax );
				if ( $link && ! is_wp_error( $link ) ) {
					$out[ $key ] = $link;
				}
				continue;
			}
			$id = (int) $obj['id'];
			if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$link = get_edit_post_link( $id, 'raw' );
			if ( $link ) {
				$out[ $key ] = $link;
			}
		}
		return $out;
	}

	/**
	 * Resolve unique paths → path_status map (keys via path_key).
	 *
	 * @param string[] $paths
	 * @return array<string,string>
	 */
	public static function path_status_map( $paths ) {
		$out = array();
		foreach ( (array) $paths as $p ) {
			$key = self::path_key( $p );
			if ( isset( $out[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = self::path_post_status( $key );
		}
		return $out;
	}

	public static function path_if_url( $v ) {
		return ( is_string( $v ) && preg_match( '~^https?://~i', $v ) ) ? self::path( $v ) : $v;
	}

	private static function slim( $r, $dims ) {
		$o = array();
		foreach ( $dims as $i => $k ) {
			$o[ $k ] = $r['keys'][ $i ];
		}
		$o['c'] = (int) round( $r['clicks'] );
		$o['i'] = (int) round( $r['impressions'] );
		$o['p'] = round( $r['position'], 1 );
		return $o;
	}

	private static function work() {
		return SHAMGRCO_Store::get( 'kpi_work', array() );
	}

	private static function save_work( $w ) {
		SHAMGRCO_Store::put( 'kpi_work', $w );
	}

	private static function fail_soft( &$job, $step, $err ) {
		$msg = is_wp_error( $err ) ? $err->get_error_message() : (string) $err;
		$job['warnings'][] = $step . ': ' . $msg;
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			$ch = 'job';
			if ( 0 === strpos( (string) $step, 'gsc' ) ) {
				$ch = 'gsc';
			} elseif ( 0 === strpos( (string) $step, 'ga4' ) ) {
				$ch = 'ga4';
			}
			SHAMGRCO_Log::add(
				$ch,
				false,
				is_wp_error( $err ) ? $err->get_error_code() : 'warn',
				$step . ': ' . $msg,
				array( 'step' => $step ),
				$msg,
				array(
					'method' => 'JOB',
					'url'    => 'refresh/' . sanitize_key( (string) $step ),
				)
			);
		}
	}

	/* ================================================================ KPI pull (GSC + GA4) */
	public static function step_init( &$job ) {
		$hubs = SHAMGRCO_Settings::hubs();
		$slim_hubs = array();
		foreach ( $hubs as $k => $h ) {
			$row = array(
				'label'  => isset( $h['label'] ) ? $h['label'] : $k,
				'legacy' => array_values( (array) ( isset( $h['legacy'] ) ? $h['legacy'] : array() ) ),
			);
			foreach ( SHAMGRCO_Profiles::hub_lang_codes( $h ) as $code ) {
				$row[ $code ] = array_values( (array) $h[ $code ] );
			}
			$slim_hubs[ $k ] = $row;
		}
		$w = array(
			'generated' => self::today()->format( 'Y-m-d' ),
			'version'   => 2,
			'hubs'      => $slim_hubs,
			'site'      => SHAMGRCO_Settings::get( 'gsc_site' ),
			'ga4_property' => SHAMGRCO_Settings::get( 'ga4_property' ),
			'ranges'    => array(
				// Inclusive day counts with GSC lag ending at d(3): N days → start = d(3+N-1).
				'last28' => array( self::d( 30 ), self::d( 3 ) ),
				'prev28' => array( self::d( 58 ), self::d( 31 ) ),
				'last90' => array( self::d( 92 ), self::d( 3 ) ),
				'prev90' => array( self::d( 182 ), self::d( 93 ) ),
			),
		);
		self::save_work( $w );
		return true;
	}

	public static function step_gsc_daily( &$job ) {
		$g = new SHAMGRCO_Google();
		$w = self::work();
		// End at d(3) with dataState=final (gsc_query): skip GSC incomplete recent days that dip charts.
		$r = $g->gsc_query( array( self::d( 490 ), self::d( 3 ) ), array( 'date' ) );
		if ( is_wp_error( $r ) ) {
			throw new Exception( esc_html( 'Search Console: ' . $r->get_error_message() ) );
		}
		$w['gsc_daily'] = array();
		foreach ( $r as $x ) {
			$w['gsc_daily'][] = array( 'd' => $x['keys'][0], 'c' => (int) round( $x['clicks'] ), 'i' => (int) round( $x['impressions'] ), 'p' => round( $x['position'], 1 ) );
		}
		usort( $w['gsc_daily'], function ( $a, $b ) { return strcmp( $a['d'], $b['d'] ); } );
		foreach ( $w['ranges'] as $name => $rng ) {
			$c = 0;
			$i = 0;
			foreach ( $w['gsc_daily'] as $x ) {
				if ( $x['d'] >= $rng[0] && $x['d'] <= $rng[1] ) {
					$c += $x['c'];
					$i += $x['i'];
				}
			}
			$w[ 'gsc_' . $name ] = array( 'clicks' => $c, 'impr' => $i );
		}
		self::save_work( $w );
		return true;
	}

	/**
	 * RE2 page filter for hub / service URLs (same shape as step_gsc_svc_daily).
	 *
	 * @param array $hubs Work hubs map.
	 * @return array|null dimensionFilterGroups, or null when no hub paths (skip the GSC call).
	 */
	public static function hub_page_filter_groups( $hubs ) {
		$svc = self::service_urls( $hubs );
		if ( ! $svc ) {
			return null;
		}
		$host = (string) wp_parse_url( SHAMGRCO_Settings::get( 'site_base' ), PHP_URL_HOST );
		$bare = preg_replace( '/^www\./', '', $host );
		if ( '' === $bare ) {
			return null;
		}
		$alts = implode(
			'|',
			array_map(
				function ( $u ) {
					return str_replace( '.', '\\.', $u );
				},
				$svc
			)
		);
		// RE2 syntax (Google): no lookarounds; escape dots only (paths are simple).
		$expr = '^https?://(www\\.)?' . str_replace( '.', '\\.', $bare ) . '(' . $alts . ')$';
		return array(
			array(
				'filters' => array(
					array(
						'dimension'  => 'page',
						'operator'   => 'includingRegex',
						'expression' => $expr,
					),
				),
			),
		);
	}

	/** Several GSC slices, one per call so a slow host never times out. */
	public static function step_gsc_slices( &$job, $deadline ) {
		$w    = self::work();
		$R    = $w['ranges'];
		// Tuple: key, range, dims, slim names, has_page, optional filters (null = none).
		$hub_filters = self::hub_page_filter_groups( isset( $w['hubs'] ) ? $w['hubs'] : array() );
		$jobs        = array(
			array( 'gsc_queries_l90', $R['last90'], array( 'query' ), array( 'q' ), false, null ),
			array( 'gsc_queries_l28', $R['last28'], array( 'query' ), array( 'q' ), false, null ),
			array( 'gsc_queries_p28', $R['prev28'], array( 'query' ), array( 'q' ), false, null ),
			array( 'gsc_queries_p90', $R['prev90'], array( 'query' ), array( 'q' ), false, null ),
			array( 'gsc_pages_l90', $R['last90'], array( 'page' ), array( 'page' ), true, null ),
			array( 'gsc_pages_p90', $R['prev90'], array( 'page' ), array( 'page' ), true, null ),
			array( 'gsc_page_query_l90', $R['last90'], array( 'page', 'query' ), array( 'page', 'q' ), true, null ),
			// Hub-filtered page×query prior (not full-site). Skip call when no hub URLs.
			array( 'gsc_hub_page_query_p90', $R['prev90'], array( 'page', 'query' ), array( 'page', 'q' ), true, $hub_filters ),
			array( 'gsc_country_l90', $R['last90'], array( 'country' ), array( 'country' ), false, null ),
			array( 'gsc_country_p90', $R['prev90'], array( 'country' ), array( 'country' ), false, null ),
			array( 'gsc_device_l90', $R['last90'], array( 'device' ), array( 'device' ), false, null ),
		);
		$g   = new SHAMGRCO_Google();
		$cur = isset( $job['cursor'] ) ? (int) $job['cursor'] : 0;
		while ( $cur < count( $jobs ) ) {
			list( $key, $rng, $dims, $names, $has_page, $filters ) = array_pad( $jobs[ $cur ], 6, null );
			if ( 'gsc_hub_page_query_p90' === $key && null === $filters ) {
				$w[ $key ]     = array();
				$cur++;
				$job['cursor'] = $cur;
				if ( time() >= $deadline ) {
					break;
				}
				continue;
			}
			$r = $g->gsc_query( $rng, $dims, 25000, $filters );
			if ( is_wp_error( $r ) ) {
				self::fail_soft( $job, $key, $r );
				$r = array();
			}
			$rows = array();
			foreach ( $r as $x ) {
				$o = self::slim( $x, $names );
				if ( $has_page ) {
					$o['page'] = self::path( $x['keys'][0] );
				}
				$rows[] = $o;
			}
			if ( 'gsc_country_l90' === $key || 'gsc_country_p90' === $key ) {
				$rows = array_slice( $rows, 0, 25 );
			}
			$w[ $key ] = $rows;
			$cur++;
			$job['cursor'] = $cur;
			if ( time() >= $deadline ) {
				break;
			}
		}
		self::save_work( $w );
		if ( $cur >= count( $jobs ) ) {
			unset( $job['cursor'] );
			return true;
		}
		return false;
	}

	public static function service_urls( $hubs ) {
		$svc = array();
		foreach ( $hubs as $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			foreach ( SHAMGRCO_Profiles::hub_paths( $h, true ) as $u ) {
				$svc[ $u ] = true;
			}
		}
		// Phase 4: also pull dated Done task pages (cap 30) into gsc_svc_daily.
		foreach ( self::done_task_pages( 30 ) as $u ) {
			$svc[ $u ] = true;
		}
		$svc = array_keys( $svc );
		sort( $svc );
		return $svc;
	}

	/**
	 * Paths from plan tasks marked Done with a date (skip boolean Done without at).
	 *
	 * @param int $cap Max Done pages to include.
	 * @return string[]
	 */
	public static function done_task_pages( $cap = 30 ) {
		$out = array();
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return $out;
		}
		$done = SHAMGRCO_Profiles::get_plan_done();
		$plan = SHAMGRCO_Profiles::get_plan();
		if ( ! is_array( $done ) || ! $done ) {
			return $out;
		}
		$by_id = array();
		foreach ( (array) $plan as $t ) {
			if ( is_array( $t ) && ! empty( $t['id'] ) ) {
				$by_id[ (string) $t['id'] ] = $t;
			}
		}
		foreach ( $done as $id => $tick ) {
			if ( ! is_array( $tick ) || empty( $tick['at'] ) ) {
				continue;
			}
			$page = '';
			if ( ! empty( $tick['page'] ) ) {
				$page = (string) $tick['page'];
			} elseif ( isset( $by_id[ (string) $id ]['page'] ) ) {
				$page = (string) $by_id[ (string) $id ]['page'];
			}
			$page = trim( $page );
			if ( '' === $page ) {
				continue;
			}
			$out[] = self::path( $page );
			if ( count( $out ) >= (int) $cap ) {
				break;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Path suffix of the synthetic page that carries folded topic rows (prefix-matches its hub, never a real URL). */
	const TOPIC_ROW_SUFFIX = '__posts/';

	/** @var bool Set by topic_paths() when a topic hit the per-topic post cap. */
	private static $topic_truncated = false;

	/**
	 * Blog / editorial: map every published post filed under a topic hub (a category / tag archive) to that hub.
	 * Reads term relationships directly (no WP_Query), so WPML / Polylang language filters cannot hide translated posts.
	 * A post in several topics counts once: the first hub in profile order wins (matches the single-valued page2hub).
	 *
	 * @param array $hubs Work hubs map.
	 * @return array<string,string> path_key => hub key
	 */
	public static function topic_paths( $hubs ) {
		$map                    = array();
		$cap                    = 3000;
		self::$topic_truncated = false;
		// Terms that are themselves a topic hub: a parent hub must not swallow a child hub's posts.
		$own = array();
		foreach ( (array) $hubs as $hub_key => $hub ) {
			if ( ! is_array( $hub ) ) {
				continue;
			}
			foreach ( SHAMGRCO_Profiles::hub_paths( $hub, false ) as $path ) {
				$obj = self::resolve_path_object( $path );
				if ( $obj && 'term' === $obj['type'] && ! empty( $obj['taxonomy'] ) ) {
					$own[ (string) $hub_key ][] = array( (int) $obj['id'], $obj['taxonomy'] );
				}
			}
		}
		foreach ( (array) $hubs as $hub_key => $hub ) {
			if ( ! is_array( $hub ) ) {
				continue;
			}
			$ids = array();
			foreach ( SHAMGRCO_Profiles::hub_paths( $hub, false ) as $path ) {
				$obj = self::resolve_path_object( $path );
				if ( ! $obj || 'term' !== $obj['type'] || empty( $obj['taxonomy'] ) ) {
					continue;
				}
				$terms = array( (int) $obj['id'] );
				$kids  = get_term_children( (int) $obj['id'], $obj['taxonomy'] );
				if ( ! is_wp_error( $kids ) ) {
					$skip = array();
					foreach ( $own as $other_key => $pairs ) {
						if ( (string) $hub_key === (string) $other_key ) {
							continue;
						}
						foreach ( $pairs as $pr ) {
							if ( $pr[1] !== $obj['taxonomy'] || $pr[0] === (int) $obj['id'] ) {
								continue;
							}
							$skip[] = $pr[0];
							$sub    = get_term_children( $pr[0], $pr[1] );
							if ( ! is_wp_error( $sub ) ) {
								$skip = array_merge( $skip, array_map( 'intval', $sub ) );
							}
						}
					}
					$terms = array_merge( $terms, array_diff( array_map( 'intval', $kids ), $skip ) );
				}
				$found = get_objects_in_term( $terms, $obj['taxonomy'] );
				if ( ! is_wp_error( $found ) ) {
					$ids = array_merge( $ids, array_map( 'intval', $found ) );
				}
			}
			$ids = array_unique( $ids );
			if ( count( $ids ) > $cap ) {
				self::$topic_truncated = true;
				$ids                   = array_slice( $ids, 0, $cap );
			}
			if ( ! $ids ) {
				continue;
			}
			_prime_post_caches( $ids, false, false );
			foreach ( $ids as $id ) {
				if ( 'publish' !== get_post_status( $id ) || ! is_post_type_viewable( get_post_type( $id ) ) ) {
					continue;
				}
				$link = get_permalink( $id );
				if ( ! $link ) {
					continue;
				}
				$pk = self::path_key( $link );
				if ( ! isset( $map[ $pk ] ) ) {
					$map[ $pk ] = (string) $hub_key;
				}
			}
		}
		return $map;
	}

	/**
	 * Fold per-post daily rows into one row per (day, topic) so gsc_svc_daily stays small and every
	 * existing consumer (hub weekly series, service KPI, change panel) keeps working unchanged.
	 * Rows for hub-own URLs / Done-task pages stay raw; pages that belong to no topic are dropped.
	 *
	 * @param array $rows   Rows {d, page, c, i, p} with page already a site path.
	 * @param array $topics path_key => hub key (topic_paths()).
	 * @param array $raw    path_key => true: keep these rows untouched.
	 * @param array $anchor hub key => synthetic anchor page for the folded rows.
	 * @return array
	 */
	public static function fold_topic_rows( $rows, $topics, $raw, $anchor ) {
		$out = array();
		$agg = array();
		foreach ( $rows as $r ) {
			$pk = self::path_key( $r['page'] );
			if ( isset( $raw[ $pk ] ) ) {
				$out[] = $r;
				continue;
			}
			if ( ! isset( $topics[ $pk ] ) || ! isset( $anchor[ $topics[ $pk ] ] ) ) {
				continue;
			}
			$h = $topics[ $pk ];
			$k = $h . "\0" . $r['d'];
			if ( ! isset( $agg[ $k ] ) ) {
				$agg[ $k ] = array( 'd' => $r['d'], 'page' => $anchor[ $h ], 'c' => 0, 'i' => 0, 'pw' => 0.0 );
			}
			$agg[ $k ]['c']  += (int) $r['c'];
			$agg[ $k ]['i']  += (int) $r['i'];
			$agg[ $k ]['pw'] += (float) $r['p'] * (int) $r['i'];
		}
		ksort( $agg );
		foreach ( $agg as $a ) {
			$out[] = array( 'd' => $a['d'], 'page' => $a['page'], 'c' => $a['c'], 'i' => $a['i'], 'p' => $a['i'] ? round( $a['pw'] / $a['i'], 1 ) : 0.0 );
		}
		return $out;
	}

	public static function step_gsc_svc_daily( &$job ) {
		$w       = self::work();
		$hubs    = isset( $w['hubs'] ) ? $w['hubs'] : array();
		$filters = self::hub_page_filter_groups( $hubs );
		$w['gsc_svc_daily'] = array();
		// Blog / editorial: posts count toward their topic. Empty for every other kind (Builder merge is then a no-op).
		$topics = SHAMGRCO_Profiles::is_content_site() ? self::topic_paths( $hubs ) : array();
		$w['topic_paths']      = $topics;
		$w['topic_truncated']  = $topics && self::$topic_truncated;
		$w['gsc_svc_truncated'] = false;
		if ( null === $filters ) {
			self::save_work( $w );
			return true;
		}
		if ( $topics ) {
			$filters = null; // Unfiltered (date, page) pull, folded below; GSC pages through up to 100k rows.
		}
		$r = ( new SHAMGRCO_Google() )->gsc_query( array( self::d( 115 ), self::d( 3 ) ), array( 'date', 'page' ), 25000, $filters );
		if ( is_wp_error( $r ) ) {
			self::fail_soft( $job, 'gsc_svc_daily', $r );
		} else {
			if ( $topics && count( $r ) >= 100000 ) {
				$w['gsc_svc_truncated'] = true; // GSC row cap: the lowest-traffic post-days are missing.
			}
			foreach ( $r as $x ) {
				$w['gsc_svc_daily'][] = array( 'd' => $x['keys'][0], 'page' => self::path( $x['keys'][1] ), 'c' => (int) round( $x['clicks'] ), 'i' => (int) round( $x['impressions'] ), 'p' => round( $x['position'], 1 ) );
			}
			if ( $topics ) {
				$anchor = array();
				foreach ( $hubs as $hub_key => $hub ) {
					$paths = is_array( $hub ) ? SHAMGRCO_Profiles::hub_paths( $hub, false ) : array();
					if ( $paths ) {
						$anchor[ (string) $hub_key ] = self::path_key( $paths[0] ) . self::TOPIC_ROW_SUFFIX;
					}
				}
				$raw = array_fill_keys( array_map( array( __CLASS__, 'path_key' ), self::service_urls( $hubs ) ), true );
				$w['gsc_svc_daily'] = self::fold_topic_rows( $w['gsc_svc_daily'], $topics, $raw, $anchor );
			}
		}
		self::save_work( $w );
		return true;
	}

	/**
	 * Daily impressions for buyer-intent queries (sparkline source).
	 * GSC RE2 filter approximates Builder qclass (buyer, excluding brand/hobby).
	 *
	 * @param array $job
	 * @return bool
	 */
	public static function step_gsc_buyer_daily( &$job ) {
		$w     = self::work();
		$buyer = trim( (string) SHAMGRCO_Settings::get( 'regex_buyer' ) );
		$w['gsc_buyer_daily'] = array();
		if ( '' === $buyer ) {
			self::save_work( $w );
			return true;
		}
		$include = array(
			array(
				'dimension'  => 'query',
				'operator'   => 'includingRegex',
				'expression' => $buyer,
			),
		);
		$filters = $include;
		foreach ( array( 'brand', 'hobby' ) as $k ) {
			$pat = trim( (string) SHAMGRCO_Settings::get( 'regex_' . $k ) );
			if ( '' === $pat ) {
				continue;
			}
			$filters[] = array(
				'dimension'  => 'query',
				'operator'   => 'excludingRegex',
				'expression' => $pat,
			);
		}
		$g     = new SHAMGRCO_Google();
		$range = array( self::d( 115 ), self::d( 3 ) );
		// Prefer buyer ∩ ¬brand ∩ ¬hobby; if GSC rejects the combined RE2, retry buyer-only.
		$attempts = array( $filters );
		if ( count( $filters ) > 1 ) {
			$attempts[] = $include;
		}
		$r = null;
		foreach ( $attempts as $idx => $filt ) {
			$r = $g->gsc_query(
				$range,
				array( 'date' ),
				25000,
				array(
					array(
						'groupType' => 'and',
						'filters'   => $filt,
					),
				)
			);
			if ( ! is_wp_error( $r ) ) {
				break;
			}
			if ( 0 === $idx && count( $attempts ) > 1 ) {
				self::fail_soft( $job, 'gsc_buyer_daily_excludes', $r );
				continue;
			}
			self::fail_soft( $job, 'gsc_buyer_daily', $r );
		}
		if ( ! is_wp_error( $r ) && is_array( $r ) ) {
			foreach ( $r as $x ) {
				$w['gsc_buyer_daily'][] = array(
					'd' => $x['keys'][0],
					'c' => (int) round( $x['clicks'] ),
					'i' => (int) round( $x['impressions'] ),
					'p' => round( $x['position'], 1 ),
				);
			}
			usort(
				$w['gsc_buyer_daily'],
				static function ( $a, $b ) {
					return strcmp( $a['d'], $b['d'] );
				}
			);
		}
		self::save_work( $w );
		return true;
	}

	public static function step_gsc_inspect( &$job, $deadline ) {
		$w    = self::work();
		$base = SHAMGRCO_Settings::get( 'site_base' );
		$urls = array();
		foreach ( $w['hubs'] as $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$urls = array_merge( $urls, SHAMGRCO_Profiles::hub_paths( $h, false ) );
		}
		$cur = isset( $job['cursor'] ) ? (int) $job['cursor'] : 0;
		if ( 0 === $cur ) {
			$w['url_inspection'] = array();
		}
		$g = new SHAMGRCO_Google();
		while ( $cur < count( $urls ) ) {
			$u   = $urls[ $cur ];
			$res = $g->gsc_inspect( $base . $u );
			if ( is_wp_error( $res ) ) {
				$w['url_inspection'][] = array( 'page' => $u, 'error' => substr( $res->get_error_message(), 0, 160 ) );
			} else {
				$s = isset( $res['indexStatusResult'] ) ? $res['indexStatusResult'] : array();
				$w['url_inspection'][] = array(
					'page'            => $u,
					'verdict'         => isset( $s['verdict'] ) ? $s['verdict'] : null,
					'coverage'        => isset( $s['coverageState'] ) ? $s['coverageState'] : null,
					'lastCrawl'       => isset( $s['lastCrawlTime'] ) ? $s['lastCrawlTime'] : null,
					'googleCanonical' => self::path( isset( $s['googleCanonical'] ) ? $s['googleCanonical'] : '' ),
					'fetch'           => isset( $s['pageFetchState'] ) ? $s['pageFetchState'] : null,
				);
			}
			$cur++;
			if ( time() >= $deadline ) {
				break;
			}
		}
		$job['cursor'] = $cur;
		self::save_work( $w );
		if ( $cur >= count( $urls ) ) {
			unset( $job['cursor'] );
			return true;
		}
		return false;
	}

	public static function step_gsc_sitemaps( &$job ) {
		$w = self::work();
		$r = ( new SHAMGRCO_Google() )->gsc_sitemaps();
		if ( is_wp_error( $r ) ) {
			$w['sitemaps_error'] = substr( $r->get_error_message(), 0, 160 );
		} else {
			$w['sitemaps'] = array();
			foreach ( $r as $s ) {
				$w['sitemaps'][] = array( 'path' => isset( $s['path'] ) ? $s['path'] : '', 'lastDownloaded' => isset( $s['lastDownloaded'] ) ? $s['lastDownloaded'] : null, 'errors' => isset( $s['errors'] ) ? $s['errors'] : null, 'warnings' => isset( $s['warnings'] ) ? $s['warnings'] : null );
			}
		}
		self::save_work( $w );
		return true;
	}

	public static function step_ga4( &$job, $deadline ) {
		$w = self::work();
		if ( ! SHAMGRCO_Settings::get( 'ga4_property' ) ) {
			$w['ga4'] = array( 'error' => 'No GA4 property configured' );
			self::save_work( $w );
			return true;
		}
		$G90 = array( self::d( 91 ), self::d( 1 ) );
		$L28 = isset( $w['ranges']['last28'] ) ? $w['ranges']['last28'] : array( self::d( 30 ), self::d( 3 ) );
		$P28 = isset( $w['ranges']['prev28'] ) ? $w['ranges']['prev28'] : array( self::d( 58 ), self::d( 31 ) );
		$org_filter = array(
			'filter' => array(
				'fieldName'    => 'sessionDefaultChannelGroup',
				'stringFilter' => array(
					'matchType' => 'EXACT',
					'value'     => 'Organic Search',
				),
			),
		);
		// 90d rows keep Tracking tab / verdict; *_l28 / *_p28 align Overview KPIs with GSC last28 vs prev28.
		// Tuple: dims, mets, range, limit, order_metric, optional dimensionFilter.
		$jobs = array(
			'events'       => array( array( 'eventName' ), array( 'eventCount', 'keyEvents' ), $G90, 100, 'eventCount', null ),
			'events_l28'   => array( array( 'eventName' ), array( 'eventCount', 'keyEvents' ), $L28, 100, 'eventCount', null ),
			'events_p28'   => array( array( 'eventName' ), array( 'eventCount', 'keyEvents' ), $P28, 100, 'eventCount', null ),
			'channels'     => array( array( 'sessionDefaultChannelGroup' ), array( 'sessions', 'engagedSessions', 'keyEvents' ), $G90, 20, 'sessions', null ),
			// Limit 100 + keyEvents appended (indexes [2]..[5]); Builder packs carefully.
			'sources'      => array( array( 'sessionSource', 'sessionMedium' ), array( 'sessions', 'engagedSessions', 'averageSessionDuration', 'keyEvents' ), $G90, 100, 'sessions', null ),
			'sources_l28'  => array( array( 'sessionSource', 'sessionMedium' ), array( 'sessions', 'engagedSessions', 'averageSessionDuration', 'keyEvents' ), $L28, 100, 'sessions', null ),
			'sources_p28'  => array( array( 'sessionSource', 'sessionMedium' ), array( 'sessions', 'engagedSessions', 'averageSessionDuration', 'keyEvents' ), $P28, 100, 'sessions', null ),
			'landing'      => array( array( 'landingPagePlusQueryString', 'sessionDefaultChannelGroup' ), array( 'sessions', 'engagedSessions', 'keyEvents' ), $G90, 250, 'sessions', null ),
			'countries'    => array( array( 'country' ), array( 'sessions', 'engagedSessions' ), $G90, 25, 'sessions', null ),
			'monthly'      => array( array( 'yearMonth', 'sessionDefaultChannelGroup' ), array( 'sessions', 'engagedSessions', 'keyEvents' ), array( self::d( 400 ), self::d( 1 ) ), 500, null, null ),
			// Organic Search sessions by ISO week (Search visits spark; filter matches organic_channel_*).
			'weekly_org'   => array( array( 'isoYearIsoWeek' ), array( 'sessions' ), array( self::d( 120 ), self::d( 1 ) ), 60, null, $org_filter ),
			'lead_events'      => array( array( 'eventName', 'pagePath', 'date' ), array( 'eventCount' ), $G90, 500, 'eventCount', null ),
			'lead_events_l28'  => array( array( 'eventName', 'pagePath', 'date' ), array( 'eventCount' ), $L28, 500, 'eventCount', null ),
			'lead_events_p28'  => array( array( 'eventName', 'pagePath', 'date' ), array( 'eventCount' ), $P28, 500, 'eventCount', null ),
			'organic_channel_l28' => array( array( 'sessionDefaultChannelGroup' ), array( 'sessions', 'engagedSessions' ), $L28, 5, 'sessions', $org_filter ),
			'organic_channel_p28' => array( array( 'sessionDefaultChannelGroup' ), array( 'sessions', 'engagedSessions' ), $P28, 5, 'sessions', $org_filter ),
			'organic_events_l28'  => array( array( 'eventName' ), array( 'eventCount' ), $L28, 100, 'eventCount', $org_filter ),
			'organic_events_p28'  => array( array( 'eventName' ), array( 'eventCount' ), $P28, 100, 'eventCount', $org_filter ),
			'organic_landing_l28' => array( array( 'landingPagePlusQueryString' ), array( 'sessions', 'engagedSessions' ), $L28, 500, 'sessions', $org_filter ),
			'organic_landing_p28' => array( array( 'landingPagePlusQueryString' ), array( 'sessions', 'engagedSessions' ), $P28, 500, 'sessions', $org_filter ),
			// Append-only (integer cursor). Sitewide pageReferrer→pagePath for Funnels tab.
			'path_edges_l28'      => array( array( 'pageReferrer', 'pagePath' ), array( 'sessions', 'engagedSessions', 'keyEvents' ), $L28, 500, 'sessions', null ),
			// Always append (stable cursor). Fetch skipped when not a purchase site.
			'revenue_l28'         => array( array(), array( 'purchaseRevenue' ), $L28, 1, null, null ),
			'revenue_p28'         => array( array(), array( 'purchaseRevenue' ), $P28, 1, null, null ),
		);
		$keys = array_keys( $jobs );
		$cur  = isset( $job['cursor'] ) ? (int) $job['cursor'] : 0;
		if ( 0 === $cur ) {
			$w['ga4'] = array();
		}
		$fetch_revenue = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_purchase_site();
		$outcome_blob  = SHAMGRCO_Settings::normalize_ga4_outcome_events( SHAMGRCO_Settings::get( 'ga4_outcome_events' ) );
		$outcome_leads = $outcome_blob['leads'];
		$outcome_purch = $outcome_blob['purchases'];
		$outcome_supp  = $outcome_blob['suppressed'];
		$g             = new SHAMGRCO_Google();
		while ( $cur < count( $keys ) ) {
			$k = $keys[ $cur ];
			$a = $jobs[ $k ];
			if ( ( 'revenue_l28' === $k || 'revenue_p28' === $k ) && ! $fetch_revenue ) {
				$w['ga4'][ $k ] = array();
				$cur++;
				if ( time() >= $deadline ) {
					break;
				}
				continue;
			}
			$r = $g->ga4_report( $a[0], $a[1], $a[2], $a[3], $a[4], isset( $a[5] ) ? $a[5] : null );
			if ( is_wp_error( $r ) ) {
				$w['ga4'][ $k . '_error' ] = substr( $r->get_error_message(), 0, 200 );
			} else {
				if ( ( 0 === strpos( $k, 'lead_events' ) || 0 === strpos( $k, 'organic_events' ) ) && class_exists( 'SHAMGRCO_Plan_Util' ) ) {
					// Seeds ∪ Settings lists ∪ non-platform customs; skip suppressed (Builder filters by site kind).
					$r = array_values(
						array_filter(
							$r,
							function ( $x ) use ( $outcome_leads, $outcome_purch, $outcome_supp ) {
								return SHAMGRCO_Plan_Util::ga4_outcome_keep_event(
									isset( $x[0] ) ? $x[0] : '',
									$outcome_leads,
									$outcome_purch,
									$outcome_supp
								);
							}
						)
					);
				}
				$w['ga4'][ $k ] = $r;
				if ( ( 'organic_landing_l28' === $k || 'organic_landing_p28' === $k ) && is_array( $r ) && 500 === count( $r ) ) {
					$w['ga4'][ $k . '_truncated' ] = true;
				}
			}
			$cur++;
			if ( time() >= $deadline ) {
				break;
			}
		}
		$job['cursor'] = $cur;
		self::save_work( $w );
		if ( $cur >= count( $keys ) ) {
			unset( $job['cursor'] );
			// Discover outcome names from unfiltered events* (zero extra Data API calls).
			$seen = array();
			foreach ( array( 'events', 'events_l28', 'events_p28' ) as $ek ) {
				if ( empty( $w['ga4'][ $ek ] ) || ! is_array( $w['ga4'][ $ek ] ) ) {
					continue;
				}
				foreach ( $w['ga4'][ $ek ] as $row ) {
					if ( ! empty( $row[0] ) ) {
						$seen[ (string) $row[0] ] = true;
					}
				}
			}
			if ( $seen ) {
				SHAMGRCO_Settings::merge_ga4_outcome_events( array_keys( $seen ), (string) SHAMGRCO_Settings::get( 'ga4_property' ) );
			}
			return true;
		}
		return false;
	}

	/**
	 * Purchase-site Woo sales series into kpi_work['woo']. Soft-skip (return true) when not purchase / Woo off.
	 *
	 * @param array $job
	 * @param int   $deadline
	 * @return bool
	 */
	public static function step_woo_sales( &$job, $deadline ) {
		$purchase = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_purchase_site();
		if ( ! $purchase || ! class_exists( 'WooCommerce' ) ) {
			return true;
		}
		$w    = self::work();
		$L28  = isset( $w['ranges']['last28'] ) ? $w['ranges']['last28'] : array( self::d( 30 ), self::d( 3 ) );
		$P28  = isset( $w['ranges']['prev28'] ) ? $w['ranges']['prev28'] : array( self::d( 58 ), self::d( 31 ) );
		$L90  = isset( $w['ranges']['last90'] ) ? $w['ranges']['last90'] : array( self::d( 93 ), self::d( 3 ) );
		$subs = array( 'init', 'revenue', 'products', 'categories', 'countries', 'status' );
		$cur  = isset( $job['cursor'] ) ? (int) $job['cursor'] : 0;
		if ( 0 === $cur || empty( $w['woo'] ) || ! is_array( $w['woo'] ) ) {
			$w['woo'] = array(
				'currency'  => function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '',
				'source'    => 'skipped',
				'error'     => null,
				'generated' => self::today()->format( 'Y-m-d' ),
				'daily'     => array(),
				'last28'    => array( 'orders' => 0, 'net' => 0.0, 'gross' => 0.0, 'refunds' => 0.0, 'items' => 0, 'aov' => null ),
				'prev28'    => array( 'orders' => 0, 'net' => 0.0, 'gross' => 0.0, 'refunds' => 0.0, 'items' => 0, 'aov' => null ),
				'top_products_l28'  => array(),
				'low_products_l28'  => array(),
				'top_categories_l28'=> array(),
				'countries_l28'     => array(),
				'by_status_l28'     => array(),
			);
		}
		$analytics = self::woo_analytics_available();
		while ( $cur < count( $subs ) ) {
			$phase = $subs[ $cur ];
			if ( 'init' === $phase ) {
				// Tentative until revenue phase sets the real source (analytics | orders_fallback | empty_import).
				$w['woo']['source'] = $analytics ? 'analytics' : 'orders_fallback';
				$cur++;
			} elseif ( 'revenue' === $phase ) {
				$rev = self::woo_collect_revenue( $L28, $P28, $L90, $analytics );
				if ( is_wp_error( $rev ) ) {
					// Should be rare after fallthrough; keep empty_import signal for the UI.
					$w['woo']['error']  = substr( $rev->get_error_message(), 0, 200 );
					$w['woo']['source'] = 'empty_import';
				} else {
					foreach ( array( 'daily', 'last28', 'prev28', 'source' ) as $rk ) {
						if ( isset( $rev[ $rk ] ) ) {
							$w['woo'][ $rk ] = $rev[ $rk ];
						}
					}
				}
				$cur++;
			} elseif ( 'products' === $phase ) {
				$prods = self::woo_collect_products( $L28, $analytics );
				if ( ! is_wp_error( $prods ) ) {
					$w['woo']['top_products_l28'] = isset( $prods['top'] ) ? $prods['top'] : array();
					$w['woo']['low_products_l28'] = isset( $prods['low'] ) ? $prods['low'] : array();
				}
				$cur++;
			} elseif ( 'categories' === $phase ) {
				$cats = self::woo_collect_categories( $L28, $analytics );
				if ( ! is_wp_error( $cats ) ) {
					$w['woo']['top_categories_l28'] = $cats;
				}
				$cur++;
			} elseif ( 'countries' === $phase ) {
				$w['woo']['countries_l28'] = self::woo_collect_countries( $L28 );
				$cur++;
			} elseif ( 'status' === $phase ) {
				$w['woo']['by_status_l28'] = self::woo_collect_status( $L28 );
				$cur++;
			} else {
				$cur++;
			}
			self::save_work( $w );
			if ( time() >= $deadline ) {
				break;
			}
		}
		$job['cursor'] = $cur;
		self::save_work( $w );
		if ( $cur >= count( $subs ) ) {
			unset( $job['cursor'] );
			return true;
		}
		return false;
	}

	/**
	 * @return bool
	 */
	private static function woo_analytics_available() {
		return class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Revenue\Query' )
			&& class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Products\Query' );
	}

	/**
	 * @param array $range [start, end] Y-m-d
	 * @return array{after:string,before:string}
	 */
	private static function woo_analytics_bounds( $range ) {
		$start = isset( $range[0] ) ? (string) $range[0] : self::d( 30 );
		$end   = isset( $range[1] ) ? (string) $range[1] : self::d( 3 );
		return array(
			'after'  => $start . 'T00:00:00',
			'before' => $end . 'T23:59:59',
		);
	}

	/**
	 * @param array $L28
	 * @param array $P28
	 * @param array $L90
	 * @param bool  $analytics
	 * @return array|WP_Error
	 */
	private static function woo_collect_revenue( $L28, $P28, $L90, $analytics ) {
		if ( $analytics ) {
			$daily = self::woo_analytics_daily( $L90 );
			// Empty or Analytics error → orders fallback (do not hard-fail the Sales step).
			if ( ! is_wp_error( $daily ) && $daily ) {
				$last = class_exists( 'SHAMGRCO_Insights' )
					? SHAMGRCO_Insights::woo_window_totals( $daily, $L28[0], $L28[1] )
					: array( 'orders' => 0, 'net' => 0.0, 'gross' => 0.0, 'refunds' => 0.0, 'items' => 0, 'aov' => null );
				$prev = class_exists( 'SHAMGRCO_Insights' )
					? SHAMGRCO_Insights::woo_window_totals( $daily, $P28[0], $P28[1] )
					: array( 'orders' => 0, 'net' => 0.0, 'gross' => 0.0, 'refunds' => 0.0, 'items' => 0, 'aov' => null );
				return array(
					'source' => 'analytics',
					'daily'  => $daily,
					'last28' => $last,
					'prev28' => $prev,
				);
			}
		}
		$last  = self::woo_orders_window_totals( $L28 );
		$prev  = self::woo_orders_window_totals( $P28 );
		$daily = self::woo_orders_daily( $L90 );
		$empty = ( empty( $last['orders'] ) && empty( $prev['orders'] ) && ! $daily );
		return array(
			'source' => $empty ? 'empty_import' : 'orders_fallback',
			'daily'  => $daily,
			'last28' => $last,
			'prev28' => $prev,
		);
	}

	/**
	 * @param array $range
	 * @return array|WP_Error
	 */
	private static function woo_analytics_daily( $range ) {
		$b = self::woo_analytics_bounds( $range );
		try {
			$q = new \Automattic\WooCommerce\Admin\API\Reports\Revenue\Query(
				array(
					'after'    => $b['after'],
					'before'   => $b['before'],
					'interval' => 'day',
					'fields'   => array( 'orders_count', 'num_items_sold', 'net_revenue', 'gross_sales', 'refunds' ),
				)
			);
			$data = $q->get_data();
		} catch ( Exception $e ) {
			return new WP_Error( 'shamgrco_woo_analytics', $e->getMessage() );
		}
		$intervals = array();
		if ( is_object( $data ) && ! empty( $data->intervals ) && is_array( $data->intervals ) ) {
			$intervals = $data->intervals;
		} elseif ( is_array( $data ) && ! empty( $data['intervals'] ) && is_array( $data['intervals'] ) ) {
			$intervals = $data['intervals'];
		}
		$out = array();
		foreach ( $intervals as $iv ) {
			$iv = (array) $iv;
			$sub = isset( $iv['subtotals'] ) ? (array) $iv['subtotals'] : array();
			$d   = '';
			if ( ! empty( $iv['date_start'] ) ) {
				$d = substr( (string) $iv['date_start'], 0, 10 );
			} elseif ( ! empty( $iv['interval'] ) ) {
				$d = substr( (string) $iv['interval'], 0, 10 );
			}
			if ( ! $d ) {
				continue;
			}
			$out[] = array(
				'd'       => $d,
				'orders'  => isset( $sub['orders_count'] ) ? (int) $sub['orders_count'] : 0,
				'net'     => isset( $sub['net_revenue'] ) ? (float) $sub['net_revenue'] : 0.0,
				'gross'   => isset( $sub['gross_sales'] ) ? (float) $sub['gross_sales'] : 0.0,
				'refunds' => isset( $sub['refunds'] ) ? (float) $sub['refunds'] : 0.0,
				'items'   => isset( $sub['num_items_sold'] ) ? (int) $sub['num_items_sold'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Page wc_get_orders in small batches (never one giant dump). Caps pages per call.
	 *
	 * @param array $range  [start, end] Y-m-d.
	 * @param array $args   Extra wc_get_orders args (status default paid-ish).
	 * @param int   $per_page
	 * @param int   $max_pages
	 * @return array<object>
	 */
	private static function woo_orders_batched( $range, $args = array(), $per_page = 100, $max_pages = 5 ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$start = isset( $range[0] ) ? (string) $range[0] : '';
		$end   = isset( $range[1] ) ? (string) $range[1] : '';
		if ( ! $start || ! $end ) {
			return array();
		}
		$per_page  = max( 1, min( 100, (int) $per_page ) );
		$max_pages = max( 1, min( 10, (int) $max_pages ) );
		$base      = array_merge(
			array(
				'status'       => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
				'date_created' => $start . '...' . $end,
				'return'       => 'objects',
				'orderby'      => 'date',
				'order'        => 'DESC',
			),
			$args
		);
		$out = array();
		for ( $page = 1; $page <= $max_pages; $page++ ) {
			$batch = wc_get_orders(
				array_merge(
					$base,
					array(
						'limit' => $per_page,
						'page'  => $page,
					)
				)
			);
			if ( ! is_array( $batch ) || ! $batch ) {
				break;
			}
			foreach ( $batch as $o ) {
				$out[] = $o;
			}
			if ( count( $batch ) < $per_page ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param array $range
	 * @return array{orders:int,net:float,gross:float,refunds:float,items:int,aov:?float}
	 */
	private static function woo_orders_window_totals( $range ) {
		$empty = array( 'orders' => 0, 'net' => 0.0, 'gross' => 0.0, 'refunds' => 0.0, 'items' => 0, 'aov' => null );
		$orders = self::woo_orders_batched( $range, array(), 100, 5 );
		if ( ! $orders ) {
			return $empty;
		}
		$n = 0;
		$net = 0.0;
		$gross = 0.0;
		$items = 0;
		foreach ( $orders as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_total' ) ) {
				continue;
			}
			$n++;
			$total = (float) $o->get_total();
			$refunded = method_exists( $o, 'get_total_refunded' ) ? (float) $o->get_total_refunded() : 0.0;
			$net   += max( 0.0, $total - $refunded );
			$gross += $total;
			if ( method_exists( $o, 'get_item_count' ) ) {
				$items += (int) $o->get_item_count();
			}
		}
		$blob = array(
			'orders'  => $n,
			'net'     => round( $net, 2 ),
			'gross'   => round( $gross, 2 ),
			'refunds' => round( $gross - $net, 2 ),
			'items'   => $items,
			'aov'     => null,
		);
		if ( class_exists( 'SHAMGRCO_Insights' ) ) {
			$blob['aov'] = SHAMGRCO_Insights::woo_aov( $n, $net );
		}
		return $blob;
	}

	/**
	 * Lightweight daily buckets via orders fallback (capped / batched).
	 *
	 * @param array $range
	 * @return array
	 */
	private static function woo_orders_daily( $range ) {
		$orders = self::woo_orders_batched( $range, array(), 100, 5 );
		if ( ! $orders ) {
			return array();
		}
		$by = array();
		foreach ( $orders as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_date_created' ) ) {
				continue;
			}
			$dt = $o->get_date_created();
			$d  = $dt ? $dt->date( 'Y-m-d' ) : '';
			if ( ! $d ) {
				continue;
			}
			if ( ! isset( $by[ $d ] ) ) {
				$by[ $d ] = array( 'd' => $d, 'orders' => 0, 'net' => 0.0, 'gross' => 0.0, 'refunds' => 0.0, 'items' => 0 );
			}
			$total = method_exists( $o, 'get_total' ) ? (float) $o->get_total() : 0.0;
			$refunded = method_exists( $o, 'get_total_refunded' ) ? (float) $o->get_total_refunded() : 0.0;
			$by[ $d ]['orders']++;
			$by[ $d ]['gross'] += $total;
			$by[ $d ]['net']   += max( 0.0, $total - $refunded );
			$by[ $d ]['items'] += method_exists( $o, 'get_item_count' ) ? (int) $o->get_item_count() : 0;
		}
		ksort( $by );
		$out = array();
		foreach ( $by as $row ) {
			$row['net']     = round( $row['net'], 2 );
			$row['gross']   = round( $row['gross'], 2 );
			$row['refunds'] = round( $row['gross'] - $row['net'], 2 );
			$out[]          = $row;
		}
		return $out;
	}

	/**
	 * @param array $L28
	 * @param bool  $analytics
	 * @return array{top:array,low:array}|WP_Error
	 */
	private static function woo_collect_products( $L28, $analytics ) {
		$rows = array();
		if ( $analytics && class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Products\Query' ) ) {
			$b = self::woo_analytics_bounds( $L28 );
			try {
				$q = new \Automattic\WooCommerce\Admin\API\Reports\Products\Query(
					array(
						'after'         => $b['after'],
						'before'        => $b['before'],
						'orderby'       => 'items_sold',
						'order'         => 'desc',
						'per_page'      => 25,
						'extended_info' => true,
					)
				);
				$data = $q->get_data();
			} catch ( Exception $e ) {
				$data = null;
			}
			$list = array();
			if ( is_object( $data ) && ! empty( $data->data ) && is_array( $data->data ) ) {
				$list = $data->data;
			} elseif ( is_array( $data ) && ! empty( $data['data'] ) ) {
				$list = $data['data'];
			}
			foreach ( $list as $row ) {
				$row = (array) $row;
				$ext = isset( $row['extended_info'] ) ? (array) $row['extended_info'] : array();
				$pid = isset( $row['product_id'] ) ? (int) $row['product_id'] : 0;
				$path = '';
				if ( $pid && function_exists( 'get_permalink' ) ) {
					$permalink = get_permalink( $pid );
					$path      = $permalink ? self::path( $permalink ) : '';
				}
				$rows[] = array(
					'id'   => $pid,
					'name' => isset( $ext['name'] ) ? (string) $ext['name'] : ( isset( $row['name'] ) ? (string) $row['name'] : '' ),
					'path' => $path,
					'qty'  => isset( $row['items_sold'] ) ? (int) $row['items_sold'] : 0,
					'net'  => isset( $row['net_revenue'] ) ? (float) $row['net_revenue'] : 0.0,
				);
			}
		}
		if ( ! $rows ) {
			$rows = self::woo_orders_product_rows( $L28 );
		}
		if ( ! class_exists( 'SHAMGRCO_Insights' ) ) {
			return array( 'top' => array_slice( $rows, 0, 10 ), 'low' => array() );
		}
		return array(
			'top' => SHAMGRCO_Insights::woo_rank_list( $rows, 'qty', true, 10 ),
			'low' => SHAMGRCO_Insights::woo_rank_list( $rows, 'qty', false, 10 ),
		);
	}

	/**
	 * Aggregate line items from batched orders (no PII).
	 *
	 * @param array $L28
	 * @return array
	 */
	private static function woo_orders_product_rows( $L28 ) {
		$orders = self::woo_orders_batched( $L28, array(), 100, 3 );
		$agg    = array();
		foreach ( $orders as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_items' ) ) {
				continue;
			}
			foreach ( $o->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
					continue;
				}
				$pid = (int) $item->get_product_id();
				if ( $pid < 1 ) {
					continue;
				}
				if ( ! isset( $agg[ $pid ] ) ) {
					$agg[ $pid ] = array(
						'id'   => $pid,
						'name' => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
						'path' => '',
						'qty'  => 0,
						'net'  => 0.0,
					);
					if ( function_exists( 'get_permalink' ) ) {
						$permalink = get_permalink( $pid );
						$agg[ $pid ]['path'] = $permalink ? self::path( $permalink ) : '';
					}
				}
				$agg[ $pid ]['qty'] += method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
				$agg[ $pid ]['net'] += method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
			}
		}
		return array_values( $agg );
	}

	/**
	 * @param array $L28
	 * @param bool  $analytics
	 * @return array
	 */
	private static function woo_collect_categories( $L28, $analytics ) {
		$rows = array();
		if ( $analytics && class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Categories\Query' ) ) {
			$b = self::woo_analytics_bounds( $L28 );
			try {
				$q = new \Automattic\WooCommerce\Admin\API\Reports\Categories\Query(
					array(
						'after'         => $b['after'],
						'before'        => $b['before'],
						'orderby'       => 'items_sold',
						'order'         => 'desc',
						'per_page'      => 15,
						'extended_info' => true,
					)
				);
				$data = $q->get_data();
			} catch ( Exception $e ) {
				$data = null;
			}
			$list = array();
			if ( is_object( $data ) && ! empty( $data->data ) && is_array( $data->data ) ) {
				$list = $data->data;
			} elseif ( is_array( $data ) && ! empty( $data['data'] ) ) {
				$list = $data['data'];
			}
			foreach ( $list as $row ) {
				$row = (array) $row;
				$ext = isset( $row['extended_info'] ) ? (array) $row['extended_info'] : array();
				$cid = isset( $row['category_id'] ) ? (int) $row['category_id'] : 0;
				$path = '';
				if ( $cid && function_exists( 'get_term_link' ) ) {
					$link = get_term_link( $cid, 'product_cat' );
					if ( ! is_wp_error( $link ) ) {
						$path = self::path( $link );
					}
				}
				$rows[] = array(
					'id'   => $cid,
					'name' => isset( $ext['name'] ) ? (string) $ext['name'] : '',
					'path' => $path,
					'qty'  => isset( $row['items_sold'] ) ? (int) $row['items_sold'] : 0,
					'net'  => isset( $row['net_revenue'] ) ? (float) $row['net_revenue'] : 0.0,
				);
			}
		}
		if ( ! $rows ) {
			$rows = self::woo_orders_category_rows( $L28 );
		}
		if ( class_exists( 'SHAMGRCO_Insights' ) ) {
			return SHAMGRCO_Insights::woo_rank_list( $rows, 'qty', true, 10 );
		}
		return array_slice( $rows, 0, 10 );
	}

	/**
	 * Category rollup from order line items (product_cat terms). No PII.
	 *
	 * @param array $L28
	 * @return array
	 */
	private static function woo_orders_category_rows( $L28 ) {
		$orders = self::woo_orders_batched( $L28, array(), 100, 3 );
		$agg    = array();
		foreach ( $orders as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_items' ) ) {
				continue;
			}
			foreach ( $o->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
					continue;
				}
				$pid = (int) $item->get_product_id();
				if ( $pid < 1 ) {
					continue;
				}
				$qty = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
				$net = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
				$terms = function_exists( 'wp_get_post_terms' )
					? wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'all' ) )
					: array();
				if ( is_wp_error( $terms ) || ! is_array( $terms ) || ! $terms ) {
					continue;
				}
				foreach ( $terms as $term ) {
					if ( ! is_object( $term ) || empty( $term->term_id ) ) {
						continue;
					}
					$cid = (int) $term->term_id;
					if ( ! isset( $agg[ $cid ] ) ) {
						$path = '';
						if ( function_exists( 'get_term_link' ) ) {
							$link = get_term_link( $cid, 'product_cat' );
							if ( ! is_wp_error( $link ) ) {
								$path = self::path( $link );
							}
						}
						$agg[ $cid ] = array(
							'id'   => $cid,
							'name' => isset( $term->name ) ? (string) $term->name : '',
							'path' => $path,
							'qty'  => 0,
							'net'  => 0.0,
						);
					}
					$agg[ $cid ]['qty'] += $qty;
					$agg[ $cid ]['net'] += $net;
				}
			}
		}
		return array_values( $agg );
	}

	/**
	 * Shipping-country rollup from recent paid orders (no PII stored).
	 *
	 * @param array $L28
	 * @return array
	 */
	private static function woo_collect_countries( $L28 ) {
		$orders = self::woo_orders_batched( $L28, array(), 100, 4 );
		$by     = array();
		foreach ( $orders as $o ) {
			if ( ! is_object( $o ) ) {
				continue;
			}
			$code = '';
			if ( method_exists( $o, 'get_shipping_country' ) ) {
				$code = (string) $o->get_shipping_country();
			}
			if ( '' === $code && method_exists( $o, 'get_billing_country' ) ) {
				$code = (string) $o->get_billing_country();
			}
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', $code ) );
			if ( strlen( $code ) < 2 ) {
				continue;
			}
			$code = substr( $code, 0, 2 );
			if ( ! isset( $by[ $code ] ) ) {
				$by[ $code ] = array( 'country' => $code, 'orders' => 0, 'net' => 0.0 );
			}
			$by[ $code ]['orders']++;
			$total = method_exists( $o, 'get_total' ) ? (float) $o->get_total() : 0.0;
			$refunded = method_exists( $o, 'get_total_refunded' ) ? (float) $o->get_total_refunded() : 0.0;
			$by[ $code ]['net'] += max( 0.0, $total - $refunded );
		}
		$rows = array_values( $by );
		if ( class_exists( 'SHAMGRCO_Insights' ) ) {
			return SHAMGRCO_Insights::woo_countries_cap( $rows, 10 );
		}
		return array_slice( $rows, 0, 10 );
	}

	/**
	 * Coarse order-status counts for tracking_checks (not shown on Sales UI).
	 *
	 * @param array $L28
	 * @return array<string,int>
	 */
	private static function woo_collect_status( $L28 ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$start = isset( $L28[0] ) ? (string) $L28[0] : '';
		$end   = isset( $L28[1] ) ? (string) $L28[1] : '';
		$statuses = array( 'completed', 'processing', 'on-hold', 'refunded', 'cancelled', 'failed' );
		$out = array();
		foreach ( $statuses as $st ) {
			$found = wc_get_orders(
				array(
					'status'       => array( 'wc-' . $st ),
					'date_created' => $start . '...' . $end,
					'limit'        => 1,
					'paginate'     => true,
					'return'       => 'ids',
				)
			);
			$total = 0;
			if ( is_object( $found ) && isset( $found->total ) ) {
				$total = (int) $found->total;
			} elseif ( is_array( $found ) && isset( $found['total'] ) ) {
				$total = (int) $found['total'];
			}
			$out[ $st ] = $total;
		}
		return $out;
	}

	public static function step_kpi_commit( &$job ) {
		SHAMGRCO_Store::put( 'kpi_data', self::work() );
		SHAMGRCO_Store::delete( 'kpi_work' );
		return true;
	}

	/* ================================================================ on-page audit */
	public static function audit_page( $p ) {
		$base = SHAMGRCO_Settings::get( 'site_base' );
		$r    = wp_remote_get( $base . $p, array(
			'timeout'     => 40,
			'redirection' => 3,
			'headers'     => array( 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/128 Safari/537.36 SGC-Audit' ),
		) );
		if ( is_wp_error( $r ) ) {
			return array( 'page' => $p, 'error' => substr( $r->get_error_message(), 0, 150 ), 'issues' => array() );
		}
		$html = wp_remote_retrieve_body( $r );
		$x    = self::parse_html( $html );
		$issues = array();
		$desc   = $x['desc'];
		$title  = $x['title'];
		$noncontact = ! preg_match( '~/(contact|contatti|contacto|kontakt|contact-us)/?$~iu', $p );
		if ( ! $desc ) {
			$issues[] = array( 'high', 'Missing meta description' );
		} elseif ( mb_strlen( $desc ) > 165 ) {
			$issues[] = array( 'low', 'Meta description long (' . mb_strlen( $desc ) . ' chars)' );
		}
		if ( mb_strlen( $title ) > 62 ) {
			$issues[] = array( 'low', 'Title long (' . mb_strlen( $title ) . ' chars)' );
		}
		if ( 1 !== count( $x['h1'] ) ) {
			$issues[] = array( 'medium', count( $x['h1'] ) . ' H1 tags' );
		}
		if ( ! in_array( 'FAQPage', $x['schema'], true ) && $noncontact ) {
			// Low: Google no longer shows FAQ rich results (May 2026); markup remains optional for page understanding.
			$issues[] = array( 'low', 'No FAQPage schema (optional; Google no longer shows FAQ rich results)' );
		}
		if ( $x['words'] < 600 && $noncontact ) {
			$issues[] = array( 'medium', 'Thin copy (' . $x['words'] . ' words)' );
		}
		// Only when the profile has a geo regex (empty = global / non-local: do not nag every page).
		$geo_pat = trim( (string) SHAMGRCO_Settings::get( 'regex_geo' ) );
		if ( '' !== $geo_pat && ! preg_match( SHAMGRCO_Settings::rx( 'geo' ), $title . ' ' . $desc ) ) {
			$issues[] = array( 'low', 'No location signal in title/meta' );
		}
		return array(
			'page'    => $p,
			'status'  => wp_remote_retrieve_response_code( $r ),
			'title'   => $title,
			'desc'    => $desc,
			'h1'      => $x['h1'],
			'words'   => $x['words'],
			'schema'  => $x['schema'],
			'hreflang' => $x['hreflang'],
			'issues'  => array_map( function ( $i ) { return array( 'sev' => $i[0], 'msg' => $i[1] ); }, $issues ),
		);
	}

	/**
	 * Whether $node is $root or a descendant of it.
	 *
	 * @param DOMNode      $node
	 * @param DOMNode|null $root
	 * @return bool
	 */
	private static function node_under( $node, $root ) {
		if ( ! $root ) {
			return false;
		}
		for ( $n = $node; $n; $n = $n->parentNode ) {
			if ( $n === $root ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Same-site anchors as { path, text }, bucketed into content / header / footer chrome.
	 * Semantic chrome only: header/footer + banner/contentinfo roles.
	 *
	 * @param DOMDocument $doc
	 * @param DOMXPath    $xp
	 * @return array{links:array,links_header:array,links_footer:array}
	 */
	private static function extract_same_site_links( $doc, $xp ) {
		$empty = array( 'links' => array(), 'links_header' => array(), 'links_footer' => array() );
		$body  = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return $empty;
		}
		$host = (string) wp_parse_url( SHAMGRCO_Settings::get( 'site_base' ), PHP_URL_HOST );
		$bare = preg_replace( '/^www\./', '', strtolower( $host ) );

		$header_roots = array();
		foreach ( $xp->query( '//header|//*[@role="banner"]' ) as $n ) {
			$header_roots[] = $n;
		}
		$footer_roots = array();
		foreach ( $xp->query( '//footer|//*[@role="contentinfo"]' ) as $n ) {
			$footer_roots[] = $n;
		}

		$out  = $empty;
		$seen = array( 'links' => array(), 'links_header' => array(), 'links_footer' => array() );
		$caps = array( 'links' => 40, 'links_header' => 30, 'links_footer' => 30 );

		foreach ( $xp->query( './/a[@href]', $body ) as $a ) {
			$href = trim( $a->getAttribute( 'href' ) );
			if ( '' === $href || '#' === $href[0] ) {
				continue;
			}
			$lower = strtolower( $href );
			if ( 0 === strpos( $lower, 'mailto:' ) || 0 === strpos( $lower, 'tel:' ) || 0 === strpos( $lower, 'javascript:' ) ) {
				continue;
			}
			// Same-site gate (path() strips https?://host only — not //host — and does not verify).
			if ( 0 === strpos( $href, '//' ) ) {
				$parsed = wp_parse_url( 'https:' . $href );
				$h      = isset( $parsed['host'] ) ? preg_replace( '/^www\./', '', strtolower( (string) $parsed['host'] ) ) : '';
				// Require a known site host for protocol-relative / absolute URLs (skip if site_base empty).
				if ( ! $bare || ! $h || $h !== $bare ) {
					continue;
				}
				$href = isset( $parsed['path'] ) && '' !== $parsed['path'] ? (string) $parsed['path'] : '/';
			} elseif ( preg_match( '~^https?://~i', $href ) ) {
				$parsed = wp_parse_url( $href );
				$h      = isset( $parsed['host'] ) ? preg_replace( '/^www\./', '', strtolower( (string) $parsed['host'] ) ) : '';
				if ( ! $bare || ! $h || $h !== $bare ) {
					continue;
				}
				$href = isset( $parsed['path'] ) && '' !== $parsed['path'] ? (string) $parsed['path'] : '/';
			} elseif ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $href ) ) {
				continue; // data:, ftp:, etc.
			}

			$path = self::path_key( self::path( $href ) );
			$text = trim( preg_replace( '/\s+/u', ' ', $a->textContent ) );
			if ( function_exists( 'mb_substr' ) && mb_strlen( $text ) > 80 ) {
				$text = mb_substr( $text, 0, 80 );
			} elseif ( strlen( $text ) > 80 ) {
				$text = substr( $text, 0, 80 );
			}

			$bucket = 'links';
			foreach ( $header_roots as $root ) {
				if ( self::node_under( $a, $root ) ) {
					$bucket = 'links_header';
					break;
				}
			}
			if ( 'links' === $bucket ) {
				foreach ( $footer_roots as $root ) {
					if ( self::node_under( $a, $root ) ) {
						$bucket = 'links_footer';
						break;
					}
				}
			}

			if ( count( $out[ $bucket ] ) >= $caps[ $bucket ] || isset( $seen[ $bucket ][ $path ] ) ) {
				continue;
			}
			$seen[ $bucket ][ $path ] = 1;
			$out[ $bucket ][]         = array( 'path' => $path, 'text' => $text );
		}
		return $out;
	}

	/** Extracts SEO-relevant bits from a page (also used by Claude's fetch_site_page tool). */
	public static function parse_html( $html ) {
		$out = array(
			'title'        => '',
			'desc'         => '',
			'h1'           => array(),
			'h2'           => array(),
			'schema'       => array(),
			'addresses'    => array(),
			'hreflang'     => array(),
			'words'        => 0,
			'text'         => '',
			'footer_text'  => '',
			'canonical'    => '',
			'robots'       => '',
			'links'        => array(),
			'links_header' => array(),
			'links_footer' => array(),
		);
		if ( ! $html ) {
			return $out;
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp = new DOMXPath( $doc );
		$t  = $xp->query( '//title' );
		if ( $t->length ) {
			$out['title'] = trim( $t->item( 0 )->textContent );
		}
		foreach ( $xp->query( '//meta[@name]' ) as $m ) {
			$n = strtolower( $m->getAttribute( 'name' ) );
			if ( 'description' === $n && ! $out['desc'] ) {
				$out['desc'] = trim( $m->getAttribute( 'content' ) );
			} elseif ( 'robots' === $n ) {
				$out['robots'] = $m->getAttribute( 'content' );
			}
		}
		foreach ( $xp->query( '//link[@rel="canonical"]' ) as $l ) {
			$out['canonical'] = $l->getAttribute( 'href' );
		}
		foreach ( $xp->query( '//link[@rel="alternate"][@hreflang]' ) as $l ) {
			$out['hreflang'][] = $l->getAttribute( 'hreflang' );
		}
		foreach ( $xp->query( '//script[@type="application/ld+json"]' ) as $s ) {
			$j = json_decode( $s->textContent, true );
			if ( ! is_array( $j ) ) {
				continue;
			}
			$items = isset( $j['@graph'] ) ? $j['@graph'] : ( isset( $j['@type'] ) ? array( $j ) : $j );
			foreach ( (array) $items as $it ) {
				if ( ! is_array( $it ) ) {
					continue;
				}
				if ( ! empty( $it['@type'] ) ) {
					foreach ( (array) $it['@type'] as $ty ) {
						$out['schema'][] = (string) $ty;
					}
				}
				$addr = self::jsonld_address_bits( $it );
				if ( $addr ) {
					$out['addresses'][] = $addr;
				}
			}
		}
		if ( count( $out['addresses'] ) > 8 ) {
			$out['addresses'] = array_slice( $out['addresses'], 0, 8 );
		}
		foreach ( array( 'script', 'style', 'noscript', 'svg' ) as $tag ) {
			$nodes = array();
			foreach ( $doc->getElementsByTagName( $tag ) as $n ) {
				$nodes[] = $n;
			}
			foreach ( $nodes as $n ) {
				$n->parentNode->removeChild( $n );
			}
		}
		$main = $doc->getElementsByTagName( 'main' )->item( 0 );
		if ( ! $main ) {
			$main = $doc->getElementsByTagName( 'body' )->item( 0 );
		}
		if ( $main ) {
			$out['text']  = trim( preg_replace( '/\s+/u', ' ', $main->textContent ) );
			$out['words'] = count( preg_split( '/\s+/u', $out['text'], -1, PREG_SPLIT_NO_EMPTY ) );
			foreach ( $xp->query( './/h1', $main ) as $h ) {
				$out['h1'][] = trim( preg_replace( '/\s+/u', ' ', $h->textContent ) );
			}
			foreach ( $xp->query( './/h2', $main ) as $h ) {
				$out['h2'][] = trim( preg_replace( '/\s+/u', ' ', $h->textContent ) );
			}
		}
		$link_bags           = self::extract_same_site_links( $doc, $xp );
		$out['links']        = $link_bags['links'];
		$out['links_header'] = $link_bags['links_header'];
		$out['links_footer'] = $link_bags['links_footer'];
		$footer_bits         = array();
		foreach ( $xp->query( '//footer|//*[@role="contentinfo"]' ) as $fn ) {
			$ft = trim( preg_replace( '/\s+/u', ' ', $fn->textContent ) );
			if ( $ft ) {
				$footer_bits[] = $ft;
			}
			if ( count( $footer_bits ) >= 3 ) {
				break;
			}
		}
		if ( $footer_bits ) {
			$out['footer_text'] = mb_substr( implode( ' | ', $footer_bits ), 0, 800 );
		}
		return $out;
	}

	/**
	 * Pull locality / region / country strings from a JSON-LD node (address or nested).
	 *
	 * @param array $it JSON-LD object.
	 * @return array<string,string>|null
	 */
	private static function jsonld_address_bits( $it ) {
		$candidates = array();
		if ( ! empty( $it['address'] ) ) {
			$candidates[] = $it['address'];
		}
		if ( ! empty( $it['location'] ) && is_array( $it['location'] ) ) {
			if ( ! empty( $it['location']['address'] ) ) {
				$candidates[] = $it['location']['address'];
			} else {
				$candidates[] = $it['location'];
			}
		}
		foreach ( $candidates as $addr ) {
			if ( is_string( $addr ) ) {
				$t = trim( $addr );
				return $t ? array( 'raw' => mb_substr( $t, 0, 200 ) ) : null;
			}
			if ( ! is_array( $addr ) ) {
				continue;
			}
			// address can be a list
			if ( isset( $addr[0] ) && is_array( $addr[0] ) ) {
				$addr = $addr[0];
			}
			$row = array();
			foreach ( array( 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry' ) as $k ) {
				if ( empty( $addr[ $k ] ) ) {
					continue;
				}
				$v = $addr[ $k ];
				if ( is_array( $v ) && isset( $v['name'] ) ) {
					$v = $v['name'];
				}
				$v = trim( (string) $v );
				if ( $v ) {
					$row[ $k ] = mb_substr( $v, 0, 80 );
				}
			}
			if ( $row ) {
				return $row;
			}
		}
		return null;
	}

	public static function step_audit( &$job, $deadline ) {
		$pages = SHAMGRCO_Settings::lines( 'audit_pages' );
		$cur   = isset( $job['cursor'] ) ? (int) $job['cursor'] : 0;
		$w     = 0 === $cur ? array( 'generated' => self::today()->format( 'Y-m-d' ), 'pages' => array() ) : SHAMGRCO_Store::get( 'audit_work', array( 'pages' => array() ) );
		while ( $cur < count( $pages ) ) {
			$w['pages'][] = self::audit_page( $pages[ $cur ] );
			$cur++;
			if ( time() >= $deadline ) {
				break;
			}
		}
		$job['cursor'] = $cur;
		if ( $cur >= count( $pages ) ) {
			SHAMGRCO_Store::put( 'site_audit', $w );
			SHAMGRCO_Store::delete( 'audit_work' );
			unset( $job['cursor'] );
			return true;
		}
		SHAMGRCO_Store::put( 'audit_work', $w );
		return false;
	}

	/* ================================================================ keyword research */
	const NOISE = '/\b(job|jobs|lavoro|lavora|offerte di lavoro|salary|stipendio|corso|course|courses|tutorial|udemy|reddit|free download|gratis download|pdf|github|wikipedia|login|youtube|linkedin|certificat|university|università|tesi|intern|stage|remote jobs|upwork|fiverr|freelancer\.com|meaning|significato|definizione)\b/iu';
	/**
	 * Transactional / hire-or-buy stems. No hard-coded cities/countries (regex_geo owns geo boosts).
	 * Bare company|companies|aziende di is not enough — see intent().
	 */
	const TRANS = '/\b(agency|agenzia|services?|servizi|hire|developer|developers|sviluppatore|sviluppatori|consulen|consultant|consulting|preventivo|quote|near me|outsourc|freelance|partner|expert|esperto|web agency|software house|buy|purchase|acquist\w*|cart|checkout|shipping|spedizion\w*|disponibil\w*|in stock)\b/iu';
	/** Company-shaped tokens: only transactional when paired with a service/product stem. */
	const TRANS_COMPANY = '/\b(company|companies|aziende? di)\b/iu';
	const TRANS_COMPANY_STEM = '/\b(agency|agenzia|services?|servizi|hire|developer|developers|sviluppatore|sviluppatori|consultant|consulting|consulen|wordpress|woocommerce|\bwoo\b|software|plugin|web ?app|freelance|outsourc|preventivo|quote)\b/iu';
	const COMM  = '/\b(cost|costs|costo|costi|price|pricing|prezz|quanto costa|best|migliori|top|vs|alternative|review|compare|confronto|per aziende|for business|enterprise|b2b|pmi|small business|su misura|custom)\b/iu';
	const PROB  = '/\b(non funziona|lento|slow|hackerato|hacked|errore|error|problema|problemi|broken|down|fix|risolvere|migrare|migrazione|migration)\b/iu';
	const INFO  = "/\\b(what is|cos'?è|come|how|why|perché|guide|guida|example|esempi|tutorial)\\b/iu";
	// Soft multilingual noise stems only. Geo stays in regex_geo / site market (never bake cities here).
	const BAD   = '/\b(corsi|corso|courses?|certificazion\w*|certification|elenco|quante|cosa si intende|telefono|facebook|instagram|whatsapp|tiktok|industriale|industrial|jobs?|remote|salary|stipendi|template|theme free|temi gratis|gratis|free|for developers|github|download|login|wiki|annunci|bandi?|stage|tirocinio|laurea|esame|exam|students?|studenti|legal\w*|che cercano|blog|wikipedia|significato|meaning)\b/iu';
	const IW    = array( 'transactional' => 1.0, 'problem' => 0.9, 'commercial' => 0.8, 'generic' => 0.45, 'informational' => 0.3 );
	/** Min sitewide GSC impressions before position 4–30 gets the opportunity rank boost. */
	const OPP_RANK_IMPR_FLOOR = 15;

	public static function intent( $k ) {
		if ( preg_match( self::TRANS, $k ) ) {
			return 'transactional';
		}
		// "AI company for business" / "aziende di automazione" alone are not hire/buy intent.
		if ( preg_match( self::TRANS_COMPANY, $k ) && preg_match( self::TRANS_COMPANY_STEM, $k ) ) {
			return 'transactional';
		}
		if ( preg_match( self::PROB, $k ) ) {
			return 'problem';
		}
		if ( preg_match( self::COMM, $k ) ) {
			return 'commercial';
		}
		if ( preg_match( self::INFO, $k ) ) {
			return 'informational';
		}
		return 'generic';
	}

	private static function suggest( $src, $q, $lang ) {
		$lang = strtolower( substr( preg_replace( '/[^a-z]/i', '', (string) $lang ), 0, 2 ) );
		if ( '' === $lang ) {
			$lang = class_exists( 'SHAMGRCO_Wizard' ) ? SHAMGRCO_Wizard::primary_lang_code() : 'en';
		}
		// Market / gl heuristics for autocomplete (not limited to IT/EN).
		$gl_map = array(
			'en' => 'us', 'it' => 'it', 'de' => 'de', 'fr' => 'fr', 'es' => 'es', 'pt' => 'br',
			'nl' => 'nl', 'pl' => 'pl', 'ru' => 'ru', 'ja' => 'jp', 'ko' => 'kr', 'zh' => 'cn',
			'sv' => 'se', 'da' => 'dk', 'fi' => 'fi', 'no' => 'no', 'tr' => 'tr', 'ar' => 'sa',
			'hi' => 'in', 'cs' => 'cz', 'ro' => 'ro', 'hu' => 'hu', 'el' => 'gr', 'uk' => 'ua',
		);
		$gl     = isset( $gl_map[ $lang ] ) ? $gl_map[ $lang ] : $lang;
		$region = strtoupper( ( 'us' === $gl ) ? 'US' : $gl );
		$market = $lang . '-' . $region;
		if ( 'g' === $src ) {
			$url = add_query_arg( array( 'client' => 'firefox', 'hl' => $lang, 'gl' => $gl, 'q' => rawurlencode( $q ) ), 'https://suggestqueries.google.com/complete/search' );
		} else {
			$url = add_query_arg( array( 'query' => rawurlencode( $q ), 'market' => $market ), 'https://api.bing.com/osjson.aspx' );
		}
		$r    = wp_remote_get( $url, array( 'timeout' => 10, 'headers' => array( 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/128 Safari/537.36' ) ) );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( is_wp_error( $r ) || ( 200 !== $code && 429 !== $code ) ) {
			return array();
		}
		if ( 429 === $code ) {
			usleep( 800000 + wp_rand( 0, 400000 ) );
			return array();
		}
		$body = wp_remote_retrieve_body( $r );
		if ( function_exists( 'wp_is_valid_utf8' ) ) {
			$utf8_ok = wp_is_valid_utf8( $body );
		} else {
			// phpcs:ignore WordPress.WP.DeprecatedFunctions.seems_utf8Found -- WP < 6.9 fallback (Requires at least 6.0)
			$utf8_ok = seems_utf8( $body );
		}
		if ( ! $utf8_ok ) {
			$body = mb_convert_encoding( $body, 'UTF-8', 'ISO-8859-1' );
		}
		$j = json_decode( $body, true );
		return ( is_array( $j ) && isset( $j[1] ) && is_array( $j[1] ) ) ? $j[1] : array();
	}

	/** Clamped keyword cache TTL days (14–90). */
	public static function kw_refresh_days() {
		return max( 14, min( 90, (int) SHAMGRCO_Settings::get( 'kw_refresh_days' ) ) );
	}

	/**
	 * Unix timestamp of last full autocomplete research (not rematch writes).
	 * @param array|null $kw kw_research blob; null = load from store
	 */
	public static function kw_researched_ts( $kw = null ) {
		if ( null === $kw ) {
			$kw = SHAMGRCO_Store::get( 'kw_research', array() );
		}
		if ( ! is_array( $kw ) || ! $kw ) {
			return 0;
		}
		if ( ! empty( $kw['researched_at'] ) ) {
			return (int) $kw['researched_at'];
		}
		if ( ! empty( $kw['generated'] ) ) {
			$t = strtotime( (string) $kw['generated'] );
			if ( $t ) {
				return $t;
			}
		}
		$m = SHAMGRCO_Store::mtime( 'kw_research' );
		return $m ? (int) $m : 0;
	}

	/** Fingerprint of hubs seeds + modifiers (autocomplete query inputs only). */
	public static function kw_source_fp() {
		$hubs = SHAMGRCO_Settings::hubs();
		$mods = SHAMGRCO_Settings::modifiers();
		$pack = array( 'seeds' => array(), 'mods' => array() );
		foreach ( (array) $hubs as $hk => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$row = array();
			foreach ( SHAMGRCO_Profiles::hub_lang_codes( $h ) as $code ) {
				$sk    = 'seeds_' . $code;
				$seeds = isset( $h[ $sk ] ) && is_array( $h[ $sk ] ) ? array_values( $h[ $sk ] ) : array();
				$seeds = array_map(
					static function ( $s ) {
						return mb_strtolower( trim( (string) $s ) );
					},
					$seeds
				);
				sort( $seeds );
				$row[ $sk ] = $seeds;
			}
			$pack['seeds'][ (string) $hk ] = $row;
		}
		ksort( $pack['seeds'] );
		foreach ( (array) $mods as $lang => $list ) {
			$m = is_array( $list ) ? array_values( $list ) : array( '' );
			$m = array_map(
				static function ( $s ) {
					return (string) $s;
				},
				$m
			);
			sort( $m );
			$pack['mods'][ (string) $lang ] = $m;
		}
		ksort( $pack['mods'] );
		return hash( 'sha256', wp_json_encode( $pack ) );
	}

	/** Hub page meta stored on kw_research (Target chips). */
	private static function kw_hubs_meta() {
		$meta = array();
		foreach ( SHAMGRCO_Settings::hubs() as $k => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$row = array( 'label' => isset( $h['label'] ) ? $h['label'] : '' );
			$any = false;
			foreach ( SHAMGRCO_Profiles::hub_lang_codes( $h ) as $code ) {
				$pk = 'page_' . $code;
				if ( ! empty( $h[ $pk ] ) ) {
					$row[ $pk ] = $h[ $pk ];
					$any        = true;
				}
			}
			if ( $any ) {
				$meta[ $k ] = $row;
			}
		}
		return $meta;
	}

	/**
	 * True when cached autocomplete is within Settings TTL.
	 * Seed/modifier changes do not auto-invalidate: tick Dashboard "+ keywords" (force_kw) after hub edits.
	 */
	public static function kw_is_fresh() {
		$kw = SHAMGRCO_Store::get( 'kw_research', array() );
		$t  = self::kw_researched_ts( $kw );
		if ( ! $t ) {
			return false;
		}
		$days = self::kw_refresh_days();
		return ( time() - $t ) < DAY_IN_SECONDS * $days;
	}

	/**
	 * Refresh serp_watch when DataForSEO is configured and cache is older than 7 days.
	 * Runs independent of keyword freshness (otherwise KW early-return would skip SERP).
	 *
	 * @param array $job
	 */
	public static function maybe_refresh_serp( &$job ) {
		if ( ! class_exists( 'SHAMGRCO_Trends' ) || ! SHAMGRCO_Trends::configured() ) {
			return;
		}
		$prev = SHAMGRCO_Store::get( 'serp_watch', array() );
		$age  = 0;
		if ( is_array( $prev ) && ! empty( $prev['fetched_at'] ) ) {
			$ts = strtotime( (string) $prev['fetched_at'] );
			if ( $ts ) {
				$age = time() - $ts;
			}
		}
		if ( $age > 0 && $age < DAY_IN_SECONDS * 7 ) {
			return;
		}
		$own = (string) wp_parse_url( SHAMGRCO_Settings::get( 'site_base' ), PHP_URL_HOST );
		$own = strtolower( preg_replace( '/^www\./', '', $own ) );
		$queries = array();
		// Prefer striking-distance buyer queries from the last built dashboard.
		$dash = SHAMGRCO_Store::get( 'dashboard', array() );
		if ( is_array( $dash ) && ! empty( $dash['striking'] ) && is_array( $dash['striking'] ) ) {
			foreach ( $dash['striking'] as $s ) {
				if ( ! is_array( $s ) || empty( $s['q'] ) ) {
					continue;
				}
				$queries[] = array(
					'q'    => (string) $s['q'],
					'lang' => isset( $s['lang'] ) ? (string) $s['lang'] : '',
				);
				if ( count( $queries ) >= 10 ) {
					break;
				}
			}
		}
		if ( count( $queries ) < 3 ) {
			$primary = '';
			if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
				$m = SHAMGRCO_Profiles::read_model();
				$primary = ( is_array( $m ) && ! empty( $m['primary_lang'] ) ) ? (string) $m['primary_lang'] : '';
			}
			if ( '' === $primary && class_exists( 'SHAMGRCO_Wizard' ) ) {
				$inv = SHAMGRCO_Wizard::languages_inventory();
				$primary = ! empty( $inv['primary'] ) ? (string) $inv['primary'] : 'en';
			}
			if ( '' === $primary ) {
				$primary = 'en';
			}
			foreach ( SHAMGRCO_Settings::hubs() as $h ) {
				if ( ! is_array( $h ) ) {
					continue;
				}
				$side = $primary;
				if ( empty( $h[ 'seeds_' . $side ] ) ) {
					$codes = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::hub_lang_codes( $h ) : array();
					$side  = $codes ? $codes[0] : $side;
				}
				foreach ( isset( $h[ 'seeds_' . $side ] ) ? (array) $h[ 'seeds_' . $side ] : array() as $seed ) {
					$seed = trim( (string) $seed );
					if ( '' === $seed ) {
						continue;
					}
					$queries[] = array( 'q' => $seed, 'lang' => $side );
					if ( count( $queries ) >= 10 ) {
						break 2;
					}
				}
			}
		}
		// Fill missing lang from primary.
		foreach ( $queries as &$qq ) {
			if ( empty( $qq['lang'] ) ) {
				$qq['lang'] = 'en';
			}
		}
		unset( $qq );
		if ( ! $queries ) {
			$job['log'][] = 'SERP watch: no queries yet (Refresh again after dashboard build).';
			return;
		}
		$snap = SHAMGRCO_Trends::serp_snapshot( $queries, $own );
		if ( is_wp_error( $snap ) ) {
			$job['log'][] = 'SERP watch soft-fail: ' . $snap->get_error_message() . ' (kept previous cache).';
			return;
		}
		SHAMGRCO_Store::put( 'serp_watch', $snap );
		$job['log'][] = 'SERP watch updated (' . count( isset( $snap['rows'] ) ? $snap['rows'] : array() ) . ' queries).';
	}

	public static function step_keywords( &$job, $deadline ) {
		// SERP (DFS) before KW early-return so Trends freshness does not skip it.
		if ( empty( $job['cursor'] ) ) {
			self::maybe_refresh_serp( $job );
		}
		$days = self::kw_refresh_days();
		if ( ! SHAMGRCO_Settings::get( 'kw_enabled' ) ) {
			$job['log'][] = 'Keyword research disabled in Settings: kept existing data.';
			self::kw_remerge_gsc();
			return true;
		}
		if ( empty( $job['cursor'] ) && empty( $job['force_kw'] ) && self::kw_is_fresh() ) {
			$job['log'][] = 'Keyword research is recent (< ' . $days . ' days): kept it, refreshed your GSC positions.';
			self::kw_remerge_gsc(); // So "you: pos" stays current.
			return true;
		}
		if ( empty( $job['cursor'] ) ) {
			$job['kw_full'] = true;
			if ( ! empty( $job['force_kw'] ) ) {
				$job['log'][] = 'Keyword research forced (+ keywords).';
			} else {
				$job['log'][] = 'Keyword research due (missing or older than ' . $days . ' days).';
			}
		}
		$hubs = SHAMGRCO_Settings::hubs();
		$mods = SHAMGRCO_Settings::modifiers();
		$qs   = array();
		foreach ( $hubs as $hk => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			foreach ( SHAMGRCO_Profiles::hub_lang_codes( $h ) as $side ) {
				// SCHEMA 3: path side key is the real language code.
				$lang = class_exists( 'SHAMGRCO_Wizard' ) ? SHAMGRCO_Wizard::hub_side_lang_code( $side ) : $side;
				foreach ( isset( $h[ 'seeds_' . $side ] ) ? (array) $h[ 'seeds_' . $side ] : array() as $seed ) {
					$mod_list = isset( $mods[ $side ] ) ? (array) $mods[ $side ] : ( isset( $mods[ $lang ] ) ? (array) $mods[ $lang ] : array( '' ) );
					foreach ( $mod_list as $m ) {
						$qs[] = array( $hk, $lang, $seed, $seed . $m );
					}
				}
			}
		}
		$cur  = isset( $job['cursor'] ) ? (int) $job['cursor'] : 0;
		$work = 0 === $cur ? array() : SHAMGRCO_Store::get( 'kw_work', array() );
		while ( $cur < count( $qs ) ) {
			list( $hub, $lang, $seed, $q ) = $qs[ $cur ];
			$got = 0;
			foreach ( array( 'g', 'b' ) as $src ) {
				$sugs = self::suggest( $src, $q, $lang );
				$got += count( $sugs );
				foreach ( $sugs as $rank => $s ) {
					$s = mb_strtolower( trim( (string) $s ) );
					if ( mb_strlen( $s ) < 6 || preg_match( self::NOISE, $s ) ) {
						continue;
					}
					$key = $lang . '|' . $s;
					if ( ! isset( $work[ $key ] ) ) {
						$work[ $key ] = array( 'kw' => $s, 'lang' => $lang, 'hub' => $hub, 'hits' => 0, 'score' => 0.0, 'src' => array(), 'seeds' => array() );
					}
					$work[ $key ]['hits']++;
					$work[ $key ]['score'] += 1.0 / ( 1 + $rank );
					$work[ $key ]['src'][ $src ]    = 1;
					$work[ $key ]['seeds'][ $seed ] = 1;
				}
			}
			$cur++;
			// Longer pause when both sources returned nothing (likely throttle).
			$delay = ( $got > 0 ) ? ( 120000 + wp_rand( 0, 100000 ) ) : ( 350000 + wp_rand( 0, 250000 ) );
			usleep( $delay );
			if ( time() >= $deadline ) {
				break;
			}
		}
		$job['cursor']   = $cur;
		$job['progress'] = 'keywords ' . $cur . '/' . count( $qs );
		if ( $cur < count( $qs ) ) {
			SHAMGRCO_Store::put( 'kw_work', $work );
			return false;
		}
		// Finalise.
		$rows = array();
		foreach ( $work as $r ) {
			$src = array_keys( $r['src'] );
			sort( $src );
			$seeds = array_keys( $r['seeds'] );
			sort( $seeds );
			$r['src']       = implode( '+', $src );
			$r['seeds']     = array_slice( $seeds, 0, 3 );
			$r['trend_rel'] = null;
			$r['trend_dir'] = null;
			$rows[]         = $r;
		}
		$trends_from = self::kw_carry_trends( $rows );
		if ( class_exists( 'SHAMGRCO_Trends' ) && SHAMGRCO_Trends::configured() ) {
			$need = array();
			foreach ( $rows as $r ) {
				if ( null === $r['trend_rel'] || '' === $r['trend_rel'] ) {
					$need[] = array( 'lang' => $r['lang'], 'kw' => $r['kw'] );
				}
			}
			$need = array_slice( $need, 0, 60 );
			if ( $need ) {
				$enriched = SHAMGRCO_Trends::enrich( $need );
				if ( is_wp_error( $enriched ) ) {
					$job['warnings'][] = 'DataForSEO Trends: ' . $enriched->get_error_message();
				} else {
					$n = 0;
					foreach ( $rows as &$r ) {
						$key = $r['lang'] . '|' . $r['kw'];
						if ( isset( $enriched[ $key ] ) ) {
							$r['trend_rel'] = $enriched[ $key ]['trend_rel'];
							$r['trend_dir'] = $enriched[ $key ]['trend_dir'];
							$n++;
						}
					}
					unset( $r );
					if ( $n ) {
						$trends_from = 'DataForSEO ' . self::today()->format( 'Y-m-d' );
						$job['log'][] = 'DataForSEO enriched Trends for ' . $n . ' keywords.';
					}
				}
			}
		}
		$rows = self::kw_score( self::kw_merge_gsc( $rows ) );
		SHAMGRCO_Store::put( 'kw_research', array(
			'generated'        => self::today()->format( 'Y-m-d' ),
			'researched_at'    => time(),
			'source_fp'        => self::kw_source_fp(),
			'method'           => 'Google+Bing autocomplete (IT: hl=it,gl=it; EN: hl=en,gl=us) x modifiers; GSC 90d merge' . ( $trends_from ? '; Google Trends from ' . $trends_from : '; no Google Trends (optional, DataForSEO in Settings)' ),
			'trends_generated' => $trends_from,
			'hubs'             => self::kw_hubs_meta(),
			'keywords'         => $rows,
		) );
		SHAMGRCO_Store::delete( 'kw_work' );
		unset( $job['cursor'], $job['progress'] );
		return true;
	}

	/** Date of the Trends data in a keyword-research file, or null. */
	public static function kw_trends_date( $kw ) {
		if ( ! empty( $kw['trends_generated'] ) ) {
			return $kw['trends_generated'];
		}
		foreach ( isset( $kw['keywords'] ) ? $kw['keywords'] : array() as $r ) {
			if ( ! empty( $r['trend_rel'] ) ) {
				return isset( $kw['generated'] ) ? $kw['generated'] : 'unknown date';
			}
		}
		return null;
	}

	/**
	 * Carry previously stored Trends onto matching keywords (lang + kw).
	 * Fresh Trends only run when DataForSEO is configured in Settings.
	 * @return string|null date of the Trends data
	 */
	private static function kw_carry_trends( &$rows ) {
		$old  = SHAMGRCO_Store::get( 'kw_research', array() );
		$date = self::kw_trends_date( $old );
		if ( ! $date ) {
			return null;
		}
		$map = array();
		foreach ( $old['keywords'] as $r ) {
			if ( isset( $r['trend_rel'] ) && null !== $r['trend_rel'] ) {
				$map[ $r['lang'] . '|' . $r['kw'] ] = array( $r['trend_rel'], isset( $r['trend_dir'] ) ? $r['trend_dir'] : null );
			}
		}
		foreach ( $rows as &$r ) {
			$k = $r['lang'] . '|' . $r['kw'];
			if ( isset( $map[ $k ] ) ) {
				$r['trend_rel'] = $map[ $k ][0];
				$r['trend_dir'] = $map[ $k ][1];
			}
		}
		unset( $r );
		return $date;
	}

	private static function kw_merge_gsc( $rows ) {
		$K   = SHAMGRCO_Store::get( 'kpi_data', array() );
		$gsc = array();
		foreach ( isset( $K['gsc_queries_l90'] ) ? $K['gsc_queries_l90'] : array() as $r ) {
			$gsc[ mb_strtolower( $r['q'] ) ] = $r;
		}
		foreach ( $rows as &$r ) {
			$g               = isset( $gsc[ $r['kw'] ] ) ? $gsc[ $r['kw'] ] : null;
			$r['gsc_pos']    = $g ? $g['p'] : null;
			$r['gsc_impr']   = $g ? (int) $g['i'] : 0;
			$r['gsc_clicks'] = $g ? (int) $g['c'] : 0;
		}
		return $rows;
	}

	private static function kw_remerge_gsc() {
		$o = SHAMGRCO_Store::get( 'kw_research' );
		if ( ! is_array( $o ) || ! $o ) {
			return;
		}
		if ( ! empty( $o['keywords'] ) && is_array( $o['keywords'] ) ) {
			$o['keywords'] = self::kw_score( self::kw_merge_gsc( $o['keywords'] ), false );
		}
		$o['hubs'] = self::kw_hubs_meta();
		if ( empty( $o['source_fp'] ) ) {
			$o['source_fp'] = self::kw_source_fp();
		}
		// researched_at / generated / Trends fields preserved, do not reset research age.
		SHAMGRCO_Store::put( 'kw_research', $o );
	}

	/** Opportunity score (port of score_rows). $filter=false keeps rows already filtered. */
	public static function kw_score( $rows, $filter = true ) {
		$hubs = SHAMGRCO_Settings::hubs();
		$core = array();
		foreach ( $hubs as $k => $h ) {
			if ( ! empty( $h['core'] ) ) {
				$core[ $k ] = '~' . str_replace( '~', '\~', $h['core'] ) . '~iu';
			}
		}
		$geo = SHAMGRCO_Settings::rx( 'geo' );
		$has_trends = false;
		$langs      = array();
		foreach ( $rows as $r ) {
			$l = isset( $r['lang'] ) ? (string) $r['lang'] : '';
			if ( '' !== $l ) {
				$langs[ $l ] = true;
			}
		}
		if ( ! $langs ) {
			$langs['en'] = true;
		}
		foreach ( array_keys( $langs ) as $lang ) {
			$trs = array();
			foreach ( $rows as $r ) {
				if ( $r['lang'] === $lang && ! empty( $r['trend_rel'] ) && $r['trend_rel'] > 0 ) {
					$trs[] = $r['trend_rel'];
				}
			}
			sort( $trs );
			$has_trends = $has_trends || (bool) $trs;
			foreach ( $rows as &$r ) {
				if ( $r['lang'] !== $lang ) {
					continue;
				}
				$t = ! empty( $r['trend_rel'] ) ? $r['trend_rel'] : 0;
				if ( $t > 0 && $trs ) {
					$n = 0;
					foreach ( $trs as $x ) {
						if ( $x <= $t ) {
							$n++;
						}
					}
					$r['trend_idx'] = (int) round( 100 * $n / count( $trs ) );
				} else {
					$r['trend_idx'] = 0;
				}
			}
			unset( $r );
		}
		foreach ( $rows as &$r ) {
			$k   = $r['kw'];
			$fit = ( isset( $core[ $r['hub'] ] ) && preg_match( $core[ $r['hub'] ], $k ) ) ? 1.0 : 0.0;
			if ( ! $fit ) {
				foreach ( $core as $h => $rx ) {
					if ( preg_match( $rx, $k ) ) {
						$r['hub'] = $h;
						$fit      = 0.85;
						break;
					}
				}
			}
			$r['intent'] = self::intent( $k );
			$r['keep']   = $fit > 0 && ! preg_match( self::BAD, $k ) && count( preg_split( '/\s+/u', $k ) ) <= 9;
			$sig         = min( 1.0, $r['score'] / 4.0 );
			$demand      = $has_trends ? $sig * 0.7 + ( $r['trend_idx'] / 100.0 ) * 0.3 : $sig;
			$g           = preg_match( $geo, $k ) ? 1.2 : 1.0;
			// Sitewide pos 4–30 boost only with enough impressions (avoids 1-impr noise).
			$impr        = isset( $r['gsc_impr'] ) ? (int) $r['gsc_impr'] : 0;
			$rb          = ( ! empty( $r['gsc_pos'] ) && $r['gsc_pos'] >= 4 && $r['gsc_pos'] <= 30 && $impr >= self::OPP_RANK_IMPR_FLOOR ) ? 1.25 : 1.0;
			$r['opportunity'] = round( min( 100.0, 100 * $demand * self::IW[ $r['intent'] ] * max( $fit, 0.01 ) * $g * $rb ), 1 );
		}
		unset( $r );
		if ( $filter ) {
			$rows = array_values( array_filter( $rows, function ( $r ) { return $r['keep']; } ) );
		}
		usort( $rows, function ( $a, $b ) { return $b['opportunity'] <=> $a['opportunity']; } );
		return $rows;
	}
}
