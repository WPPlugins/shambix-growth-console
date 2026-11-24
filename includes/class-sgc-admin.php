<?php
/** Admin pages: the dashboard (rendered in an isolated iframe), job controls, Ask AI, data import. */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu_reorder' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_credits_menu_script' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_action( 'wp_ajax_shamgrco_view', array( __CLASS__, 'view' ) );
		add_action( 'wp_ajax_shamgrco_plan_toggle', array( __CLASS__, 'ajax_plan_toggle' ) );
		add_action( 'wp_ajax_shamgrco_plan_ignore', array( __CLASS__, 'ajax_plan_ignore' ) );
		add_action( 'wp_ajax_shamgrco_ask_reset', array( __CLASS__, 'ajax_ask_reset' ) );
		add_action( 'wp_ajax_shamgrco_watch_path', array( __CLASS__, 'ajax_watch_path' ) );
		add_action( 'wp_ajax_shamgrco_save_pref', array( __CLASS__, 'ajax_save_pref' ) );
		add_action( 'wp_ajax_shamgrco_dismiss_inventory_drift', array( __CLASS__, 'ajax_dismiss_inventory_drift' ) );
		add_action( 'admin_post_shamgrco_import', array( __CLASS__, 'import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SHAMGRCO_FILE ), array( __CLASS__, 'plugin_action_links' ) );
	}

	/** Plugins list quick links (Settings + Get Credits → portal). */
	public static function plugin_action_links( $links ) {
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com';
		$credits = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : $portal;
		$extra  = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) ) . '">' . esc_html__( 'Settings', 'shambix-growth-console' ) . '</a>',
			'<a href="' . esc_url( $credits ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Credits', 'shambix-growth-console' ) . '</a>',
		);
		return array_merge( $extra, $links );
	}

	public static function menu() {
		// Position 58: below Comments (25), above Appearance (60). Avoid high positions that sit next to core items.
		add_menu_page( __( 'Growth Console', 'shambix-growth-console' ), __( 'Growth Console', 'shambix-growth-console' ), 'manage_options', 'shamgrco', array( __CLASS__, 'render' ), 'dashicons-chart-area', 58 );
		add_submenu_page( 'shamgrco', __( 'Growth Console', 'shambix-growth-console' ), __( 'Dashboard', 'shambix-growth-console' ), 'manage_options', 'shamgrco', array( __CLASS__, 'render' ) );
		add_submenu_page( 'shamgrco', __( 'Growth Console Settings', 'shambix-growth-console' ), __( 'Settings', 'shambix-growth-console' ), 'manage_options', 'shamgrco-settings', array( 'SHAMGRCO_Settings', 'render_page' ) );
		add_submenu_page( 'shamgrco', __( 'Growth Console Help', 'shambix-growth-console' ), __( 'Help', 'shambix-growth-console' ), 'manage_options', 'shamgrco-help', array( 'SHAMGRCO_Help', 'render_page' ) );
		add_submenu_page( 'shamgrco', __( 'Get Credits', 'shambix-growth-console' ), __( 'Get Credits', 'shambix-growth-console' ), 'manage_options', 'shamgrco-get-credits', array( __CLASS__, 'redirect_get_credits' ) );
	}

	/**
	 * Final submenu order: Dashboard, Profiles, Settings, Help, Logs, Get Credits (portal URL).
	 * Profiles/Logs register from their own classes at lower priority.
	 */
	public static function menu_reorder() {
		global $submenu;
		if ( empty( $submenu['shamgrco'] ) || ! is_array( $submenu['shamgrco'] ) ) {
			return;
		}
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com';
		$credits = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : $portal;
		$by     = array();
		foreach ( $submenu['shamgrco'] as $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( 'shamgrco-get-credits' === $slug || $slug === $portal || ( $credits && $slug === $credits ) ) {
				$item[2] = $credits ? $credits : $portal;
				$by['shamgrco-get-credits'] = $item;
				continue;
			}
			$by[ $slug ] = $item;
		}
		$order  = array( 'shamgrco', 'shamgrco-profiles', 'shamgrco-settings', 'shamgrco-help', 'shamgrco-logs', 'shamgrco-get-credits' );
		$sorted = array();
		foreach ( $order as $slug ) {
			if ( isset( $by[ $slug ] ) ) {
				$sorted[] = $by[ $slug ];
				unset( $by[ $slug ] );
			}
		}
		foreach ( $by as $item ) {
			$sorted[] = $item;
		}
		$submenu['shamgrco'] = $sorted;
	}

	/** Open Get Credits in a new tab (WP submenu has no target=_blank). Enqueued, not echoed. */
	public static function enqueue_credits_menu_script() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : 'https://growthcloud.shambix.com';
		if ( ! $portal ) {
			return;
		}
		wp_register_script( 'sgc-credits-menu', false, array(), SHAMGRCO_VERSION, true );
		wp_enqueue_script( 'sgc-credits-menu' );
		$js = sprintf(
			'document.addEventListener("DOMContentLoaded",function(){var href=%s,links=document.querySelectorAll("#toplevel_page_shamgrco a[href]");for(var i=0;i<links.length;i++){if(links[i].getAttribute("href")===href){links[i].setAttribute("target","_blank");links[i].setAttribute("rel","noopener noreferrer");}}});',
			wp_json_encode( $portal )
		);
		wp_add_inline_script( 'sgc-credits-menu', $js );
	}

	/** Fallback if the submenu slug was not rewritten to the portal URL. */
	public static function redirect_get_credits() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		$url = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : 'https://growthcloud.shambix.com';
		if ( ! $url ) {
			wp_die( esc_html__( 'Portal URL unavailable.', 'shambix-growth-console' ), 500 );
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$allow = static function ( $hosts ) use ( $host ) {
			if ( $host ) {
				$hosts[] = $host;
			}
			return $hosts;
		};
		add_filter( 'allowed_redirect_hosts', $allow );
		wp_safe_redirect( $url );
		remove_filter( 'allowed_redirect_hosts', $allow );
		exit;
	}

	public static function assets( $hook ) {
		// Widget CSS on WP Dashboard (index.php); full console assets only on sgc* pages.
		if ( 'index.php' === $hook ) {
			$css_ver = @filemtime( SHAMGRCO_DIR . 'assets/admin.css' ) ?: SHAMGRCO_VERSION;
			$js_ver  = @filemtime( SHAMGRCO_DIR . 'assets/admin.js' ) ?: SHAMGRCO_VERSION;
			wp_enqueue_style( 'sgc-admin', SHAMGRCO_URL . 'assets/admin.css', array(), $css_ver );
			wp_enqueue_script( 'sgc-admin', SHAMGRCO_URL . 'assets/admin.js', array(), $js_ver, true );
			wp_localize_script(
				'sgc-admin',
				'SGCA',
				array(
					'i18n' => array(
						'widgetClicks' => __( 'Clicks', 'shambix-growth-console' ),
						'widgetImpr'   => __( 'Impressions', 'shambix-growth-console' ),
						/* translators: %s: week start date (localized) */
						'widgetWeekOf' => __( 'Week of %s', 'shambix-growth-console' ),
					),
				)
			);
			return;
		}
		// Menu slugs are shamgrco / shamgrco-*; also accept legacy sgc-* hooks during transition.
		if ( false === strpos( $hook, 'shamgrco' ) && false === strpos( $hook, 'sgc-' ) ) {
			return;
		}
		$pid = '';
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			// Read-only profile switch for asset localization (capability via admin menu).
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( ! empty( $_GET['edit'] ) && false !== strpos( $hook, 'shamgrco-profiles' ) ) {
				$edit = SHAMGRCO_Profiles::sanitize_id( sanitize_text_field( wp_unslash( $_GET['edit'] ) ) );
				if ( $edit && SHAMGRCO_Profiles::exists( $edit ) ) {
					$pid = SHAMGRCO_Profiles::set_current( $edit );
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( ! $pid ) {
				$pid = SHAMGRCO_Profiles::resolve_request_profile();
			}
		}
		$css_ver = @filemtime( SHAMGRCO_DIR . 'assets/admin.css' ) ?: SHAMGRCO_VERSION;
		$js_ver  = @filemtime( SHAMGRCO_DIR . 'assets/admin.js' ) ?: SHAMGRCO_VERSION;
		wp_enqueue_style( 'sgc-admin', SHAMGRCO_URL . 'assets/admin.css', array(), $css_ver );
		wp_enqueue_script( 'sgc-admin', SHAMGRCO_URL . 'assets/admin.js', array(), $js_ver, true );
		$kw_due = class_exists( 'SHAMGRCO_Collector' )
			&& (bool) SHAMGRCO_Settings::get( 'kw_enabled' )
			&& ! SHAMGRCO_Collector::kw_is_fresh();
		wp_localize_script( 'sgc-admin', 'SGCA', array(
			'ajax'       => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'shamgrco_admin' ),
			'job'        => SHAMGRCO_Jobs::public_job( SHAMGRCO_Jobs::current() ),
			'profile_id' => $pid ? $pid : '',
			'durations'  => class_exists( 'SHAMGRCO_Jobs' ) ? SHAMGRCO_Jobs::get_durations() : array( 'data' => 0, 'keywords' => 0, 'ai' => 0 ),
			'kw_due'     => $kw_due,
			'i18n'       => array(
				'refreshing'       => __( 'Refreshing data', 'shambix-growth-console' ),
				'analysing'        => __( 'AI is analysing your data', 'shambix-growth-console' ),
				'rebuilding'       => __( 'Rebuilding', 'shambix-growth-console' ),
				'answering'        => __( 'AI is answering', 'shambix-growth-console' ),
				'profiling'        => __( 'AI is profiling', 'shambix-growth-console' ),
				'waitingAnswer'    => __( 'Waiting for your answer', 'shambix-growth-console' ),
				'answerBelow'      => __( 'Answer below to continue', 'shambix-growth-console' ),
				'sendingAnswer'    => __( 'Sending answer', 'shambix-growth-console' ),
				'expectedAbout1'   => __( 'Expected time: about 1 min', 'shambix-growth-console' ),
				/* translators: %d: estimated minutes */
				'expectedAbout'    => __( 'Expected time: about %d min', 'shambix-growth-console' ),
				'creditsFmt'       => /* translators: %s: credit balance */ __( 'Credits: %s', 'shambix-growth-console' ),
				'creditsEllipsis'  => __( 'Credits: …', 'shambix-growth-console' ),
				'profileCredits'   => /* translators: 1: profile name, 2: credit balance */ __( '%1$s · Credits: %2$s', 'shambix-growth-console' ),
				'usageLoading'     => __( 'Loading recent activity…', 'shambix-growth-console' ),
				'usageEmpty'       => __( 'No recent credit activity', 'shambix-growth-console' ),
				'usageFailed'      => __( 'Could not load recent activity', 'shambix-growth-console' ),
				'buyCredits'       => __( 'Buy credits', 'shambix-growth-console' ),
				'lowCreditsStopped' => __( 'Not started. Add credits first, then run it again.', 'shambix-growth-console' ),
				'creditsGuide'     => __( 'How many credits do I need?', 'shambix-growth-console' ),
				'propsLoading'     => __( 'Loading…', 'shambix-growth-console' ),
				'propsLoadingNote' => __( 'Loading properties from Google…', 'shambix-growth-console' ),
				'propsUpdatedNow'  => __( 'List updated just now.', 'shambix-growth-console' ),
				/* translators: 1: HTTP status code, 2: server message */
				'serverSaidOverload'   => __( 'Server said (HTTP %1$s): %2$s. Temporary host/proxy overload; retry shortly.', 'shambix-growth-console' ),
				/* translators: 1: HTTP status code, 2: server message */
				'serverSaid'           => __( 'Server said (HTTP %1$s): %2$s', 'shambix-growth-console' ),
				'unreadableResponse'   => __( 'unreadable response', 'shambix-growth-console' ),
				'jobStarting'          => __( 'Starting', 'shambix-growth-console' ),
				'jobDone'              => __( 'Done', 'shambix-growth-console' ),
				/* translators: %s: reason the job stopped */
				'jobStopped'           => __( 'Stopped: %s', 'shambix-growth-console' ),
				'jobWorking'           => __( 'Working', 'shambix-growth-console' ),
				'jobAiNeedsAnswer'     => __( 'AI needs an answer.', 'shambix-growth-console' ),
				'jobStartAnyway'       => __( 'Start anyway (the other job is abandoned)?', 'shambix-growth-console' ),
				'watchEnterPath'       => __( 'Enter a path or URL.', 'shambix-growth-console' ),
				'watchFailed'          => __( 'Could not watch that page.', 'shambix-growth-console' ),
				'watchSaved'           => __( 'Saved.', 'shambix-growth-console' ),
				'testingGoogle'        => __( 'Testing… (save property choices first if you just changed them)', 'shambix-growth-console' ),
				'testingCloud'         => __( 'Testing… (save first if you just pasted a key)', 'shambix-growth-console' ),
				/* translators: 1: Google account, 2: Search Console status, 3: GA4 status */
				'googleTestSummary'    => __( 'Account <code>%1$s</code> · GSC: %2$s · GA4: %3$s', 'shambix-growth-console' ),
				'statusIncomplete'     => __( 'Incomplete', 'shambix-growth-console' ),
				'propsLoadFailed'      => __( 'Could not load properties', 'shambix-growth-console' ),
				'propsNoMatchTitle'    => __( 'No matching properties', 'shambix-growth-console' ),
				/* translators: %s: site host */
				'noGscForHost'         => __( 'No Search Console property for %s.', 'shambix-growth-console' ),
				'noGscThisSite'        => __( 'No Search Console property matches this site.', 'shambix-growth-console' ),
				'pickGscProperty'      => __( 'Pick a matching Search Console property, then Save and Test.', 'shambix-growth-console' ),
				'gscNoGa4'             => __( 'Search Console is available; no matching GA4 property (optional but needed for Tracking).', 'shambix-growth-console' ),
				'googlePropsLoadFailed'=> __( 'Could not load Google properties', 'shambix-growth-console' ),
				'nomatchGsc'           => __( 'No Search Console property matches this site', 'shambix-growth-console' ),
				'nomatchGscGa4'        => __( 'No Search Console or GA4 property matches this site', 'shambix-growth-console' ),
				'nomatchTail'          => __( 'Connect using the account that has access to this website on Google Analytics and Google Search Console. If you just added the property, click <b>Refresh properties</b> or <b>Reload list</b>.', 'shambix-growth-console' ),
				'propsSelectMatch'     => __( 'Select a matching property…', 'shambix-growth-console' ),
				'propsNoGsc'           => __( 'No matching Search Console property', 'shambix-growth-console' ),
				'propsNoGa4'           => __( 'No matching GA4 property', 'shambix-growth-console' ),
				/* translators: 1: property, 2: site host */
				'propMatches'          => __( '%1$s · matches %2$s', 'shambix-growth-console' ),
				'propsOtherGroup'      => __( 'Other properties (cannot save)', 'shambix-growth-console' ),
				'themeToLight'         => __( 'Switch to light theme', 'shambix-growth-console' ),
				'themeToDark'          => __( 'Switch to dark theme', 'shambix-growth-console' ),
				/* translators: %s: log entry id */
				'logTitle'             => __( 'Log %s', 'shambix-growth-console' ),
				'logLoadFailed'        => __( 'Failed to load', 'shambix-growth-console' ),
				'logSuccess'           => __( 'success', 'shambix-growth-console' ),
				'logFailed'            => __( 'failed', 'shambix-growth-console' ),
				'logTruncated'         => __( 'payload truncated', 'shambix-growth-console' ),
				'statusReady'      => __( 'Ready', 'shambix-growth-console' ),
				'statusTestFailed' => __( 'Test failed', 'shambix-growth-console' ),
				'statusConnectedNoCredits' => __( 'Connected, no credits', 'shambix-growth-console' ),
				'statusBuyCreditsPortal'   => __( 'Buy credits in the portal before AI profiling or analysis.', 'shambix-growth-console' ),
				'statusConnProblem'        => __( 'Connection problem', 'shambix-growth-console' ),
				'statusKeyNotVerified'     => __( 'Key saved, not verified', 'shambix-growth-console' ),
				'statusClickTestCloud'     => __( 'Click Test Cloud connection below.', 'shambix-growth-console' ),
				'statusNotSetUp'           => __( 'Not set up', 'shambix-growth-console' ),
				'statusAddPortalKey'       => __( 'Add a portal API key (sgc_…), Save Changes, then Test.', 'shambix-growth-console' ),
				'noProfileSet'             => __( 'No profile set', 'shambix-growth-console' ),
				'googleNotConnected'       => __( 'Google not connected', 'shambix-growth-console' ),
				'noApiKeySet'              => __( 'No API key set', 'shambix-growth-console' ),
				'moneyHubsNow'     => __( 'Money hubs now:', 'shambix-growth-console' ),
				'none'             => __( '(none)', 'shambix-growth-console' ),
				'removedHubs'      => __( 'Removed hubs:', 'shambix-growth-console' ),
				'addedHubs'        => __( 'Added hubs:', 'shambix-growth-console' ),
				'dismissNotice'    => __( 'Dismiss this notice.', 'shambix-growth-console' ),
				'flashSaved'       => __( 'Profile saved.', 'shambix-growth-console' ),
				'flashAiCheckOk'   => __( 'AI Recheck saved the profile.', 'shambix-growth-console' ),
				'flashAiBuildOk'   => __( 'AI Build saved the profile.', 'shambix-growth-console' ),
				'flashSomethingWrong' => __( 'Something went wrong.', 'shambix-growth-console' ),
				/* translators: %s: error message */
				'flashAiCheckFail' => __( 'AI Recheck failed: %s', 'shambix-growth-console' ),
				/* translators: %s: error message */
				'flashAiBuildFail' => __( 'AI Build failed: %s', 'shambix-growth-console' ),
				/* translators: %s: error message */
				'flashSaveFail'    => __( 'Save failed: %s', 'shambix-growth-console' ),
				'flashUpdatedSections' => __( 'Updated sections:', 'shambix-growth-console' ),
				'flashNoFieldChanges'  => __( 'No field changes (model already matched).', 'shambix-growth-console' ),
				'flashPathsRefresh'    => __( 'Hub paths or audit pages changed: run Refresh data to update the URL map.', 'shambix-growth-console' ),
				'jobUnknownError'      => __( 'Unknown error', 'shambix-growth-console' ),
				'jobStepFailed'        => __( 'Job step failed. Check Logs for details.', 'shambix-growth-console' ),
				'jobNoActive'          => __( 'No active job. Start again from the dashboard.', 'shambix-growth-console' ),
				'jobStartFailed'       => __( 'Could not start job.', 'shambix-growth-console' ),
				'kpiAdjLeads'          => __( 'Leads', 'shambix-growth-console' ),
				'kpiAdjPurchases'      => __( 'Purchases', 'shambix-growth-console' ),
				'kpiAdjRemove'         => __( 'Remove', 'shambix-growth-console' ),
				'kpiAdjEdit'           => __( 'Edit', 'shambix-growth-console' ),
				'kpiAdjAdd'            => __( 'Add', 'shambix-growth-console' ),
				'kpiAdjUpdate'         => __( 'Update', 'shambix-growth-console' ),
				'kpiAdjCancel'         => __( 'Cancel', 'shambix-growth-console' ),
				'kpiAdjNeedDates'      => __( 'Choose a from and to date.', 'shambix-growth-console' ),
				'kpiAdjNeedCount'      => __( 'Count must be at least 1.', 'shambix-growth-console' ),
				'kpiAdjSaving'         => __( 'Saving…', 'shambix-growth-console' ),
				'kpiAdjSaved'          => __( 'Saved.', 'shambix-growth-console' ),
				'kpiAdjSaveFail'       => __( 'Save failed.', 'shambix-growth-console' ),
			),
		) );
	}

	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'shamgrco_overview', __( 'Growth Console', 'shambix-growth-console' ), array( __CLASS__, 'render_dashboard_widget' ) );
	}

	/** Compact WP admin dashboard widget: 28-day KPIs with deltas + trend charts. */
	public static function render_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pid = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::resolve_request_profile() : '';
		$has_data = (bool) SHAMGRCO_Store::mtime( 'dashboard' );
		$has_key  = SHAMGRCO_Settings::ai_ready();
		$cfg      = SHAMGRCO_Settings::is_configured();
		$schema   = class_exists( 'SHAMGRCO_Profiles' ) ? (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) : 0;
		$ready    = true;
		if ( class_exists( 'SHAMGRCO_Profiles' ) && $schema >= 2 ) {
			$ready = $pid && SHAMGRCO_Profiles::is_ready( $pid );
		}
		$console = admin_url( 'admin.php?page=shamgrco' );
		echo '<div class="sgc-dash-widget">';
		if ( ! $cfg ) {
			echo '<p class="sgc-meta">' . wp_kses(
				sprintf(
					/* translators: %s: Settings admin URL */
					__( 'Connect Google in <a href="%s">Settings</a> first.', 'shambix-growth-console' ),
					esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
				),
				array( 'a' => array( 'href' => true ) )
			) . '</p>';
		} elseif ( ! $has_data ) {
			echo '<p class="sgc-meta">' . wp_kses(
				sprintf(
					/* translators: %s: Growth Console dashboard URL */
					__( 'No dashboard data yet. Open <a href="%s">Growth Console</a> and run Refresh.', 'shambix-growth-console' ),
					esc_url( $console )
				),
				array( 'a' => array( 'href' => true ) )
			) . '</p>';
			if ( ! $ready ) {
				echo '<p class="sgc-meta">' . wp_kses(
					sprintf(
						/* translators: %s: Profiles admin URL */
						__( 'Finish AI profiling on <a href="%s">Profiles</a> before Refresh.', 'shambix-growth-console' ),
						esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
					),
					array( 'a' => array( 'href' => true ) )
				) . '</p>';
			}
		} else {
			$dash   = SHAMGRCO_Store::get( 'dashboard', array() );
			$kpis   = isset( $dash['kpis'] ) && is_array( $dash['kpis'] ) ? $dash['kpis'] : array();
			$weekly = isset( $dash['weekly'] ) && is_array( $dash['weekly'] ) ? $dash['weekly'] : array();
			$last   = isset( $dash['last_day'] ) ? (string) $dash['last_day'] : '';
			$through = $last ? $last : ( isset( $dash['generated'] ) ? substr( (string) $dash['generated'], 0, 10 ) : '' );

			echo '<div class="sgc-dw-head">';
			echo '<p class="sgc-dw-period">' . wp_kses(
				__( 'Last <strong>28 days</strong> vs the 28 before', 'shambix-growth-console' ),
				array( 'strong' => array() )
			);
			if ( $through ) {
				echo ' · ' . esc_html(
					sprintf(
						/* translators: %s: date (Y-m-d) */
						__( 'data through %s', 'shambix-growth-console' ),
						$through
					)
				);
			}
			echo '</p>';
			echo '<a class="sgc-dw-open" href="' . esc_url( $console ) . '">' . esc_html__( 'Open console', 'shambix-growth-console' ) . '</a>';
			echo '</div>';

			$trend = self::widget_trend_svg( $weekly );
			if ( $trend ) {
				echo '<div class="sgc-dw-chart" role="img" aria-label="' . esc_attr__( 'Weekly organic clicks and impressions trend', 'shambix-growth-console' ) . '">';
				echo $trend; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built with esc_attr
				echo '<div class="sgc-dw-tip" hidden></div>';
				echo '<div class="sgc-dw-legend"><span class="sgc-dw-leg sgc-dw-leg-c">' . esc_html__( 'Clicks', 'shambix-growth-console' ) . '</span><span class="sgc-dw-leg sgc-dw-leg-i">' . esc_html__( 'Impressions', 'shambix-growth-console' ) . '</span></div>';
				echo '</div>';
			}

			if ( $kpis ) {
				echo '<ul class="sgc-dw-kpis">';
				$colors = array(
					'clicks'   => '#2a78d6',
					'impr'     => '#5b6b7c',
					'sessions' => '#3d8fad',
					'buyer'    => '#1baf7a',
					'svc'      => '#0b6e99',
					'leads'    => '#7c5cbf',
					'revenue'  => '#1baf7a',
					'aov'      => '#0b6e99',
				);
				foreach ( $kpis as $k ) {
					$id    = isset( $k['id'] ) ? (string) $k['id'] : '';
					$label = self::kpi_label( $k );
					$v     = array_key_exists( 'v', $k ) ? $k['v'] : null;
					$prev  = array_key_exists( 'prev', $k ) ? $k['prev'] : null;
					$spark = isset( $k['spark'] ) && is_array( $k['spark'] ) ? $k['spark'] : array();
					$disp  = self::widget_fmt_kpi( $k );
					$delta = self::widget_delta( $v, $prev );
					$color = isset( $colors[ $id ] ) ? $colors[ $id ] : '#2a78d6';
					$alarm = ! empty( $k['alarm'] );
					echo '<li class="sgc-dw-card' . ( $alarm ? ' is-alarm' : '' ) . '">';
					echo '<span class="sgc-dw-l">' . esc_html( $label ) . '</span>';
					echo '<strong class="sgc-dw-v">' . esc_html( $disp ) . '</strong>';
					$adj = isset( $k['adj'] ) ? (int) $k['adj'] : 0;
					if ( $adj > 0 ) {
						echo '<span class="sgc-dw-note">' . esc_html(
							sprintf(
								/* translators: %d: number of owner test events excluded from the KPI */
								_n( '%d test excluded', '%d tests excluded', $adj, 'shambix-growth-console' ),
								$adj
							)
						) . '</span>';
					}
					echo '<span class="sgc-dw-delta is-' . esc_attr( $delta['cls'] ) . '">' . esc_html( $delta['text'] ) . '</span>';
					$svg = self::widget_spark_svg( $spark, $color );
					if ( $svg ) {
						echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built with esc_attr
					}
					echo '</li>';
				}
				echo '</ul>';
			}

			if ( ! $ready ) {
				echo '<p class="sgc-meta">' . wp_kses(
					sprintf(
						/* translators: %s: Profiles admin URL */
						__( 'Finish AI profiling on <a href="%s">Profiles</a> before Refresh.', 'shambix-growth-console' ),
						esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
					),
					array( 'a' => array( 'href' => true ) )
				) . '</p>';
			}
			if ( ! $has_key ) {
				echo '<p class="sgc-meta">' . esc_html__( 'Connect Growth Cloud in Settings for AI advice.', 'shambix-growth-console' ) . '</p>';
			}
		}
		echo '<p class="sgc-dw-links">';
		$links = array(
			'shamgrco'          => __( 'Console', 'shambix-growth-console' ),
			'shamgrco-profiles' => __( 'Profiles', 'shambix-growth-console' ),
			'shamgrco-settings' => __( 'Settings', 'shambix-growth-console' ),
			'shamgrco-help'     => __( 'Help', 'shambix-growth-console' ),
		);
		$parts = array();
		foreach ( $links as $slug => $label ) {
			$parts[] = '<a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo wp_kses(
			implode( ' · ', $parts ),
			array(
				'a' => array( 'href' => true ),
			)
		);
		echo '</p></div>';
	}

	/**
	 * Localized At a glance / widget KPI title (Builder stores English labels in dashboard JSON).
	 *
	 * @param array $k
	 * @return string
	 */
	private static function kpi_label( $k ) {
		$id   = isset( $k['id'] ) ? (string) $k['id'] : '';
		$help = isset( $k['help'] ) ? (string) $k['help'] : '';
		if ( 'kpi_svc_shop' === $help || ( 'svc' === $id && class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_product_site() ) ) {
			return __( 'Product page impressions', 'shambix-growth-console' );
		}
		if ( 'kpi_leads_shop' === $help || ( 'leads' === $id && class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_purchase_site() ) ) {
			return __( 'Purchases', 'shambix-growth-console' );
		}
		if ( class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_content_site() ) {
			$content_map = array(
				'buyer' => __( 'Discovery impressions', 'shambix-growth-console' ),
				'svc'   => __( 'Topic page impressions', 'shambix-growth-console' ),
				'leads' => __( 'Signups & goals', 'shambix-growth-console' ),
			);
			if ( isset( $content_map[ $id ] ) ) {
				return $content_map[ $id ];
			}
		}
		$map = array(
			'clicks'   => __( 'Organic clicks', 'shambix-growth-console' ),
			'impr'     => __( 'Impressions', 'shambix-growth-console' ),
			'sessions' => __( 'Search visits', 'shambix-growth-console' ),
			'buyer'    => __( 'Buyer-intent impressions', 'shambix-growth-console' ),
			'svc'      => __( 'Service page impressions', 'shambix-growth-console' ),
			'leads'    => __( 'Tracked leads', 'shambix-growth-console' ),
			'revenue'  => __( 'Revenue', 'shambix-growth-console' ),
			'aov'      => __( 'Avg order value', 'shambix-growth-console' ),
		);
		if ( isset( $map[ $id ] ) ) {
			return $map[ $id ];
		}
		return isset( $k['label'] ) ? (string) $k['label'] : $id;
	}

	/**
	 * Format a KPI card for the WP dashboard widget (honours money format).
	 *
	 * @param array $k KPI row.
	 * @return string
	 */
	private static function widget_fmt_kpi( $k ) {
		$v = is_array( $k ) && array_key_exists( 'v', $k ) ? $k['v'] : null;
		if ( is_array( $k ) && isset( $k['format'] ) && 'money' === $k['format'] ) {
			return self::widget_fmt_money( $v, isset( $k['currency'] ) ? $k['currency'] : '' );
		}
		return self::widget_fmt( $v );
	}

	/**
	 * Format a KPI value for the WP dashboard widget.
	 *
	 * @param mixed $v
	 * @return string
	 */
	private static function widget_fmt( $v ) {
		if ( null === $v || '' === $v ) {
			return '–';
		}
		if ( is_numeric( $v ) ) {
			return class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::format_number( $v ) : number_format_i18n( (float) $v );
		}
		return (string) $v;
	}

	/**
	 * Money display for widget revenue / AOV (number + ISO currency when present).
	 *
	 * @param mixed  $v
	 * @param string $currency
	 * @return string
	 */
	private static function widget_fmt_money( $v, $currency = '' ) {
		if ( null === $v || '' === $v || ! is_numeric( $v ) ) {
			return '–';
		}
		$num  = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::format_number( $v, 2 ) : number_format_i18n( (float) $v, 2 );
		$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $currency ) );
		if ( 3 === strlen( $code ) ) {
			return $num . ' ' . $code;
		}
		return $num;
	}

	/**
	 * Compact % change vs prior 28 days (same logic as the console delta helper).
	 *
	 * @param mixed $v
	 * @param mixed $prev
	 * @return array{text:string,cls:string}
	 */
	private static function widget_delta( $v, $prev ) {
		if ( null === $prev || ! is_numeric( $prev ) ) {
			return array( 'text' => __( 'no prior', 'shambix-growth-console' ), 'cls' => 'flat' );
		}
		$pn = (float) $prev;
		if ( 0.0 === $pn ) {
			if ( is_numeric( $v ) && (float) $v > 0 ) {
				return array( 'text' => __( 'new', 'shambix-growth-console' ), 'cls' => 'up' );
			}
			return array( 'text' => __( 'no prior', 'shambix-growth-console' ), 'cls' => 'flat' );
		}
		if ( ! is_numeric( $v ) ) {
			return array( 'text' => __( 'no prior', 'shambix-growth-console' ), 'cls' => 'flat' );
		}
		$d = (int) round( ( (float) $v - $pn ) / $pn * 100 );
		if ( 0 === $d ) {
			return array( 'text' => __( '0% vs prior', 'shambix-growth-console' ), 'cls' => 'flat' );
		}
		return array(
			/* translators: %s: signed percentage change, e.g. +12 or -5 */
			'text' => sprintf( __( '%s%% vs prior', 'shambix-growth-console' ), ( $d > 0 ? '+' : '' ) . $d ),
			'cls'  => $d > 0 ? 'up' : 'down',
		);
	}

	/**
	 * Mini sparkline SVG from a numeric series (e.g. 16 weekly points).
	 *
	 * @param array  $series
	 * @param string $stroke
	 * @return string HTML
	 */
	private static function widget_spark_svg( $series, $stroke = '#2a78d6' ) {
		$vals = array();
		foreach ( (array) $series as $n ) {
			if ( is_numeric( $n ) ) {
				$vals[] = (float) $n;
			}
		}
		if ( count( $vals ) < 2 ) {
			return '';
		}
		$w   = 140;
		$h   = 32;
		$pad = 2;
		$min = min( $vals );
		$max = max( $vals );
		$rng = max( 1e-9, $max - $min );
		$n   = count( $vals );
		$pts = array();
		foreach ( $vals as $i => $val ) {
			$x = $pad + ( $i / ( $n - 1 ) ) * ( $w - 2 * $pad );
			$y = $h - $pad - ( ( $val - $min ) / $rng ) * ( $h - 2 * $pad );
			$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}
		$last = $pts[ count( $pts ) - 1 ];
		$lp   = array_map( 'floatval', explode( ',', $last ) );
		return '<svg class="sgc-dw-spark" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" width="100%" height="' . (int) $h . '" preserveAspectRatio="none" aria-hidden="true">'
			. '<polyline fill="none" stroke="' . esc_attr( $stroke ) . '" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" points="' . esc_attr( implode( ' ', $pts ) ) . '"/>'
			. '<circle cx="' . esc_attr( (string) $lp[0] ) . '" cy="' . esc_attr( (string) $lp[1] ) . '" r="2.2" fill="' . esc_attr( $stroke ) . '"/>'
			. '</svg>';
	}

	/**
	 * Dual-series trend (clicks + impressions) from dashboard weekly rows.
	 *
	 * @param array $weekly
	 * @return string HTML SVG or empty
	 */
	private static function widget_trend_svg( $weekly ) {
		$rows = array();
		foreach ( array_values( (array) $weekly ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			// Skip incomplete calendar weeks (and legacy partial flags) so the sparkline does not dip.
			if ( ! empty( $row['partial'] ) ) {
				continue;
			}
			$rows[] = $row;
		}
		$rows = array_slice( $rows, -16 );
		$c = array();
		$i = array();
		foreach ( $rows as $row ) {
			$c[] = isset( $row['c'] ) && is_numeric( $row['c'] ) ? (float) $row['c'] : 0.0;
			$i[] = isset( $row['i'] ) && is_numeric( $row['i'] ) ? (float) $row['i'] : 0.0;
		}
		if ( count( $c ) < 3 ) {
			return '';
		}
		$w    = 560;
		$h    = 96;
		$padx = 6;
		$pady = 10;
		$n    = count( $c );
		$line = static function ( $vals, $ymin, $yrange ) use ( $n, $w, $h, $padx, $pady ) {
			$pts = array();
			foreach ( $vals as $idx => $val ) {
				$x = $padx + ( $idx / ( $n - 1 ) ) * ( $w - 2 * $padx );
				$y = $h - $pady - ( ( $val - $ymin ) / $yrange ) * ( $h - 2 * $pady );
				$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
			}
			return $pts;
		};
		$cmin = min( $c );
		$cmax = max( $c );
		$imin = min( $i );
		$imax = max( $i );
		$cr   = max( 1e-9, $cmax - $cmin );
		$ir   = max( 1e-9, $imax - $imin );
		$cp   = $line( $c, $cmin, $cr );
		$ip   = $line( $i, $imin, $ir );
		$area = $cp;
		$area[] = ( $w - $padx ) . ',' . ( $h - $pady );
		$area[] = $padx . ',' . ( $h - $pady );
		$hits  = '';
		$slot  = $n > 1 ? ( $w - 2 * $padx ) / ( $n - 1 ) : $w;
		$hit_w = max( 18, $slot * 0.9 );
		foreach ( $rows as $idx => $row ) {
			$xy    = array_map( 'floatval', explode( ',', $cp[ $idx ] ) );
			$start = isset( $row['start'] ) ? substr( (string) $row['start'], 0, 10 ) : '';
			$cv    = isset( $c[ $idx ] ) ? $c[ $idx ] : 0.0;
			$iv    = isset( $i[ $idx ] ) ? $i[ $idx ] : 0.0;
			$hx    = $xy[0] - ( $hit_w / 2 );
			$hits .= '<rect class="sgc-dw-hit" x="' . esc_attr( (string) round( $hx, 1 ) ) . '" y="0" width="' . esc_attr( (string) round( $hit_w, 1 ) ) . '" height="' . (int) $h . '"'
				. ' data-start="' . esc_attr( $start ) . '"'
				. ' data-c="' . esc_attr( self::widget_fmt( $cv ) ) . '"'
				. ' data-i="' . esc_attr( self::widget_fmt( $iv ) ) . '"'
				. ' tabindex="0" role="img" aria-label="' . esc_attr(
					sprintf(
						/* translators: 1: week start date, 2: clicks, 3: impressions */
						__( 'Week of %1$s: %2$s clicks, %3$s impressions', 'shambix-growth-console' ),
						$start,
						self::widget_fmt( $cv ),
						self::widget_fmt( $iv )
					)
				) . '"/>';
		}
		return '<svg class="sgc-dw-trend" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" width="100%" height="' . (int) $h . '" preserveAspectRatio="none">'
			. '<defs><linearGradient id="sgcDwFill" x1="0" y1="0" x2="0" y2="1">'
			. '<stop offset="0%" stop-color="#2a78d6" stop-opacity=".28"/><stop offset="100%" stop-color="#2a78d6" stop-opacity="0"/>'
			. '</linearGradient></defs>'
			. '<polygon fill="url(#sgcDwFill)" points="' . esc_attr( implode( ' ', $area ) ) . '" pointer-events="none"/>'
			. '<polyline fill="none" stroke="#5b6b7c" stroke-width="2" stroke-opacity=".7" stroke-linecap="round" stroke-linejoin="round" points="' . esc_attr( implode( ' ', $ip ) ) . '" pointer-events="none"/>'
			. '<polyline fill="none" stroke="#2a78d6" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="' . esc_attr( implode( ' ', $cp ) ) . '" pointer-events="none"/>'
			. '<g class="sgc-dw-hits">' . $hits . '</g>'
			. '</svg>';
	}

	private static function ago( $t ) {
		if ( ! $t ) {
			return __( 'never', 'shambix-growth-console' );
		}
		return sprintf(
			/* translators: %s: human-readable time difference (e.g. "2 hours") */
			__( '%s ago', 'shambix-growth-console' ),
			human_time_diff( $t, time() )
		);
	}

	/**
	 * Compact "?" tip for dashboard controls (hover / click popover via admin.js).
	 *
	 * @param string $text Tip body (plain text).
	 * @return string HTML
	 */
	public static function info_tip( $text ) {
		$text = (string) $text;
		return '<span class="sgc-info-wrap"><button type="button" class="sgc-info-btn" aria-expanded="false" aria-label="' . esc_attr( $text ) . '" data-sgc-tip="' . esc_attr( $text ) . '">?</button></span>';
	}

	/**
	 * Shared Claude ask_user panel (question + option buttons + free text).
	 * Used by Dashboard job chrome and Profiles job chrome; painted by admin.js.
	 */
	public static function render_job_ask_panel() {
		?>
		<div id="sgc-job-ask" class="sgc-job-ask" hidden>
			<p id="sgc-job-question" class="sgc-job-question"></p>
			<p id="sgc-job-ask-note" class="description sgc-job-ask-note" hidden></p>
			<div id="sgc-job-options" class="sgc-ask-options" hidden role="group" aria-label="<?php echo esc_attr__( 'Suggested answers', 'shambix-growth-console' ); ?>"></div>
			<label class="screen-reader-text" for="sgc-job-answer"><?php esc_html_e( 'Your answer', 'shambix-growth-console' ); ?></label>
			<textarea id="sgc-job-answer" rows="3" class="large-text" placeholder="<?php echo esc_attr__( 'Or type your own answer…', 'shambix-growth-console' ); ?>"></textarea>
			<p class="description sgc-job-ask-help"><?php esc_html_e( 'Pick a suggested answer or type your own, then send.', 'shambix-growth-console' ); ?></p>
			<p><button type="button" class="button button-primary" id="sgc-job-answer-btn"><?php esc_html_e( 'Send answer', 'shambix-growth-console' ); ?></button></p>
		</div>
		<?php
	}

	/** Full-width branded header shown at the top of every Growth Console admin page. */
	public static function brand_header() {
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'shamgrco'; // phpcs:ignore WordPress.Security.NonceVerification
		$nav    = array(
			'shamgrco'          => __( 'Dashboard', 'shambix-growth-console' ),
			'shamgrco-profiles' => __( 'Profiles', 'shambix-growth-console' ),
			'shamgrco-settings' => __( 'Settings', 'shambix-growth-console' ),
			'shamgrco-help'     => __( 'Help', 'shambix-growth-console' ),
		);
		$prefs  = SHAMGRCO_Settings::prefs();
		$theme  = ( isset( $prefs['theme'] ) && 'dark' === $prefs['theme'] ) ? 'dark' : 'light';
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com';
		$credits_url = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : $portal;
		$cloud  = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::ui_status() : array( 'connected' => false, 'balance' => null, 'label' => '', 'portal' => $credits_url, 'error' => '', 'key_set' => false );
		$key_ok = ! empty( $cloud['key_set'] ) || ( class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled() );
		$google_ok = class_exists( 'SHAMGRCO_Settings' ) && ( SHAMGRCO_Settings::google_oauth_connected() || (bool) SHAMGRCO_Settings::google_sa() );
		$google_email = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::google_account_email() : '';
		$pid    = '';
		$pname  = '';
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pid = SHAMGRCO_Profiles::current();
			if ( ! $pid ) {
				$pid = SHAMGRCO_Profiles::default_id();
			}
			if ( $pid ) {
				$m     = SHAMGRCO_Profiles::read_meta( $pid );
				$pname = ( $m && ! empty( $m['name'] ) ) ? (string) $m['name'] : $pid;
			}
		}
		$steps  = class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::next_steps() : array();
		$issues = 0;
		foreach ( $steps as $st ) {
			if ( in_array( $st[0], array( 'todo', 'warn' ), true ) ) {
				$issues++;
			}
		}
		$tips_ok = ( 0 === $issues );
		$acct_ok = ( ! empty( $cloud['connected'] ) && $key_ok && $pname && $google_ok );
		?>
		<div class="sgc-brandbar">
			<div class="sgc-bb-title">
				<span class="sgc-bb-logo" aria-hidden="true"></span>
				<div>
					<div class="sgc-bb-name"><?php esc_html_e( 'Shambix Growth Console', 'shambix-growth-console' ); ?></div>
					<div class="sgc-bb-sub"><?php esc_html_e( 'Turn Search Console & GA4 data into things to actually do', 'shambix-growth-console' ); ?></div>
				</div>
			</div>
			<div class="sgc-bb-right">
				<div class="sgc-bb-menus">
					<div class="sgc-bb-menu" id="sgc-bb-tips" data-issue-count="<?php echo (int) $issues; ?>">
						<button type="button" class="sgc-bb-menu-btn" aria-expanded="false" aria-controls="sgc-bb-tips-panel" id="sgc-bb-tips-btn">
							<span class="sgc-bb-dot <?php echo $tips_ok ? 'is-ok' : 'is-bad'; ?> is-pulse" aria-hidden="true"></span>
							<span class="sgc-bb-count" id="sgc-bb-tips-count" hidden>0</span>
							<span><?php esc_html_e( 'Tips & Issues', 'shambix-growth-console' ); ?></span>
						</button>
						<div class="sgc-bb-panel" id="sgc-bb-tips-panel" hidden role="region" aria-labelledby="sgc-bb-tips-btn">
							<div class="sgc-bb-panel-h">
								<strong><?php echo $tips_ok ? esc_html__( 'You are all set', 'shambix-growth-console' ) : esc_html__( 'What to do next', 'shambix-growth-console' ); ?></strong>
								<a href="<?php echo esc_url( class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url() : admin_url( 'admin.php?page=shamgrco-help' ) ); ?>"><?php esc_html_e( 'full guide', 'shambix-growth-console' ); ?></a>
							</div>
							<ul class="sgc-bb-tips-list">
								<?php foreach ( $steps as $st ) :
									$sid = class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::next_step_id( $st ) : '';
									?>
									<li class="sgc-bb-tip sgc-<?php echo esc_attr( $st[0] ); ?>" data-tip-id="<?php echo esc_attr( $sid ); ?>">
										<span class="sgc-bb-tip-ic" aria-hidden="true"><?php
										echo 'ok' === $st[0] ? '✓' : ( 'warn' === $st[0] ? '!' : ( 'info' === $st[0] ? '•' : '✗' ) );
										?></span>
										<span class="sgc-bb-tip-body"><?php echo wp_kses_post( $st[1] ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</div>
					<div class="sgc-bb-menu" id="sgc-bb-account" data-connected="<?php echo ! empty( $cloud['connected'] ) ? '1' : '0'; ?>" data-key-set="<?php echo $key_ok ? '1' : '0'; ?>" data-google="<?php echo $google_ok ? '1' : '0'; ?>" data-profile="<?php echo esc_attr( $pname ); ?>">
						<button type="button" class="sgc-bb-menu-btn" aria-expanded="false" aria-controls="sgc-bb-account-panel" id="sgc-bb-account-btn">
							<span class="sgc-bb-dot <?php echo $acct_ok ? 'is-ok' : 'is-bad'; ?> is-pulse" id="sgc-bb-account-dot" aria-hidden="true"></span>
							<span id="sgc-bb-account-label"><?php
							if ( ! $pname ) {
								esc_html_e( 'No profile set', 'shambix-growth-console' );
							} elseif ( ! $google_ok ) {
								esc_html_e( 'Google not connected', 'shambix-growth-console' );
							} elseif ( ! $key_ok ) {
								esc_html_e( 'No API key set', 'shambix-growth-console' );
							} elseif ( ! empty( $cloud['connected'] ) && null !== $cloud['balance'] ) {
								echo esc_html(
									sprintf(
										/* translators: 1: profile name, 2: credit balance */
										__( '%1$s · Credits: %2$s', 'shambix-growth-console' ),
										$pname,
										SHAMGRCO_Settings::format_number( (int) $cloud['balance'] )
									)
								);
							} else {
								echo esc_html(
									sprintf(
										/* translators: %s: profile name */
										__( '%s · Credits: …', 'shambix-growth-console' ),
										$pname
									)
								);
							}
							?></span>
						</button>
						<div class="sgc-bb-panel sgc-bb-panel-account" id="sgc-bb-account-panel" hidden role="region" aria-labelledby="sgc-bb-account-btn">
							<?php if ( $pname ) : ?>
								<p class="sgc-bb-acct-line"><span class="sgc-bb-acct-k"><?php esc_html_e( 'Profile', 'shambix-growth-console' ); ?></span> <code><?php echo esc_html( $pid ); ?></code> · <?php echo esc_html( $pname ); ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $pid ) ) ); ?>"><?php esc_html_e( 'Edit', 'shambix-growth-console' ); ?></a>
								</p>
							<?php else : ?>
								<p class="sgc-bb-acct-line sgc-bb-acct-warn"><span class="sgc-bb-dot is-bad is-pulse" aria-hidden="true"></span> <?php
								echo wp_kses(
									sprintf(
										/* translators: %s: Profiles admin URL */
										__( 'No profile set · <a href="%s">Open Profiles</a>', 'shambix-growth-console' ),
										esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
									),
									array( 'a' => array( 'href' => true ) )
								);
								?></p>
							<?php endif; ?>
							<?php if ( ! $google_ok ) : ?>
								<p class="sgc-bb-acct-line sgc-bb-acct-warn" id="sgc-bb-acct-google-warn"><span class="sgc-bb-dot is-bad is-pulse" aria-hidden="true"></span> <?php
								echo wp_kses(
									sprintf(
										/* translators: %s: Settings admin URL */
										__( 'Google not connected · <a href="%s">Settings → Connect with Google</a>', 'shambix-growth-console' ),
										esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
									),
									array( 'a' => array( 'href' => true ) )
								);
								?></p>
							<?php else :
								$gsc = class_exists( 'SHAMGRCO_Settings' ) ? (string) SHAMGRCO_Settings::get( 'gsc_site' ) : '';
								$ga4 = class_exists( 'SHAMGRCO_Settings' ) ? (string) SHAMGRCO_Settings::get( 'ga4_property' ) : '';
								?>
								<p class="sgc-bb-acct-line" id="sgc-bb-acct-google-ok">
									<span class="sgc-bb-acct-k"><?php esc_html_e( 'Google', 'shambix-growth-console' ); ?></span>
									<?php if ( $google_email ) : ?>
										<code><?php echo esc_html( $google_email ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'connected', 'shambix-growth-console' ); ?>
									<?php endif; ?>
									<?php if ( $gsc ) : ?> · <span class="sgc-bb-acct-k"><?php esc_html_e( 'GSC', 'shambix-growth-console' ); ?></span> <code><?php echo esc_html( $gsc ); ?></code><?php endif; ?>
									<?php if ( $ga4 ) : ?> · <span class="sgc-bb-acct-k"><?php esc_html_e( 'GA4', 'shambix-growth-console' ); ?></span> <code><?php echo esc_html( $ga4 ); ?></code><?php endif; ?>
									· <a href="<?php echo esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'shambix-growth-console' ); ?></a>
								</p>
							<?php endif; ?>
							<?php if ( ! $key_ok ) : ?>
								<p class="sgc-bb-acct-line sgc-bb-acct-warn"><span class="sgc-bb-dot is-bad is-pulse" aria-hidden="true"></span> <?php
								echo wp_kses(
									sprintf(
										/* translators: %s: Settings admin URL */
										__( 'No API key set · <a href="%s">Open Settings</a>', 'shambix-growth-console' ),
										esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
									),
									array( 'a' => array( 'href' => true ) )
								);
								?></p>
							<?php else : ?>
								<p class="sgc-bb-acct-line">
									<span class="sgc-bb-acct-k"><?php esc_html_e( 'Credits', 'shambix-growth-console' ); ?></span>
									<a href="<?php echo esc_url( ! empty( $cloud['portal'] ) ? $cloud['portal'] : $credits_url ); ?>" target="_blank" rel="noopener" id="sgc-bb-credits-link">
										<strong id="sgc-bb-balance"><?php
										if ( ! empty( $cloud['connected'] ) && null !== $cloud['balance'] ) {
											echo esc_html( SHAMGRCO_Settings::format_number( (int) $cloud['balance'] ) );
										} else {
											echo '…';
										}
										?></strong>
									</a>
									<?php if ( ! empty( $cloud['label'] ) ) : ?>
										· <span id="sgc-bb-label"><?php echo esc_html( $cloud['label'] ); ?></span>
									<?php else : ?>
										· <span id="sgc-bb-label"></span>
									<?php endif; ?>
									· <a href="<?php echo esc_url( $portal ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manage in portal', 'shambix-growth-console' ); ?></a>
								</p>
								<ul class="sgc-bb-usage" id="sgc-bb-usage" hidden aria-live="polite" aria-label="<?php echo esc_attr__( 'Recent credit activity', 'shambix-growth-console' ); ?>"></ul>
								<?php if ( empty( $cloud['connected'] ) ) : ?>
									<p class="sgc-bb-acct-line sgc-bb-acct-warn" id="sgc-bb-acct-conn-warn"><span class="sgc-bb-dot is-bad is-pulse" aria-hidden="true"></span> <?php
									echo wp_kses(
										sprintf(
											/* translators: %s: Settings admin URL */
											__( 'Cloud not verified · <a href="%s">Settings → Test Cloud</a>', 'shambix-growth-console' ),
											esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
										),
										array( 'a' => array( 'href' => true ) )
									);
									?></p>
								<?php endif; ?>
							<?php endif; ?>
							<p class="sgc-bb-acct-line"><button type="button" class="sgc-bb-linkish" id="sgc-bb-credits-guide-btn"><?php esc_html_e( 'Credits & prices', 'shambix-growth-console' ); ?></button></p>
						</div>
					</div>
				</div>
				<nav class="sgc-bb-nav" aria-label="<?php echo esc_attr__( 'Growth Console', 'shambix-growth-console' ); ?>">
					<?php foreach ( $nav as $slug => $label ) : ?>
						<a class="<?php echo $page === $slug ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
					<button type="button" class="sgc-bb-theme" id="sgc-theme-btn" data-theme="<?php echo esc_attr( $theme ); ?>" title="<?php echo esc_attr( 'dark' === $theme ? __( 'Switch to light theme', 'shambix-growth-console' ) : __( 'Switch to dark theme', 'shambix-growth-console' ) ); ?>" aria-label="<?php echo esc_attr__( 'Switch dashboard theme', 'shambix-growth-console' ); ?>">
						<?php
						echo 'dark' === $theme
							? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
							: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
						?>
					</button>
				</nav>
			</div>
		</div>
		<dialog id="sgc-credits-guide" class="sgc-guide-dialog">
			<form method="dialog" class="sgc-guide-panel">
				<header class="sgc-guide-h">
					<h2><?php esc_html_e( 'Credits & prices', 'shambix-growth-console' ); ?></h2>
					<button type="submit" class="sgc-guide-close" aria-label="<?php echo esc_attr__( 'Close', 'shambix-growth-console' ); ?>">×</button>
				</header>
				<div class="sgc-guide-body">
					<p><?php esc_html_e( 'Credits power AI only: first-time site profile, weekly advice, and Ask. Refresh without + AI does not use them. DataForSEO (Trends / SERP) is billed separately if you use it.', 'shambix-growth-console' ); ?></p>
					<p><?php
					echo wp_kses(
						__( '<strong>What is a credit?</strong> Roughly <strong>1 credit ≈ 1,000 tokens</strong> (pieces of text the AI reads and writes). You are not charged "1 credit per analysis." A full run uses many credits because the AI may open several of your pages and write a detailed plan.', 'shambix-growth-console' ),
						array( 'strong' => array() )
					);
					?></p>
					<p><?php
					echo wp_kses(
						__( '<strong>What changes the cost?</strong> How big the site is, how many money pages you have, whether you have multiple languages, and how much the AI chooses to look up to improve the advice. You do not pick that step by step.', 'shambix-growth-console' ),
						array( 'strong' => array() )
					);
					?></p>
					<p><?php
					echo wp_kses(
						__( '<strong>Example (medium site):</strong> one language (or two if multilingual), several money pages, a blog, and a contact page. On a site like that:', 'shambix-growth-console' ),
						array( 'strong' => array() )
					);
					?></p>
					<ul>
						<li><?php echo wp_kses( __( '<strong>First profile:</strong> about <strong>40–120 credits</strong> (once).', 'shambix-growth-console' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>One full advice run:</strong> about <strong>50–90 credits</strong> (a half-finished research-heavy run can already use ~40).', 'shambix-growth-console' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>Ask a question:</strong> usually a few to a few dozen credits.', 'shambix-growth-console' ), array( 'strong' => array() ) ); ?></li>
					</ul>
					<p><strong><?php esc_html_e( 'Simple starting packs:', 'shambix-growth-console' ); ?></strong></p>
					<ul>
						<li><?php echo wp_kses( __( '<strong>100 credits:</strong> profile and, on a smaller site, a try of the advice.', 'shambix-growth-console' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>500 credits:</strong> profile plus roughly 4 to 9 advice runs.', 'shambix-growth-console' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>1000 credits:</strong> profile plus roughly 10 to 19 advice runs.', 'shambix-growth-console' ), array( 'strong' => array() ) ); ?></li>
					</ul>
					<p class="sgc-guide-meta"><?php
					echo wp_kses(
						sprintf(
							/* translators: %s: Help credits section URL */
							__( 'Credits are prepaid and non-refundable. You can move them between your sites. Full guide and prices: <a href="%s">Help → Credits &amp; prices</a>.', 'shambix-growth-console' ),
							esc_url( class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url( 'credits' ) : admin_url( 'admin.php?page=shamgrco-help#credits' ) )
						),
						array(
							'em' => array(),
							'a'  => array( 'href' => true ),
						)
					);
					?></p>
				</div>
				<footer class="sgc-guide-f">
					<button type="submit" class="button"><?php esc_html_e( 'Close', 'shambix-growth-console' ); ?></button>
				</footer>
			</form>
		</dialog>
		<?php
	}

	/**
	 * Author-only: show Dashboard JSON import (kpi / kw_research / audit from _local_dash).
	 * define( 'SHAMGRCO_ALLOW_LOCAL_IMPORT', true ); in wp-config.
	 */
	public static function local_import_allowed() {
		return class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::local_import_allowed() : ( defined( 'SHAMGRCO_ALLOW_LOCAL_IMPORT' ) && SHAMGRCO_ALLOW_LOCAL_IMPORT );
	}

	/** Promo footer (Shambix services + Patcherly) shown at the bottom of every admin page. UTM-tagged. */
	public static function brand_footer() {
		$utm = function ( $url, $content ) {
			return add_query_arg( array(
				'utm_source'   => 'growth-console',
				'utm_medium'   => 'wp-plugin',
				'utm_campaign' => 'sgc-promo',
				'utm_content'  => $content,
			), $url );
		};
		$services = array(
			'wordpress-woocommerce'   => array( __( 'WordPress & WooCommerce', 'shambix-growth-console' ), 'https://www.shambix.com/wordpress-woocommerce/' ),
			'web-app-development'     => array( __( 'Custom web & mobile apps', 'shambix-growth-console' ), 'https://www.shambix.com/web-app-development/' ),
			'ai-agents'               => array( __( 'AI agents & automation', 'shambix-growth-console' ), 'https://www.shambix.com/ai-agents/' ),
			'artificial-intelligence' => array( __( 'Cloud & private AI', 'shambix-growth-console' ), 'https://www.shambix.com/artificial-intelligence/' ),
		);
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com';
		$credits_url = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : $portal;
		$terms  = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'terms' ) : $portal . '/terms';
		$privacy = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'privacy' ) : $portal . '/privacy';
		$help   = class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url() : admin_url( 'admin.php?page=shamgrco-help' );
		$cloud  = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::ui_status() : array( 'connected' => false, 'balance' => null );
		$shambix = $utm( 'https://www.shambix.com/', 'footer-shambix' );
		echo '<div class="sgc-page-foot">';
		echo '<div class="sgc-promos">';
		// Shambix
		echo '<div class="sgc-promo sgc-promo-shambix"><span class="sgc-tag">' . wp_kses(
			sprintf(
				/* translators: %s: Shambix homepage URL */
				__( 'Built by <a href="%s" target="_blank" rel="noopener">Shambix</a>', 'shambix-growth-console' ),
				esc_url( $shambix )
			),
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		) . '</span><h3>' . esc_html__( 'Need it built, not just measured?', 'shambix-growth-console' ) . '</h3><p>' . wp_kses(
			sprintf(
				/* translators: %s: Shambix homepage URL */
				__( '<a href="%s" target="_blank" rel="noopener">Shambix</a> ships production WordPress, WooCommerce, custom apps and AI for SMEs and agencies without an in-house tech team.', 'shambix-growth-console' ),
				esc_url( $shambix )
			),
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		) . '</p><div class="sgc-links">';
		foreach ( $services as $slug => $svc ) {
			echo '<a href="' . esc_url( $utm( $svc[1], $slug ) ) . '" target="_blank" rel="noopener">' . esc_html( $svc[0] ) . '</a>';
		}
		echo '</div><a class="sgc-cta" href="' . esc_url( $utm( 'https://www.shambix.com/contact/', 'get-a-quote' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get a quote →', 'shambix-growth-console' ) . '</a></div>';
		// Patcherly (colon instead of em dash per copy rule).
		echo '<div class="sgc-promo sgc-promo-patcherly"><span class="sgc-tag">' . esc_html__( 'From the makers of this plugin', 'shambix-growth-console' ) . '</span><h3>' . esc_html__( 'Patcherly: catch & fix site errors 24/7', 'shambix-growth-console' ) . '</h3><p>' . esc_html__( 'Patcherly watches WordPress & WooCommerce around the clock, writes a fix for your exact site, and lets you review, apply and roll back in seconds.', 'shambix-growth-console' ) . '</p><a class="sgc-cta" href="' . esc_url( $utm( 'https://patcherly.com/', 'patcherly' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Try Patcherly →', 'shambix-growth-console' ) . '</a></div>';
		echo '</div>';
		echo '<p class="sgc-promo-foot">';
		echo '<a href="' . esc_url( $portal ) . '" target="_blank" rel="noopener">' . esc_html__( 'Portal', 'shambix-growth-console' ) . '</a>';
		echo ' &middot; <a href="' . esc_url( $credits_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Credits', 'shambix-growth-console' );
		if ( ! empty( $cloud['connected'] ) && null !== $cloud['balance'] ) {
			echo ' (' . esc_html( SHAMGRCO_Settings::format_number( (int) $cloud['balance'] ) ) . ')';
		}
		echo '</a>';
		echo ' &middot; <a href="' . esc_url( $terms ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'shambix-growth-console' ) . '</a>';
		echo ' &middot; <a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy', 'shambix-growth-console' ) . '</a>';
		echo ' &middot; <a href="' . esc_url( $help ) . '">' . esc_html__( 'Help', 'shambix-growth-console' ) . '</a>';
		echo ' &middot; ' . esc_html(
			sprintf(
				/* translators: %s: plugin version */
				__( 'Growth Console v%s', 'shambix-growth-console' ),
				SHAMGRCO_VERSION
			)
		);
		echo ' &middot; ' . wp_kses(
			sprintf(
				/* translators: %s: Shambix homepage URL */
				__( 'made by <a href="%s" target="_blank" rel="noopener">Shambix</a>', 'shambix-growth-console' ),
				esc_url( $shambix )
			),
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		);
		echo '</p>';
		echo '</div>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pid = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::resolve_request_profile() : '';
		$has_data = (bool) SHAMGRCO_Store::mtime( 'dashboard' );
		$has_key  = SHAMGRCO_Settings::ai_ready();
		$cloud_st = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::ui_status() : array( 'connected' => false, 'balance' => null, 'label' => '', 'portal' => '', 'error' => '' );
		$cfg      = SHAMGRCO_Settings::is_configured();
		$schema   = class_exists( 'SHAMGRCO_Profiles' ) ? (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) : 0;
		// Schema ≥2: no profile ⇒ not ready (do not treat missing pid as ready).
		$ready    = true;
		if ( class_exists( 'SHAMGRCO_Profiles' ) && $schema >= 2 ) {
			$ready = $pid && SHAMGRCO_Profiles::is_ready( $pid );
		}
		$onboarding = class_exists( 'SHAMGRCO_Wizard' ) && SHAMGRCO_Wizard::show_onboarding();
		$core_ready = class_exists( 'SHAMGRCO_Wizard' ) ? SHAMGRCO_Wizard::core_ready() : ( $cfg && $ready && $has_key );
		$can_refresh = $cfg && $ready;
		$can_ai      = $has_key && $has_data && $ready;
		$ai       = SHAMGRCO_Profiles::get_ai_report();
		$conv     = SHAMGRCO_Store::get( 'conv_ask', array() );
		$view_args = array( 'action' => 'shamgrco_view', 'nonce' => wp_create_nonce( 'shamgrco_view' ) );
		if ( $pid ) {
			$view_args['profile'] = $pid;
		}
		$view = add_query_arg( $view_args, admin_url( 'admin-ajax.php' ) );
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : ( ! empty( $cloud_st['portal'] ) ? $cloud_st['portal'] : '' );
		?>
		<div class="wrap sgc-wrap<?php echo $onboarding ? ' sgc-onboarding' : ''; ?>">
			<?php self::brand_header(); ?>
			<?php if ( class_exists( 'SHAMGRCO_Settings' ) ) { settings_errors( SHAMGRCO_Settings::OPT ); } ?>
			<?php if ( class_exists( 'SHAMGRCO_Wizard' ) ) { SHAMGRCO_Wizard::render(); } ?>
			<?php
			// First install: wizard step 4 owns Refresh (+ AI). Hide empty meta/controls until a dashboard exists.
			$show_dash_bar = $core_ready && ( $has_data || ! $onboarding );
			?>
			<?php if ( $show_dash_bar ) : ?>
			<div class="sgc-bar">
				<div class="sgc-bar-l">
					<h1 class="screen-reader-text"><?php esc_html_e( 'Growth Console', 'shambix-growth-console' ); ?></h1>
					<?php if ( class_exists( 'SHAMGRCO_Profiles' ) && count( SHAMGRCO_Profiles::enabled_ids() ) > 1 ) : ?>
						<label class="sgc-inline"><?php esc_html_e( 'Profile', 'shambix-growth-console' ); ?>
							<select id="sgc-profile-switch" onchange="location.href=this.value">
								<?php foreach ( SHAMGRCO_Profiles::list_all() as $p ) : if ( empty( $p['enabled'] ) ) continue; ?>
									<option value="<?php echo esc_url( admin_url( 'admin.php?page=shamgrco&profile=' . rawurlencode( $p['id'] ) ) ); ?>" <?php selected( $pid, $p['id'] ); ?>><?php echo esc_html( $p['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
					<?php
					$kw_ts  = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::kw_researched_ts() : SHAMGRCO_Store::mtime( 'kw_research' );
					$ai_ts  = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::ai_report_ts( $ai ) : ( ( is_array( $ai ) && ! empty( $ai['generated'] ) ) ? strtotime( (string) $ai['generated'] ) : 0 );
					$td     = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::kw_trends_date( SHAMGRCO_Store::get( 'kw_research', array() ) ) : null;
					$meta   = sprintf(
						/* translators: 1: relative time for KPI data, 2: relative time for AI analysis, 3: relative time for keywords */
						__( 'Data: %1$s · Analysis: %2$s · Keywords: %3$s', 'shambix-growth-console' ),
						self::ago( SHAMGRCO_Store::mtime( 'kpi_data' ) ),
						self::ago( $ai_ts ),
						self::ago( $kw_ts )
					);
					if ( $td ) {
						$td_ts = strtotime( (string) $td );
						$meta .= ' · ' . sprintf(
							/* translators: %s: relative time or date for Trends data */
							__( 'Trends: %s', 'shambix-growth-console' ),
							$td_ts ? self::ago( $td_ts ) : $td
						);
					}
					?>
					<span class="sgc-meta"><?php echo esc_html( $meta ); ?></span>
				</div>
				<div class="sgc-bar-r">
					<?php
					$tip_plus_ai = __( 'After Refresh, also run AI analysis (uses Growth Cloud credits). For a normal "what to do this week" pass, leave this ticked. Untick for the cheaper/faster numbers-only path.', 'shambix-growth-console' );
					$tip_redo    = __( 'Also run full keyword research now (Google + Bing autocomplete), even if it is still within the Settings refresh interval. Use after changing hubs or seeds. Leave unticked for a normal Refresh (GSC positions rematch only).', 'shambix-growth-console' );
					$kw_days     = (int) ( class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::kw_refresh_days() : SHAMGRCO_Settings::get( 'kw_refresh_days' ) );
					$kw_on       = (bool) SHAMGRCO_Settings::get( 'kw_enabled' );
					$tip_refresh = $kw_on
						? sprintf(
							/* translators: %d: keyword refresh interval in days */
							__( 'Pulls Search Console + GA4, audits pages, rematches keyword positions, and runs full keyword research only when older than %d days (Settings) or when + keywords is ticked, then rebuilds the dashboard. Alone (without + AI) is useful when you only want fresh numbers: after a ship, to confirm crawl/index, weekly pulls, or when you are out of credits / do not need a new plan yet. Existing AI advice stays until you regenerate.', 'shambix-growth-console' ),
							$kw_days
						)
						: __( 'Pulls Search Console + GA4, audits pages, rematches GSC positions onto cached keywords (Keyword research is off in Settings), then rebuilds the dashboard. Alone (without + AI) is useful when you only want fresh numbers. Existing AI advice stays until you regenerate.', 'shambix-growth-console' );
					$tip_regen   = __( 'Rewrites Overview and the Action plan from the current data (uses Growth Cloud credits). Does not pull new numbers: Refresh first if the data is old.', 'shambix-growth-console' );
					$tip_ask     = __( 'Chat about your data (Search Console, GA4, pages). Uses Growth Cloud credits. Continues until you start a new conversation.', 'shambix-growth-console' );
					?>
					<label class="sgc-inline"><input type="checkbox" id="sgc-with-ai" <?php checked( $has_key && $can_ai ); ?> <?php disabled( ! $has_key || ! $can_refresh ); ?>> <?php esc_html_e( '+ AI', 'shambix-growth-console' ); ?></label><?php echo self::info_tip( $tip_plus_ai ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper ?>
					<?php if ( $kw_on ) : ?>
					<label class="sgc-inline"><input type="checkbox" id="sgc-force-kw"> <?php esc_html_e( '+ keywords', 'shambix-growth-console' ); ?></label><?php echo self::info_tip( $tip_redo ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
					<button class="button button-primary" data-job="refresh" <?php disabled( ! $can_refresh ); ?>><?php esc_html_e( 'Refresh data', 'shambix-growth-console' ); ?></button><?php echo self::info_tip( $tip_refresh ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button class="button" data-job="ai" <?php disabled( ! $can_ai ); ?>><?php esc_html_e( 'Regenerate AI advice', 'shambix-growth-console' ); ?></button><?php echo self::info_tip( $tip_regen ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button class="button" id="sgc-ask-toggle" <?php disabled( ! $can_ai ); ?>><?php esc_html_e( 'Ask AI', 'shambix-growth-console' ); ?></button><?php echo self::info_tip( $tip_ask ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( ! $onboarding && ! $has_key ) : ?>
				<div class="notice notice-error inline sgc-cloud-gate"><p>
					<strong><?php esc_html_e( 'Growth Cloud is required for AI profiling and analysis.', 'shambix-growth-console' ); ?></strong>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: Settings admin URL */
							__( 'Connect a site API key in <a href="%s">Settings</a>', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
						),
						array( 'a' => array( 'href' => true ) )
					);
					?>
					<?php if ( $portal ) : ?>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: Growth Cloud portal URL */
								__( '(or <a href="%s" target="_blank" rel="noopener">open the portal</a> to create one)', 'shambix-growth-console' ),
								esc_url( $portal )
							),
							array(
								'a' => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
							)
						);
						?>
					<?php endif; ?>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: Profiles admin URL */
							__( 'Then go to <a href="%s">Profiles</a> → Build with AI / Recheck, before generating your dashboard.', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
						),
						array( 'a' => array( 'href' => true ) )
					);
					?>
				</p></div>
			<?php elseif ( ! $onboarding && $cloud_st['connected'] && null !== $cloud_st['balance'] && (int) $cloud_st['balance'] <= 0 ) : ?>
				<div class="notice notice-warning inline sgc-cloud-gate"><p>
					<strong><?php esc_html_e( 'No Growth Cloud credits left.', 'shambix-growth-console' ); ?></strong>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: Growth Cloud portal URL */
							__( '<a href="%s" target="_blank" rel="noopener">Buy credits in the portal</a> before running AI profiling or analysis.', 'shambix-growth-console' ),
							esc_url( $portal )
						),
						array(
							'a' => array(
								'href'   => true,
								'target' => true,
								'rel'    => true,
							),
						)
					);
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! $onboarding && $schema >= 2 && ! $ready ) : ?>
				<div class="notice notice-warning inline"><p><?php
				if ( $pid ) {
					echo wp_kses(
						sprintf(
							/* translators: 1: profile id, 2: Profiles edit URL */
							__( 'Profile <code>%1$s</code> is not ready. <a href="%2$s">Open Profiles</a> and run <strong>Build with AI</strong> (or Recheck) before Refresh / Ask.', 'shambix-growth-console' ),
							esc_html( $pid ),
							esc_url( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $pid ) ) )
						),
						array(
							'code'   => array(),
							'a'      => array( 'href' => true ),
							'strong' => array(),
						)
					);
				} else {
					echo wp_kses(
						sprintf(
							/* translators: %s: Profiles admin URL */
							__( 'Create a profile and run AI Build until it is <em>ready</em> before Refresh / Ask. <a href="%s">Open Profiles</a>.', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
						),
						array(
							'em' => array(),
							'a'  => array( 'href' => true ),
						)
					);
				}
				?></p></div>
			<?php endif; ?>
			<?php
			$need_refresh = get_transient( 'shamgrco_notice_refresh_' . get_current_user_id() );
			if ( $need_refresh && ! ( $onboarding && ! $has_data ) ) :
				delete_transient( 'shamgrco_notice_refresh_' . get_current_user_id() );
				?>
				<div class="notice notice-info inline"><p><?php
				echo wp_kses(
					__( 'AI updated the site model. Run <strong>Refresh data</strong> so the hub URL map and audits pick up the new paths.', 'shambix-growth-console' ),
					array( 'strong' => array() )
				);
				?></p></div>
			<?php elseif ( $need_refresh ) :
				delete_transient( 'shamgrco_notice_refresh_' . get_current_user_id() );
			endif; ?>
			<?php
			if ( ! $onboarding && $schema >= 2 && $ready && $pid && class_exists( 'SHAMGRCO_Wizard' ) ) {
				SHAMGRCO_Wizard::render_inventory_drift_notice( $pid );
			}
			?>

			<div id="sgc-job" class="sgc-job" hidden>
				<div class="sgc-job-h"><strong id="sgc-job-title"><?php esc_html_e( 'Working…', 'shambix-growth-console' ); ?></strong> <span id="sgc-job-step" class="sgc-meta"></span>
					<span class="sgc-job-actions"><button class="button-link" id="sgc-job-log-toggle"><?php esc_html_e( 'log', 'shambix-growth-console' ); ?></button> · <button class="button-link" id="sgc-job-cancel"><?php esc_html_e( 'cancel', 'shambix-growth-console' ); ?></button> · <button class="button-link" id="sgc-job-close"><?php esc_html_e( 'close', 'shambix-growth-console' ); ?></button></span></div>
				<p id="sgc-job-eta" class="sgc-meta sgc-job-eta" hidden></p>
				<div class="sgc-progress"><span id="sgc-job-bar"></span></div>
				<pre id="sgc-job-log" hidden></pre>
				<?php self::render_job_ask_panel(); ?>
				<p class="sgc-meta"><?php esc_html_e( 'Keep this tab open while it runs (scheduled refreshes run on their own).', 'shambix-growth-console' ); ?></p>
			</div>

			<div id="sgc-ask" class="sgc-ask" hidden>
				<?php
				$ask_purchase = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_purchase_site();
				$ask_topic    = $ask_purchase ? __( 'search & purchases', 'shambix-growth-console' ) : ( class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_content_site() ? __( 'search & readers', 'shambix-growth-console' ) : __( 'search & leads', 'shambix-growth-console' ) );
				?>
				<div class="sgc-ask-h"><strong><?php
				echo esc_html(
					sprintf(
						/* translators: %s: topic phrase, e.g. "search & leads" */
						__( 'Ask AI about your %s', 'shambix-growth-console' ),
						$ask_topic
					)
				);
				?></strong> <span class="sgc-meta"><?php esc_html_e( 'AI can query Search Console, GA4, URL Inspection and read your pages.', 'shambix-growth-console' ); ?></span> <button class="button-link" id="sgc-ask-reset"><?php esc_html_e( 'new conversation', 'shambix-growth-console' ); ?></button></div>
				<div id="sgc-ask-log" class="sgc-ask-log"><?php
				foreach ( isset( $conv['transcript'] ) ? $conv['transcript'] : array() as $m ) {
					echo '<div class="sgc-msg sgc-' . esc_attr( $m['role'] ) . '" data-md="' . esc_attr( $m['text'] ) . '"></div>';
				}
				?></div>
				<form id="sgc-ask-form"><textarea id="sgc-ask-q" rows="2" placeholder="<?php echo esc_attr__( 'e.g. Which WooCommerce queries are closest to page 1, and what should I change on the page?', 'shambix-growth-console' ); ?>"></textarea><button class="button button-primary"><?php esc_html_e( 'Ask', 'shambix-growth-console' ); ?></button></form>
				<div class="sgc-watch">
					<label for="sgc-watch-path"><?php esc_html_e( 'Watch this page', 'shambix-growth-console' ); ?></label>
					<input type="text" id="sgc-watch-path" class="regular-text" placeholder="<?php echo esc_attr__( '/product/example/ or full URL', 'shambix-growth-console' ); ?>" autocomplete="off" />
					<button type="button" class="button" id="sgc-watch-btn"><?php esc_html_e( 'Watch', 'shambix-growth-console' ); ?></button>
					<span id="sgc-watch-msg" class="sgc-meta" aria-live="polite"></span>
					<p class="description"><?php esc_html_e( 'Adds the path to Pages to audit for the next Refresh / AI advice. Does not create a money hub. Ask AI never changes your profile by itself.', 'shambix-growth-console' ); ?></p>
				</div>
			</div>

			<?php if ( $has_data ) : ?>
				<iframe id="sgc-frame" class="sgc-frame" src="<?php echo esc_url( $view ); ?>" title="<?php echo esc_attr__( 'Growth Console dashboard', 'shambix-growth-console' ); ?>"></iframe>
			<?php elseif ( ! $onboarding ) : ?>
				<div class="sgc-empty card">
					<h2><?php esc_html_e( 'No dashboard yet', 'shambix-growth-console' ); ?></h2>
					<p><?php
					echo wp_kses(
						__( 'Click <strong>Refresh data</strong> above for the first pull. It takes a few minutes; keep this tab open.', 'shambix-growth-console' ),
						array( 'strong' => array() )
					);
					?></p>
				</div>
			<?php endif; ?>

			<?php if ( self::local_import_allowed() ) : ?>
			<details class="sgc-import" id="sgc-import">
				<summary><?php esc_html_e( 'Import data (author / local dash)', 'shambix-growth-console' ); ?></summary>
				<?php if ( $schema >= 2 && ! $ready ) : ?>
					<p class="sgc-meta"><?php
					echo wp_kses(
						sprintf(
							/* translators: %s: Profiles admin URL */
							__( 'Import & rebuild needs a <em>ready</em> profile. Finish AI Build / Recheck on <a href="%s">Profiles</a> first.', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
						),
						array(
							'em' => array(),
							'a'  => array( 'href' => true ),
						)
					);
					?></p>
				<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="shamgrco_import"><?php wp_nonce_field( 'shamgrco_import' ); ?>
					<?php if ( $pid ) : ?><input type="hidden" name="profile_id" value="<?php echo esc_attr( $pid ); ?>"><?php endif; ?>
					<p><label>kpi_data_v2.json <input type="file" name="kpi" accept=".json"></label>
					<label>kw_research.json <input type="file" name="kw" accept=".json"></label>
					<label>site_audit.json <input type="file" name="audit" accept=".json"></label>
					<button class="button"><?php esc_html_e( 'Import & rebuild', 'shambix-growth-console' ); ?></button></p>
					<p class="sgc-meta"><?php
					echo wp_kses(
						__( 'Operator only (<code>SHAMGRCO_ALLOW_LOCAL_IMPORT</code>). Customers use Refresh + optional DataForSEO Trends/SERP in Settings.', 'shambix-growth-console' ),
						array( 'code' => array() )
					);
					?></p>
				</form>
				<?php endif; ?>
			</details>
			<?php endif; ?>
			<?php self::brand_footer(); ?>
		</div>
		<?php
	}

	/** Full HTML page for the iframe (isolated from wp-admin CSS). */
	public static function view() {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '', 'shamgrco_view' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		$pid = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::resolve_request_profile() : '';
		$data = SHAMGRCO_Store::get( 'dashboard' );
		if ( ! $data ) {
			wp_die( esc_html__( 'No dashboard data yet.', 'shambix-growth-console' ) );
		}
		// Keep Done GSC impact from last build (view rebuilds plan/changelog without re-running Builder).
		$impact_by_id = array();
		foreach ( array( 'changelog', 'plan' ) as $ik ) {
			foreach ( isset( $data[ $ik ] ) && is_array( $data[ $ik ] ) ? $data[ $ik ] : array() as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) {
					continue;
				}
				$blob = null;
				if ( ! empty( $row['done_impact'] ) && is_array( $row['done_impact'] ) ) {
					$blob = $row['done_impact'];
				} elseif ( ! empty( $row['impact'] ) && is_array( $row['impact'] ) && isset( $row['impact']['verdict'] ) ) {
					// Legacy blobs that stored Insights impact under impact.
					$blob = $row['impact'];
				}
				if ( $blob ) {
					$impact_by_id[ (string) $row['id'] ] = $blob;
				}
			}
		}
		// Plan + AI can change without a data rebuild: always read the latest.
		$raw_plan     = array_values( SHAMGRCO_Profiles::get_plan() );
		$ignored      = SHAMGRCO_Profiles::get_plan_ignored();
		$done         = SHAMGRCO_Profiles::get_plan_done();
		$data['plan'] = SHAMGRCO_Plan_Util::plan_with_user_state( $raw_plan, $done, $ignored );
		foreach ( $data['plan'] as $pi => $prow ) {
			if ( ! is_array( $prow ) || empty( $prow['id'] ) ) {
				continue;
			}
			$tid = (string) $prow['id'];
			if ( isset( $impact_by_id[ $tid ] ) ) {
				$data['plan'][ $pi ]['done_impact'] = $impact_by_id[ $tid ];
			}
		}
		$ai = SHAMGRCO_Profiles::get_ai_report();
		if ( is_array( $ai ) ) {
			$data['ai'] = $ai;
			if ( ! empty( $ai['verdict'] ) ) {
				$data['verdict']     = $ai['verdict'];
				$data['verdict_src'] = sprintf(
					/* translators: 1: AI model name, 2: generated timestamp */
					__( 'AI (%1$s) · %2$s', 'shambix-growth-console' ),
					$ai['model'],
					$ai['generated']
				);
			}
		}
		// Overview "Shipped" is always derived from Action plan Done marks (including Recommended Action Plan panels).
		$data['changelog'] = SHAMGRCO_Profiles::shipped_entries();
		foreach ( $data['changelog'] as $ci => $crow ) {
			if ( ! is_array( $crow ) || empty( $crow['id'] ) ) {
				continue;
			}
			$tid = (string) $crow['id'];
			if ( isset( $impact_by_id[ $tid ] ) ) {
				$data['changelog'][ $ci ]['done_impact'] = $impact_by_id[ $tid ];
			}
		}
		// Soft peer list: inject from model so Profiles edits show without a dashboard rebuild.
		$model_for_view = $pid ? SHAMGRCO_Profiles::read_model( $pid ) : SHAMGRCO_Profiles::read_model();
		$data['peer_sites'] = ( is_array( $model_for_view ) && isset( $model_for_view['peer_sites'] ) )
			? SHAMGRCO_Profiles::sanitize_peer_sites( $model_for_view['peer_sites'] )
			: array();
		if ( class_exists( 'SHAMGRCO_Jobs' ) ) {
			SHAMGRCO_Jobs::sanitize_dashboard_baseline( $data );
		} else {
			unset( $data['baseline'] );
		}
		// Historical referral spam stays in GA; once the spam task is Done/Ignored, hide it from UI numbers.
		SHAMGRCO_Plan_Util::apply_referral_spam_ack( $data, $done, $ignored, $raw_plan );
		$plan_paths = array();
		foreach ( $raw_plan as $t ) {
			if ( is_array( $t ) && ! empty( $t['page'] ) ) {
				$plan_paths[] = (string) $t['page'];
			}
		}
		$pname = '';
		if ( $pid && class_exists( 'SHAMGRCO_Profiles' ) ) {
			$m     = SHAMGRCO_Profiles::read_meta( $pid );
			$pname = ( $m && ! empty( $m['name'] ) ) ? (string) $m['name'] : (string) $pid;
		}
		$sgc = array(
			'ajax'         => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'shamgrco_admin' ),
			'done'         => (object) $done,
			'ignored'      => (object) $ignored,
			'hasKey'       => SHAMGRCO_Settings::ai_ready(),
			'host'         => (string) wp_parse_url( SHAMGRCO_Settings::get( 'site_base' ), PHP_URL_HOST ),
			'siteBase'     => untrailingslashit( SHAMGRCO_Settings::get( 'site_base' ) ),
			'pathEdit'     => (object) SHAMGRCO_Collector::path_edit_map( $plan_paths ),
			'pathStatus'   => (object) SHAMGRCO_Collector::path_status_map( $plan_paths ),
			'seoPlugin'    => class_exists( 'SHAMGRCO_Wizard' ) ? SHAMGRCO_Wizard::seo_plugin() : null,
			'profile_id'   => $pid ? $pid : '',
			'profile_name' => $pname,
			'prefs'        => SHAMGRCO_Settings::prefs(),
			'cloud'        => class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::ui_status() : array( 'connected' => false, 'balance' => null, 'portal' => '', 'error' => '' ),
			'settings'     => admin_url( 'admin.php?page=shamgrco-settings' ),
			'help'         => class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url() : admin_url( 'admin.php?page=shamgrco-help' ),
			'i18n'         => class_exists( 'SHAMGRCO_Dashboard_I18n' ) ? SHAMGRCO_Dashboard_I18n::strings() : array(),
		);
		$theme = in_array( $sgc['prefs']['theme'], array( 'light', 'dark' ), true ) ? $sgc['prefs']['theme'] : 'light';
		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
		$tpl   = file_get_contents( SHAMGRCO_DIR . 'assets/dashboard-template.html' );
		$css_v = @filemtime( SHAMGRCO_DIR . 'assets/dashboard.css' ) ?: SHAMGRCO_VERSION;
		$js_v  = @filemtime( SHAMGRCO_DIR . 'assets/dashboard.js' ) ?: SHAMGRCO_VERSION;
		$thm_v = @filemtime( SHAMGRCO_DIR . 'assets/dashboard-theme.js' ) ?: SHAMGRCO_VERSION;
		$tpl   = str_replace( '__DASH_THEME__', esc_url( SHAMGRCO_URL . 'assets/dashboard-theme.js?ver=' . $thm_v ), $tpl );
		$tpl   = str_replace( '__DASH_CSS__', esc_url( SHAMGRCO_URL . 'assets/dashboard.css?ver=' . $css_v ), $tpl );
		$tpl   = str_replace( '__CHART_JS__', esc_url( SHAMGRCO_URL . 'assets/chart.umd.min.js?ver=4.5.1' ), $tpl );
		$tpl   = str_replace( '__DASH_JS__', esc_url( SHAMGRCO_URL . 'assets/dashboard.js?ver=' . $js_v ), $tpl );
		$sgc['flagBase'] = esc_url( SHAMGRCO_URL . 'assets/flags/4x3/' );
		$tpl   = str_replace( '/*__SHAMGRCO__*/null', wp_json_encode( $sgc, $flags ), $tpl );
		$tpl   = str_replace( '/*__DATA__*/null', wp_json_encode( $data, $flags ), $tpl );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Robots-Tag: noindex' );
		$html_lang = str_replace( '_', '-', determine_locale() );
		echo "<!DOCTYPE html>\n<html lang=\"" . esc_attr( $html_lang ) . "\" data-theme=\"" . esc_attr( $theme ) . "\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"></head><body>\n" . $tpl . "\n</body></html>"; // phpcs:ignore WordPress.Security.EscapeOutput -- template is a static file; data is JSON-hex-encoded.
		exit;
	}

	public static function ajax_plan_toggle() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		SHAMGRCO_Profiles::resolve_request_profile();
		$id    = sanitize_key( wp_unslash( isset( $_POST['id'] ) ? $_POST['id'] : '' ) );
		$state = ! empty( $_POST['done'] ) ? 'done' : 'todo';
		$args  = array();
		if ( 'done' === $state ) {
			if ( isset( $_POST['task'] ) ) {
				$args['task'] = sanitize_textarea_field( wp_unslash( $_POST['task'] ) );
			}
			if ( isset( $_POST['note'] ) ) {
				$args['note'] = sanitize_textarea_field( wp_unslash( $_POST['note'] ) );
			}
		}
		$r = SHAMGRCO_Profiles::set_plan_task_state( $id, $state, $args );
		if ( empty( $r['ok'] ) ) {
			wp_send_json_error( isset( $r['error'] ) ? $r['error'] : 'failed', 400 );
		}
		wp_send_json_success( array(
			'done'      => $r['done'],
			'changelog' => $r['changelog'],
		) );
	}

	public static function ajax_plan_ignore() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		SHAMGRCO_Profiles::resolve_request_profile();
		$id    = sanitize_key( wp_unslash( isset( $_POST['id'] ) ? $_POST['id'] : '' ) );
		$state = ! empty( $_POST['ignored'] ) ? 'ignored' : 'todo';
		$args  = array();
		if ( 'ignored' === $state ) {
			$args['reason'] = sanitize_textarea_field( wp_unslash( isset( $_POST['reason'] ) ? $_POST['reason'] : '' ) );
			if ( isset( $_POST['task'] ) ) {
				$args['task'] = sanitize_textarea_field( wp_unslash( $_POST['task'] ) );
			}
		}
		$r = SHAMGRCO_Profiles::set_plan_task_state( $id, $state, $args );
		if ( empty( $r['ok'] ) ) {
			wp_send_json_error( isset( $r['error'] ) ? $r['error'] : 'failed', 400 );
		}
		wp_send_json_success( array(
			'ignored'   => $r['ignored'],
			'changelog' => $r['changelog'],
		) );
	}

	public static function ajax_ask_reset() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			SHAMGRCO_Profiles::resolve_request_profile();
		}
		SHAMGRCO_Store::delete( 'conv_ask' );
		wp_send_json_success();
	}

	public static function ajax_watch_path() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			wp_send_json_error( __( 'Profiles unavailable.', 'shambix-growth-console' ) );
		}
		SHAMGRCO_Profiles::resolve_request_profile();
		$raw = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
		$r   = SHAMGRCO_Profiles::watch_audit_path( $raw );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message() );
		}
		$msg = ! empty( $r['added'] )
			? sprintf(
				/* translators: %s: URL path */
				__( 'Watching %s. Run Refresh data so audits include it.', 'shambix-growth-console' ),
				$r['path']
			)
			: sprintf(
				/* translators: %s: URL path */
				__( '%s is already on Pages to audit.', 'shambix-growth-console' ),
				$r['path']
			);
		wp_send_json_success(
			array(
				'path'        => $r['path'],
				'added'       => (bool) $r['added'],
				'message'     => $msg,
				'audit_pages' => $r['audit_pages'],
			)
		);
	}

	public static function ajax_dismiss_inventory_drift() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$pid = isset( $_POST['profile_id'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_id'] ) ) : '';
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pid = SHAMGRCO_Profiles::sanitize_id( $pid );
		}
		if ( ! $pid || ! class_exists( 'SHAMGRCO_Wizard' ) || ! SHAMGRCO_Wizard::dismiss_inventory_drift( $pid ) ) {
			wp_send_json_error( 'dismiss_failed' );
		}
		wp_send_json_success();
	}

	public static function ajax_save_pref() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$in = array();
		if ( isset( $_POST['theme'] ) ) {
			$in['theme'] = sanitize_text_field( wp_unslash( $_POST['theme'] ) );
		}
		if ( isset( $_POST['csv_delim'] ) ) {
			$in['csv_delim'] = sanitize_text_field( wp_unslash( $_POST['csv_delim'] ) );
		}
		if ( isset( $_POST['num_format'] ) ) {
			$in['num_format'] = sanitize_text_field( wp_unslash( $_POST['num_format'] ) );
		}
		$prefs = SHAMGRCO_Settings::save_prefs( $in );
		wp_send_json_success( array( 'prefs' => $prefs ) );
	}

	public static function import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		if ( ! self::local_import_allowed() ) {
			wp_die( esc_html__( 'Local import is disabled.', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_import' );
		$pid = '';
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pid = SHAMGRCO_Profiles::resolve_request_profile();
			if ( ! $pid && (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) >= 2 ) {
				set_transient( 'shamgrco_notice_' . get_current_user_id(), __( 'Import needs a profile first (Growth Console → Profiles).', 'shambix-growth-console' ), 60 );
				wp_safe_redirect( admin_url( 'admin.php?page=shamgrco' ) );
				exit;
			}
			if ( (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) >= 2 && $pid && ! SHAMGRCO_Profiles::is_ready( $pid ) ) {
				set_transient( 'shamgrco_notice_' . get_current_user_id(), __( 'Import & rebuild needs a ready profile. Finish AI Build / Recheck first.', 'shambix-growth-console' ), 60 );
				wp_safe_redirect( add_query_arg( 'profile', $pid, admin_url( 'admin.php?page=shamgrco' ) ) );
				exit;
			}
		}
		$map = array( 'kpi' => 'kpi_data', 'kw' => 'kw_research', 'audit' => 'site_audit' );
		$msg = array();
		foreach ( $map as $field => $name ) {
			if ( empty( $_FILES[ $field ]['tmp_name'] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path validated via is_uploaded_file()
			$tmp = wp_unslash( $_FILES[ $field ]['tmp_name'] );
			if ( ! is_uploaded_file( $tmp ) ) {
				continue;
			}
			$j = json_decode( (string) file_get_contents( $tmp ), true );
			$ok = is_array( $j ) && ( 'kpi' !== $field || ! empty( $j['gsc_daily'] ) ) && ( 'kw' !== $field || isset( $j['keywords'] ) ) && ( 'audit' !== $field || isset( $j['pages'] ) );
			if ( ! $ok ) {
				$msg[] = sprintf(
					/* translators: %s: store key name (kpi_data, kw_research, site_audit) */
					__( '%s: not a valid file', 'shambix-growth-console' ),
					$name
				);
				continue;
			}
			if ( 'kw' === $field && empty( $j['trends_generated'] ) ) {
				$td = SHAMGRCO_Collector::kw_trends_date( $j );
				if ( $td ) {
					$j['trends_generated'] = $td;
				}
			}
			if ( 'kw' === $field ) {
				if ( empty( $j['source_fp'] ) ) {
					$j['source_fp'] = SHAMGRCO_Collector::kw_source_fp();
				}
				if ( empty( $j['researched_at'] ) ) {
					$ts = 0;
					if ( ! empty( $j['generated'] ) ) {
						$ts = (int) strtotime( (string) $j['generated'] );
					}
					$j['researched_at'] = $ts ? $ts : time();
				}
			}
			if ( 'kpi' === $field ) {
				$j['site']         = isset( $j['site'] ) ? $j['site'] : SHAMGRCO_Settings::get( 'gsc_site' );
				$j['ga4_property'] = isset( $j['ga4_property'] ) ? $j['ga4_property'] : SHAMGRCO_Settings::get( 'ga4_property' );
			}
			SHAMGRCO_Store::put( $name, $j );
			$msg[] = sprintf(
				/* translators: %s: store key name (kpi_data, kw_research, site_audit) */
				__( '%s: imported', 'shambix-growth-console' ),
				$name
			);
		}
		if ( SHAMGRCO_Store::get( 'kpi_data' ) ) {
			try {
				SHAMGRCO_Jobs::build();
				$msg[] = __( 'dashboard rebuilt', 'shambix-growth-console' );
			} catch ( Throwable $e ) {
				$msg[] = sprintf(
					/* translators: %s: error message */
					__( 'rebuild failed: %s', 'shambix-growth-console' ),
					$e->getMessage()
				);
			}
		}
		set_transient( 'shamgrco_notice_' . get_current_user_id(), implode( ' · ', $msg ), 60 );
		$redir = admin_url( 'admin.php?page=shamgrco' );
		if ( $pid ) {
			$redir = add_query_arg( 'profile', $pid, $redir );
		}
		wp_safe_redirect( $redir );
		exit;
	}
}

add_action( 'admin_notices', function () {
	$n = get_transient( 'shamgrco_notice_' . get_current_user_id() );
	if ( $n ) {
		delete_transient( 'shamgrco_notice_' . get_current_user_id() );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(
			sprintf(
				/* translators: %s: notice message body */
				__( 'Growth Console: %s', 'shambix-growth-console' ),
				$n
			)
		) . '</p></div>';
	}
} );
