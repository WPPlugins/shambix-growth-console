<?php
/** Help page, setup checklist and "what to do next" guidance shown on the dashboard. */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Help {

	public static function url( $anchor = '' ) {
		return admin_url( 'admin.php?page=shamgrco-help' ) . ( $anchor ? '#' . $anchor : '' );
	}

	private static function days( $t ) {
		return $t ? (int) floor( ( time() - $t ) / DAY_IN_SECONDS ) : null;
	}

	/** Current state of everything the user has to set up or keep fresh. */
	public static function status() {
		$test = get_option( 'shamgrco_google_test' );
		$kw   = SHAMGRCO_Store::get( 'kw_research', array() );
		$ai   = SHAMGRCO_Profiles::get_ai_report();
		$pid   = '';
		$ready = false;
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pid   = SHAMGRCO_Profiles::current() ? SHAMGRCO_Profiles::current() : SHAMGRCO_Profiles::default_id();
			$ready = (bool) ( $pid && SHAMGRCO_Profiles::is_ready( $pid ) );
		}
		$google_email = SHAMGRCO_Settings::google_account_email();
		$google_auth  = SHAMGRCO_Settings::google_oauth_connected() || (bool) SHAMGRCO_Settings::google_sa();
		$gsc_saved    = SHAMGRCO_Settings::saved_gsc_site();
		if ( ! $gsc_saved && SHAMGRCO_Settings::google_sa() && ! SHAMGRCO_Settings::google_oauth_connected() ) {
			$gsc_saved = (string) SHAMGRCO_Settings::get( 'gsc_site' );
		}
		$ga4_saved = '';
		$opt_raw   = get_option( SHAMGRCO_Settings::OPT, array() );
		if ( is_array( $opt_raw ) && ! empty( $opt_raw['ga4_property'] ) ) {
			$ga4_saved = (string) $opt_raw['ga4_property'];
		} elseif ( SHAMGRCO_Settings::google_sa() && ! SHAMGRCO_Settings::google_oauth_connected() ) {
			$ga4_saved = (string) SHAMGRCO_Settings::get( 'ga4_property' );
		}
		return array(
			'sa'             => $google_email, // connected identity (OAuth email or hatch client_email)
			'google_auth'    => $google_auth,
			'gsc_site'       => $gsc_saved,
			'ga4'            => $ga4_saved,
			'test'           => is_array( $test ) ? $test : null,
			'claude'         => SHAMGRCO_Settings::ai_ready(),
			'ai_mode'        => SHAMGRCO_Settings::ai_mode(),
			'data_days'      => self::days( SHAMGRCO_Store::mtime( 'kpi_data' ) ),
			'kw_days'        => self::days( class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::kw_researched_ts( $kw ) : SHAMGRCO_Store::mtime( 'kw_research' ) ),
			'kw_count'       => isset( $kw['keywords'] ) ? count( $kw['keywords'] ) : 0,
			'trends'         => SHAMGRCO_Collector::kw_trends_date( $kw ),
			'ai'             => is_array( $ai ) ? $ai['generated'] : null,
			'ai_ts'          => class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::ai_report_ts( $ai ) : ( is_array( $ai ) ? strtotime( $ai['generated'] ) : 0 ),
			'data_ts'        => SHAMGRCO_Store::mtime( 'kpi_data' ),
			'schedule'       => SHAMGRCO_Settings::get( 'schedule' ),
			'next_cron'      => wp_next_scheduled( 'shamgrco_cron_refresh' ),
			'kw_refresh'     => class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::kw_refresh_days() : (int) SHAMGRCO_Settings::get( 'kw_refresh_days' ),
			'kw_enabled'     => (bool) SHAMGRCO_Settings::get( 'kw_enabled' ),
			'profile_id'     => $pid,
			'profile_ready'  => $ready,
			'needs_reauth'   => class_exists( 'SHAMGRCO_Google' ) && SHAMGRCO_Google::needs_reauth(),
		);
	}

	/**
	 * Ordered "do this next" list for the dashboard.
	 * @return array of [level (todo|warn|info), html]
	 */
	public static function next_steps() {
		$s        = self::status();
		$settings = esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) );
		$profiles = esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) );
		$out      = array();
		$settings_g = esc_url( admin_url( 'admin.php?page=shamgrco-settings#sgc-google' ) );
		$no_match   = class_exists( 'SHAMGRCO_Settings' ) && SHAMGRCO_Settings::google_no_matching_gsc();
		$host       = class_exists( 'SHAMGRCO_Google' ) ? SHAMGRCO_Google::expected_host() : '';
		$saved_gsc  = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::saved_gsc_site() : (string) $s['gsc_site'];
		if ( ! empty( $s['needs_reauth'] ) ) {
			$out[] = array(
				'todo',
				sprintf(
					/* translators: %s: Settings URL */
					__( 'Google needs reconnect (token expired or revoked). Open <a href="%s">Settings</a> → Connect with Google.', 'shambix-growth-console' ),
					$settings_g
				),
			);
		} elseif ( ! empty( $s['google_auth'] ) && $no_match ) {
			$out[] = array(
				'todo',
				sprintf(
					/* translators: 1: optional host in code tags, 2: Settings URL */
					__( 'No Search Console property matches this site%1$s. Connect using the account that has access to this website on Google Analytics and Google Search Console. <a href="%2$s">Settings → Google</a> (Disconnect / Refresh properties).', 'shambix-growth-console' ),
					$host ? ' (<code>' . esc_html( $host ) . '</code>)' : '',
					$settings_g
				),
			);
		} elseif ( empty( $s['google_auth'] ) || ! $saved_gsc ) {
			$out[] = array(
				'todo',
				sprintf(
					/* translators: 1: Settings URL, 2: Help URL */
					__( 'Connect Google in <a href="%1$s">Settings</a> (Connect with Google), pick matching Search Console and GA4 properties, then Save. <a href="%2$s">How →</a>', 'shambix-growth-console' ),
					$settings_g,
					esc_url( self::url( 'google' ) )
				),
			);
		} elseif ( ! $s['test'] ) {
			$out[] = array(
				'todo',
				sprintf(
					/* translators: %s: Settings URL */
					__( 'Click <b>Test Google connection</b> in <a href="%s">Settings</a> to confirm Search Console and GA4 access.', 'shambix-growth-console' ),
					$settings_g
				),
			);
		} elseif ( ! $s['test']['gsc_ok'] ) {
			$out[] = array(
				'todo',
				sprintf(
					/* translators: 1: GSC error message, 2: Help URL */
					__( 'The last Google test failed for Search Console (%1$s). <a href="%2$s">Fix →</a>', 'shambix-growth-console' ),
					esc_html( $s['test']['gsc'] ),
					esc_url( self::url( 'troubleshooting' ) )
				),
			);
		}
		if ( ! empty( $s['google_auth'] ) && ! $no_match && ! $s['ga4'] ) {
			$out[] = array(
				'warn',
				sprintf(
					/* translators: %s: Settings URL */
					__( 'No GA4 property: Tracking, Funnels, Sources, and outcome counts stay empty. Pick one in <a href="%s">Settings</a>.', 'shambix-growth-console' ),
					$settings_g
				),
			);
		}
		if ( ! $s['claude'] ) {
			$out[] = array(
				'todo',
				sprintf(
					/* translators: 1: Settings URL, 2: Help URL */
					__( 'Add a Growth Cloud API key in <a href="%1$s">Settings</a>, required to profile the site before Refresh. <a href="%2$s">How →</a>', 'shambix-growth-console' ),
					$settings,
					esc_url( self::url( 'claude' ) )
				),
			);
		}
		if ( empty( $s['profile_ready'] ) ) {
			if ( empty( $s['profile_id'] ) ) {
				$out[] = array(
					'todo',
					sprintf(
						/* translators: %s: Profiles URL */
						__( 'No profile yet. Open <a href="%s">Profiles</a> (or the Dashboard wizard) and run <b>Build with AI</b> until status is ready.', 'shambix-growth-console' ),
						$profiles
					),
				);
			} else {
				$edit = esc_url( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $s['profile_id'] ) ) );
				$out[] = array(
					'todo',
					sprintf(
						/* translators: 1: profile id, 2: Profiles edit URL */
						__( 'Profile <code>%1$s</code> is not ready. Open <a href="%2$s">Profiles</a> and run <b>Build with AI</b> (or Recheck) until status is ready.', 'shambix-growth-console' ),
						esc_html( $s['profile_id'] ),
						$edit
					),
				);
			}
		}
		if ( $s['google_auth'] && ! empty( $s['profile_ready'] ) && null === $s['data_days'] ) {
			$out[] = array( 'todo', __( 'Click <b>Refresh data</b> (top right) for the first pull. It takes a few minutes; keep this tab open.', 'shambix-growth-console' ) );
		} elseif ( null !== $s['data_days'] && $s['data_days'] >= 7 ) {
			$out[] = array(
				'warn',
				sprintf(
					/* translators: 1: number of days, 2: extra sentence (schedule tip or Help link) */
					__( 'Data is %1$d days old. Click <b>Refresh data</b>%2$s', 'shambix-growth-console' ),
					$s['data_days'],
					( 'off' === $s['schedule'] )
						? __( ', or turn on the weekly automatic refresh in Settings.', 'shambix-growth-console' )
						: sprintf(
							/* translators: %s: Help URL for automatic refresh */
							__( '. The automatic refresh may not be firing: see <a href="%s">Help → Automatic refresh</a>.', 'shambix-growth-console' ),
							esc_url( self::url( 'schedule' ) )
						)
				),
			);
		}
		if ( $s['claude'] && ! empty( $s['profile_ready'] ) && $s['data_ts'] && ( ! $s['ai_ts'] || $s['ai_ts'] < $s['data_ts'] - HOUR_IN_SECONDS ) ) {
			$out[] = array(
				'todo',
				$s['ai']
					? sprintf(
						/* translators: %s: AI report generated date */
						__( 'The data is newer than the AI report (%s). Click <b>Regenerate AI advice</b>.', 'shambix-growth-console' ),
						esc_html( $s['ai'] )
					)
					: __( 'Click <b>Regenerate AI advice</b> to get the first AI report.', 'shambix-growth-console' ),
			);
		}
		if ( ! empty( $s['profile_ready'] ) && ! empty( $s['profile_id'] ) && class_exists( 'SHAMGRCO_Wizard' ) ) {
			$drift = SHAMGRCO_Wizard::inventory_drift( $s['profile_id'] );
			if ( ! empty( $drift['drift'] ) ) {
				$edit = esc_url( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $s['profile_id'] ) ) );
				$out[] = array(
					'warn',
					sprintf(
						/* translators: %s: Profiles edit URL */
						__( 'New published or scheduled content since the last AI profile. The Dashboard notice lists titles and URLs; you can dismiss it until the next publish. Run <b>AI Recheck</b> on <a href="%s">Profiles</a> when hubs or audit paths should follow the new pages. Body edits alone do not need Recheck (Regenerate AI advice covers those).', 'shambix-growth-console' ),
						$edit
					),
				);
			}
		}
		if ( $s['data_ts'] && ! $s['trends'] ) {
			$dfs = class_exists( 'SHAMGRCO_Trends' ) && SHAMGRCO_Trends::configured();
			$out[] = array(
				'info',
				$dfs
					? sprintf(
						/* translators: %s: Help URL */
						__( 'DataForSEO is configured but no Trends data yet, run <b>Refresh data</b> (with keyword research) to enrich. <a href="%s">How →</a>', 'shambix-growth-console' ),
						esc_url( self::url( 'trends' ) )
					)
					: sprintf(
						/* translators: %s: Help URL */
						__( 'DataForSEO is <b>optional</b>. Keyword opportunities already work from autocomplete + Search Console. Add it in Settings for Trend idx and/or a weekly SERP panel. <a href="%s">Add later →</a>', 'shambix-growth-console' ),
						esc_url( self::url( 'trends' ) )
					),
			);
		} elseif ( $s['trends'] && strtotime( $s['trends'] ) < time() - 90 * DAY_IN_SECONDS ) {
			$out[] = array(
				'info',
				sprintf(
					/* translators: 1: Trends date, 2: Help URL */
					__( 'Google Trends data is from %1$s. Refresh every 1–3 months if you use it. <a href="%2$s">How →</a>', 'shambix-growth-console' ),
					esc_html( $s['trends'] ),
					esc_url( self::url( 'trends' ) )
				),
			);
		}
		if ( 'off' === $s['schedule'] && $s['data_ts'] && $s['google_auth'] ) {
			$out[] = array(
				'info',
				sprintf(
					/* translators: %s: Settings URL */
					__( 'Tip: set <b>Automatic refresh → Weekly</b> in <a href="%s">Settings</a> so Monday starts with fresh data and advice.', 'shambix-growth-console' ),
					$settings
				),
			);
		}
		if ( ! $out ) {
			$out[] = array(
				'ok',
				sprintf(
					/* translators: %s: Help URL for weekly routine */
					__( 'All set. Read Overview (Where things stand + Recommended Action Plan), then work the Action plan and mark tasks <b>Done</b> as you ship them, Overview → Shipped updates automatically. <a href="%s">Weekly routine →</a>', 'shambix-growth-console' ),
					esc_url( self::url( 'routine' ) )
				),
			);
		}
		return $out;
	}

	/**
	 * Fingerprint for Tips & Issues unseen tracking (stable across markup tweaks of whitespace).
	 *
	 * @param array $step array( level, html )
	 * @return string
	 */
	public static function next_step_id( $step ) {
		$lv  = isset( $step[0] ) ? (string) $step[0] : '';
		$txt = isset( $step[1] ) ? wp_strip_all_tags( (string) $step[1] ) : '';
		$txt = preg_replace( '/\s+/', ' ', trim( $txt ) );
		return substr( md5( $lv . '|' . $txt ), 0, 12 );
	}

	private static function check( $ok, $label, $detail = '', $level = null ) {
		$lv = $level ? $level : ( $ok ? 'ok' : 'todo' );
		$ic = array( 'ok' => '✓', 'todo' => '✗', 'warn' => '!', 'info' => '•' );
		$html = '<li class="sgc-chk sgc-' . esc_attr( $lv ) . '"><span class="sgc-ic">' . esc_html( $ic[ $lv ] ) . '</span><span><b>' . esc_html( $label ) . '</b>';
		if ( $detail ) {
			$html .= ' <span class="sgc-meta">' . esc_html( $detail ) . '</span>';
		}
		$html .= '</span></li>';
		return $html;
	}

	/** Allowed HTML for setup-status list rows from check(). */
	private static function check_allowed_html() {
		return array(
			'li'   => array( 'class' => true ),
			'span' => array( 'class' => true ),
			'b'    => array(),
		);
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			SHAMGRCO_Profiles::resolve_request_profile();
		}
		$s        = self::status();
		$settings = esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) );
		$dash     = esc_url( admin_url( 'admin.php?page=shamgrco' ) );
		$cron     = 'wget -q -O /dev/null "' . site_url( 'wp-cron.php' ) . '"';
		$google_mail = $s['sa'] ? $s['sa'] : 'you@example.com';
		$t        = $s['test'];
			?>
		<div class="wrap shamgrco-help">
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_header(); } ?>
			<h1><?php esc_html_e( 'Growth Console · Help', 'shambix-growth-console' ); ?></h1>
			<?php if ( class_exists( 'SHAMGRCO_Settings' ) ) { settings_errors( SHAMGRCO_Settings::OPT ); } ?>
			<nav class="sgc-toc">
				<a href="#overview"><?php esc_html_e( 'Overview', 'shambix-growth-console' ); ?></a>
				<a href="#status"><?php esc_html_e( 'Setup status', 'shambix-growth-console' ); ?></a>
				<a href="#routine"><?php esc_html_e( 'Weekly routine', 'shambix-growth-console' ); ?></a>
				<a href="#buttons"><?php esc_html_e( 'Buttons', 'shambix-growth-console' ); ?></a>
				<a href="#tabs"><?php esc_html_e( 'Dashboard tabs', 'shambix-growth-console' ); ?></a>
				<a href="#google"><?php esc_html_e( 'Google setup', 'shambix-growth-console' ); ?></a>
				<a href="#claude"><?php esc_html_e( 'Growth Cloud / AI', 'shambix-growth-console' ); ?></a>
				<a href="#credits"><?php esc_html_e( 'Credits & prices', 'shambix-growth-console' ); ?></a>
				<a href="#trends"><?php esc_html_e( 'Google Trends & SERP', 'shambix-growth-console' ); ?></a>
				<a href="#schedule"><?php esc_html_e( 'Automatic refresh', 'shambix-growth-console' ); ?></a>
				<a href="#settings"><?php esc_html_e( 'Settings & Profiles', 'shambix-growth-console' ); ?></a>
				<a href="#logs"><?php esc_html_e( 'Logs', 'shambix-growth-console' ); ?></a>
				<a href="#compatible"><?php esc_html_e( 'Compatible with', 'shambix-growth-console' ); ?></a>
				<a href="#troubleshooting"><?php esc_html_e( 'Troubleshooting', 'shambix-growth-console' ); ?></a>
				<a href="#data"><?php esc_html_e( 'Data & privacy', 'shambix-growth-console' ); ?></a>
			</nav>

			<section id="overview" class="sgc-card">
				<h2><?php esc_html_e( 'Overview', 'shambix-growth-console' ); ?></h2>
				<p><?php esc_html_e( 'Short walkthrough of what Growth Console does (Search Console + GA4, dashboards, AI advice).', 'shambix-growth-console' ); ?></p>
				<div class="sgc-video-embed">
					<iframe
						src="https://www.youtube-nocookie.com/embed/Vj9ejDnz504?rel=0&amp;modestbranding=1&amp;iv_load_policy=3"
						title="<?php echo esc_attr__( 'Shambix Growth Console overview', 'shambix-growth-console' ); ?>"
						allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
						referrerpolicy="strict-origin-when-cross-origin"
						allowfullscreen
						loading="lazy"></iframe>
				</div>
				<p class="description"><?php
					echo wp_kses(
						sprintf(
							/* translators: 1: YouTube URL, 2: Growth Cloud portal URL */
							__( '<a href="%1$s" target="_blank" rel="noopener">Open on YouTube</a> · Product home: <a href="%2$s" target="_blank" rel="noopener">growthcloud.shambix.com/app</a>', 'shambix-growth-console' ),
							esc_url( 'https://youtu.be/Vj9ejDnz504' ),
							esc_url( 'https://growthcloud.shambix.com/app' )
						),
						array(
							'a' => array(
								'href'   => true,
								'target' => true,
								'rel'    => true,
							),
						)
					);
				?></p>
			</section>

			<section id="status" class="sgc-card">
				<h2><?php esc_html_e( '1. Setup status', 'shambix-growth-console' ); ?></h2>
				<p><?php echo wp_kses_post( __( 'Fresh install: follow the Dashboard <b>Get started</b> wizard (Google → Growth Cloud key → Build profile → Refresh). Checks below show what is done on this site.', 'shambix-growth-console' ) ); ?></p>
				<ul class="sgc-checks">
					<?php
					$chk = '';
					$chk .= self::check( ! empty( $s['google_auth'] ), __( 'Google connected', 'shambix-growth-console' ), $s['sa'] ? (string) $s['sa'] : __( 'Settings → Connect with Google', 'shambix-growth-console' ) );
					$chk .= self::check( (bool) $s['gsc_site'], __( 'Search Console property', 'shambix-growth-console' ), $s['gsc_site'] ? (string) $s['gsc_site'] : __( 'Settings → Search Console property', 'shambix-growth-console' ) );
					$chk .= self::check( (bool) $s['ga4'], __( 'GA4 property', 'shambix-growth-console' ), $s['ga4'] ? (string) $s['ga4'] : __( 'optional but needed for leads / purchases and Tracking', 'shambix-growth-console' ), $s['ga4'] ? 'ok' : 'warn' );
					$chk .= self::check( $t && $t['gsc_ok'] && ( $t['ga4_ok'] || ! $s['ga4'] ), __( 'Google connection tested', 'shambix-growth-console' ), $t ? sprintf(
						/* translators: 1: GSC result, 2: GA4 result, 3: human time diff */
						__( 'GSC: %1$s · GA4: %2$s · %3$s ago', 'shambix-growth-console' ),
						(string) $t['gsc'],
						(string) $t['ga4'],
						human_time_diff( $t['time'] )
					) : __( 'Settings → Test Google connection', 'shambix-growth-console' ), $t ? null : 'todo' );
					if ( ! empty( $s['needs_reauth'] ) ) {
						$chk .= self::check( false, __( 'Google reconnect required', 'shambix-growth-console' ), __( 'Settings → Connect with Google again', 'shambix-growth-console' ), 'todo' );
					}
					$chk .= self::check( $s['claude'], __( 'AI ready', 'shambix-growth-console' ), $s['claude'] ? __( 'Configured', 'shambix-growth-console' ) : __( 'Settings → Growth Cloud API key (required to profile before Refresh)', 'shambix-growth-console' ), $s['claude'] ? 'ok' : 'todo' );
					$chk .= self::check( ! empty( $s['profile_ready'] ), __( 'Profile ready', 'shambix-growth-console' ), $s['profile_ready'] ? (string) $s['profile_id'] : ( empty( $s['profile_id'] ) ? __( 'No profile yet · Profiles → Build with AI', 'shambix-growth-console' ) : __( 'Profiles → Build / Recheck with AI', 'shambix-growth-console' ) ), $s['profile_ready'] ? 'ok' : 'todo' );
					$chk .= self::check( null !== $s['data_days'] && $s['data_days'] < 8, __( 'Search data pulled', 'shambix-growth-console' ), null === $s['data_days'] ? __( 'never: Dashboard → Refresh data (after profile is ready)', 'shambix-growth-console' ) : sprintf(
						/* translators: %d: number of days */
						_n( '%d day ago', '%d day(s) ago', (int) $s['data_days'], 'shambix-growth-console' ),
						(int) $s['data_days']
					), null === $s['data_days'] ? 'todo' : ( $s['data_days'] < 8 ? 'ok' : 'warn' ) );
					$kw_detail = '';
					if ( $s['kw_count'] ) {
						$kw_detail = sprintf(
							/* translators: 1: keyword count, 2: age in days, 3: refresh note */
							__( '%1$d keywords, %2$d day(s) old%3$s', 'shambix-growth-console' ),
							(int) $s['kw_count'],
							(int) $s['kw_days'],
							empty( $s['kw_enabled'] )
								? __( ' (autocomplete off, GSC rematch only)', 'shambix-growth-console' )
								: sprintf(
									/* translators: %d: refresh interval in days */
									__( ' (auto-refreshed every %d days)', 'shambix-growth-console' ),
									(int) $s['kw_refresh']
								)
						);
					} else {
						$kw_detail = __( 'runs with the first Refresh data', 'shambix-growth-console' );
					}
					$chk .= self::check( $s['kw_count'] > 0, __( 'Keyword research', 'shambix-growth-console' ), $kw_detail, $s['kw_count'] ? 'ok' : 'todo' );
					$chk .= self::check( (bool) $s['trends'], __( 'Google Trends data', 'shambix-growth-console' ), $s['trends'] ? sprintf(
						/* translators: %s: Trends date */
						__( 'from %s', 'shambix-growth-console' ),
						(string) $s['trends']
					) : __( 'optional, not required for the dashboard', 'shambix-growth-console' ), $s['trends'] ? 'ok' : 'info' );
					$chk .= self::check( (bool) $s['ai'], __( 'AI report', 'shambix-growth-console' ), $s['ai'] ? (string) $s['ai'] : __( 'Dashboard → Regenerate AI advice', 'shambix-growth-console' ), $s['ai'] ? 'ok' : ( $s['claude'] ? 'todo' : 'info' ) );
					$sched_detail = ( 'off' === $s['schedule'] )
						? __( 'off (Settings → Refresh)', 'shambix-growth-console' )
						: ( $s['schedule'] . ( $s['next_cron'] ? sprintf(
							/* translators: %s: next run datetime */
							__( ', next run %s', 'shambix-growth-console' ),
							wp_date( 'D j M H:i', $s['next_cron'] )
						) : '' ) );
					$chk .= self::check( 'off' !== $s['schedule'], __( 'Automatic refresh', 'shambix-growth-console' ), $sched_detail, 'off' === $s['schedule'] ? 'info' : 'ok' );
					echo wp_kses( $chk, self::check_allowed_html() );
					?>
				</ul>
				<p><a class="button button-primary" href="<?php echo esc_url( $dash ); ?>"><?php esc_html_e( 'Open the dashboard', 'shambix-growth-console' ); ?></a> <a class="button" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Settings', 'shambix-growth-console' ); ?></a></p>
			</section>

			<section id="routine" class="sgc-card">
				<h2><?php esc_html_e( '2. What to do, and when', 'shambix-growth-console' ); ?></h2>
				<table class="widefat striped sgc-when"><thead><tr><th><?php esc_html_e( 'When', 'shambix-growth-console' ); ?></th><th><?php esc_html_e( 'What', 'shambix-growth-console' ); ?></th><th><?php esc_html_e( 'Where', 'shambix-growth-console' ); ?></th></tr></thead><tbody>
					<tr><td><?php esc_html_e( 'Once', 'shambix-growth-console' ); ?></td><td><?php echo wp_kses_post( __( 'Connect Google + Growth Cloud, build a profile until it is <em>ready</em>, then <b>Refresh data</b> (optionally with <b>+ AI</b>).', 'shambix-growth-console' ) ); ?></td><td><?php esc_html_e( 'Settings → Profiles → Dashboard', 'shambix-growth-console' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Weekly', 'shambix-growth-console' ); ?></td><td><?php echo wp_kses_post( __( '<b>Refresh data</b> with <b>+ AI</b> for a fresh plan, or leave + AI off for numbers only. Read Overview and pick tasks from the Action plan.', 'shambix-growth-console' ) ); ?></td><td><?php esc_html_e( 'Dashboard', 'shambix-growth-console' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'During the week', 'shambix-growth-console' ); ?></td><td><?php echo wp_kses_post( __( 'Mark tasks <b>Done</b> as you ship them (optional note for you and the next AI run), or <b>Ignore</b> items you will not do (AI remembers).', 'shambix-growth-console' ) ); ?></td><td><?php esc_html_e( 'Dashboard', 'shambix-growth-console' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'After a big site change', 'shambix-growth-console' ); ?></td><td><?php echo wp_kses_post( __( 'Add a chart milestone and set <b>Change to evaluate</b>. Give it 4–8 weeks before judging results.', 'shambix-growth-console' ) ); ?></td><td><?php esc_html_e( 'Profiles → Edit', 'shambix-growth-console' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Any time', 'shambix-growth-console' ); ?></td><td><?php echo wp_kses_post( __( 'Use <b>Ask AI</b> for questions about your data.', 'shambix-growth-console' ) ); ?></td><td><?php esc_html_e( 'Dashboard → Ask AI', 'shambix-growth-console' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'New money pages', 'shambix-growth-console' ); ?></td><td><?php echo wp_kses_post( __( 'Update hubs / pages to audit, run AI Recheck, then Refresh with <b>+ keywords</b>.', 'shambix-growth-console' ) ); ?></td><td><?php esc_html_e( 'Profiles → Edit', 'shambix-growth-console' ); ?></td></tr>
				</tbody></table>
			</section>

			<section id="buttons" class="sgc-card">
				<h2><?php esc_html_e( '3. The buttons', 'shambix-growth-console' ); ?></h2>
				<p><?php echo wp_kses_post( __( 'Default weekly pass: <b>Refresh data</b> with <b>+ AI</b>. Untick + AI when you only want fresh numbers.', 'shambix-growth-console' ) ); ?></p>
				<dl class="sgc-dl">
					<dt><?php esc_html_e( 'Refresh data', 'shambix-growth-console' ); ?></dt><dd><?php echo wp_kses_post( __( 'Needs a <b>ready</b> profile. Pulls Search Console and GA4, discovers GA4 outcome event names into Settings, audits your pages, updates keywords, and rebuilds the dashboard. Keep the tab open; it resumes if you reload.', 'shambix-growth-console' ) ); ?></dd>
					<dt><?php esc_html_e( '+ AI', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Runs AI advice after Refresh (uses credits). Leave on for the weekly plan; untick for numbers only.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( '+ keywords', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Forces a full keyword research run (slower). Use after changing hubs or seeds; leave unticked otherwise.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Regenerate AI advice', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Rewrites Overview and the Action plan from existing data. Refresh first if numbers are old.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Ask AI', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Chat about your data. Does not change your profile. You can pin a page to watch, then Refresh.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Progress bar', 'shambix-growth-console' ); ?></dt><dd><?php echo wp_kses_post( __( '<em>log</em> shows steps; <em>cancel</em> stops a stuck job. AI may pause to ask a clarifying question before continuing.', 'shambix-growth-console' ) ); ?></dd>
				</dl>
			</section>

			<section id="tabs" class="sgc-card">
				<h2><?php esc_html_e( '4. The dashboard tabs', 'shambix-growth-console' ); ?></h2>
				<dl class="sgc-dl">
					<dt><?php esc_html_e( 'Overview', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'KPIs, AI summary, the top three open tasks, weekly charts with numbered site-change markers, and what you shipped.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Funnels', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Organic search stage funnel (impressions → clicks → visits → organic outcomes; Overview Tracked leads counts all channels), monthly Search Console trend, then on-site path flow, likely abandon pages, and pages closest to conversion from all channels. Dead GA paths stay on Tracking health.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Search queries', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Buyer-intent queries where you already rank near page 1, plus rising queries.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Service pages / Product pages', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Your money pages: index status, impressions, top queries, and on-page issues.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Keyword opportunities', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Keyword ideas scored for demand and fit with your money pages. Filter and export as needed.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Content', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Pages Google showed recently, with flags for hobbyist traffic that rarely converts.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Sources', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Where visitors come from: channels, top sources, countries, devices, and visits referred from AI tools such as ChatGPT or Perplexity (referral attribution, not whether the tools cite your pages). Monthly search trend lives on Funnels.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Tracking health', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'GA4 events (90 days), referral spam, dead GA paths (404s / probes) with CSV export, sitemaps, and a tracking checklist with plain-language checks (click vs session ratio, outcomes, spam, Direct share, and similar). Outcome rows (page + day) support − for KPI test exclusions; count shows raw (−excluded) · net. Outcome names come from Settings (discovered on Refresh). Custom marks non-standard GA4 event names. Overview updates after save.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Action plan', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'The full task list by priority. View or Edit icons open the live page or WordPress editor (posts, pages, and categories when editable). With an SEO plugin active, content tasks also show a reminder chip. Mark Done (optional note) or Ignore; export or print when you want.', 'shambix-growth-console' ); ?></dd>
				</dl>
			</section>

			<section id="google" class="sgc-card">
				<h2><?php esc_html_e( '5. Google setup (Search Console + GA4)', 'shambix-growth-console' ); ?></h2>
				<p><?php esc_html_e( 'Connect once. Refresh and automatic updates keep working for every admin without staying signed in.', 'shambix-growth-console' ); ?></p>
				<ol>
					<li><?php echo wp_kses_post( __( '<b>Connect with Google</b> from the wizard or Settings. Use an account that already sees this site in Search Console and GA4.', 'shambix-growth-console' ) ); ?></li>
					<li><?php esc_html_e( 'Approve read-only access when Google asks.', 'shambix-growth-console' ); ?></li>
					<li><?php
						printf(
							/* translators: %s: expected site host */
							wp_kses_post( __( 'Pick properties that match this site (<code>%s</code>). Use <b>Refresh properties</b> if a new property does not appear yet.', 'shambix-growth-console' ) ),
							esc_html( class_exists( 'SHAMGRCO_Google' ) ? SHAMGRCO_Google::expected_host() : '' )
						);
					?></li>
					<li><?php echo wp_kses_post( __( 'Click <b>Test Google connection</b>. If it fails, confirm that account can open the same property in Search Console / GA4.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( 'After Refresh, edit <b>GA4 lead events</b> / <b>GA4 purchase events</b> in Settings if you need to add or remove outcome names (remove suppresses rediscovery).', 'shambix-growth-console' ) ); ?></li>
				</ol>
				<p><?php
					printf(
						/* translators: %s: connected Google account email */
						wp_kses_post( __( 'Connected as: <code>%s</code>. Use <b>Disconnect</b> in Settings to clear it.', 'shambix-growth-console' ) ),
						esc_html( $google_mail )
					);
				?></p>
			</section>

			<section id="claude" class="sgc-card">
				<h2><?php esc_html_e( '6. Growth Cloud / AI setup', 'shambix-growth-console' ); ?></h2>
				<p><?php
					printf(
						/* translators: 1: portal URL, 2: support email */
						wp_kses_post( __( 'AI runs through <a href="%1$s" target="_blank" rel="noopener">Growth Cloud</a>. Register your site, get an API key, and buy credits only there. Keys or credits from anywhere else are not valid. Report fakes to <a href="mailto:%2$s">%2$s</a>.', 'shambix-growth-console' ) ),
						esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com' ),
						'info@shambix.com'
					);
				?></p>
				<ol>
					<li><?php
						printf(
							/* translators: %s: Growth Cloud portal URL */
							wp_kses_post( __( 'In the <a href="%s" target="_blank" rel="noopener">portal</a>, add this site, copy the API key, and buy a credit pack if you need AI.', 'shambix-growth-console' ) ),
							esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com' )
						);
					?></li>
					<li><?php echo wp_kses_post( __( 'Settings → Growth Cloud: paste the key, Save, then <b>Test Cloud connection</b>.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( 'Profiles → <b>Build with AI</b> (or Recheck) until status is <em>ready</em>. AI may ask clarifying questions along the way.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( 'Dashboard → <b>Refresh data</b> (tick <b>+ AI</b> for the first advice report).', 'shambix-growth-console' ) ); ?></li>
				</ol>
				<p><?php echo wp_kses_post( __( 'Refresh, Ask, Regenerate, and automatic refresh all need a <em>ready</em> profile. After big site changes, run AI Recheck. See <a href="#credits">Credits &amp; prices</a> for packs and typical usage.', 'shambix-growth-console' ) ); ?></p>
				<p><?php echo wp_kses_post( __( 'If AI stops mid-run: completed work is already charged. Advice may show as incomplete until you Regenerate. Profiling does not become ready until Build/Recheck finishes. Check the Dashboard log or <a href="#troubleshooting">Troubleshooting</a>.', 'shambix-growth-console' ) ); ?></p>
			</section>

			<section id="credits" class="sgc-card">
				<h2><?php esc_html_e( '6b. Credits & prices', 'shambix-growth-console' ); ?></h2>
				<p><?php echo wp_kses_post( __( 'Credits power AI only (profile, advice, Ask). Refresh without <b>+ AI</b> does not use them.', 'shambix-growth-console' ) ); ?></p>
				<table class="widefat striped sgc-when"><thead><tr><th><?php esc_html_e( 'Pack', 'shambix-growth-console' ); ?></th><th><?php esc_html_e( 'Credits', 'shambix-growth-console' ); ?></th><th><?php esc_html_e( 'Price', 'shambix-growth-console' ); ?></th><th><?php esc_html_e( 'Per credit', 'shambix-growth-console' ); ?></th></tr></thead><tbody>
					<tr><td><?php esc_html_e( 'Small', 'shambix-growth-console' ); ?></td><td>100</td><td><b>€5</b></td><td>€0.05</td></tr>
					<tr><td><?php esc_html_e( 'Mid', 'shambix-growth-console' ); ?></td><td>500</td><td><b>€15</b></td><td><?php echo esc_html( sprintf( /* translators: %s: per-credit price */ __( '%s (40%% discount)', 'shambix-growth-console' ), '€0.03' ) ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Large', 'shambix-growth-console' ); ?></td><td>1000</td><td><b>€25</b></td><td><?php echo esc_html( sprintf( /* translators: %s: per-credit price */ __( '%s (50%% discount)', 'shambix-growth-console' ), '€0.025' ) ); ?></td></tr>
				</tbody></table>
				<p class="description"><?php esc_html_e( 'Per-credit discounts are vs the Small pack. Prices may change so we can keep using the best models at the lowest price. EUR for now.', 'shambix-growth-console' ); ?></p>
				<p><?php esc_html_e( 'A full analysis uses many credits because the AI may read several pages and write a long plan.', 'shambix-growth-console' ); ?></p>
				<p><?php esc_html_e( 'With fewer than 100 credits, we warn you before an AI analysis or a profile build or recheck. If your credits run out halfway, the run stops and the credits already used are not refunded, because the AI has already done that work. Adding credits first avoids that.', 'shambix-growth-console' ); ?></p>
				<p><b><?php esc_html_e( 'Typical use (medium site):', 'shambix-growth-console' ); ?></b></p>
				<ul class="ul-disc">
					<li><?php echo wp_kses_post( __( '<b>First profile:</b> about 40–120 credits once.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>One advice run:</b> about 50–90 credits.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>Ask AI:</b> usually a few to a few dozen credits.', 'shambix-growth-console' ) ); ?></li>
				</ul>
				<p><b><?php esc_html_e( 'Buying guide:', 'shambix-growth-console' ); ?></b></p>
				<ul class="ul-disc">
					<li><?php echo wp_kses_post( __( '<b>100:</b> profile and a first try of advice on a smaller site.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>500:</b> profile plus roughly 4–9 advice runs.', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>1000:</b> profile plus roughly 10–19 advice runs.', 'shambix-growth-console' ) ); ?></li>
				</ul>
				<p><?php
					printf(
						/* translators: %s: official Growth Cloud portal URL */
						wp_kses_post( __( 'Credits are prepaid and non-refundable. You can move them between your sites. Buy only at the <a href="%s" target="_blank" rel="noopener">official portal</a>.', 'shambix-growth-console' ) ),
						esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : 'https://growthcloud.shambix.com' )
					);
				?></p>
			</section>

			<section id="trends" class="sgc-card">
				<h2><?php esc_html_e( '7. Google Trends & SERP (optional)', 'shambix-growth-console' ); ?></h2>
				<p><?php echo wp_kses_post( __( '<b>Not required.</b> Everything works without it. Trends adds a relative interest column on Keyword opportunities. The same login also powers an optional SERP panel (who Google showed for a few of your close searches).', 'shambix-growth-console' ) ); ?></p>
				<p><?php
				echo wp_kses(
					sprintf(
						/* translators: %s: DataForSEO signup URL */
						__( 'To enable: Settings → Google Trends & SERP → paste your <a href="%s" target="_blank" rel="noopener">DataForSEO</a> login and API password. Billed by DataForSEO, not Growth Cloud credits.', 'shambix-growth-console' ),
						esc_url( class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::dataforseo_plan_url() : 'https://try.dataforseo.com/02y0kwtbqt87' )
					),
					array(
						'a' => array(
							'href'   => true,
							'target' => true,
							'rel'    => true,
						),
					)
				);
				?></p>
				<p><?php
				esc_html_e( 'Status:', 'shambix-growth-console' );
				echo ' ';
				$dfs = class_exists( 'SHAMGRCO_Trends' ) && SHAMGRCO_Trends::configured();
				if ( $s['trends'] ) {
					echo '<b>' . esc_html( sprintf(
						/* translators: %s: Trends date */
						__( 'Trends data from %s', 'shambix-growth-console' ),
						$s['trends']
					) ) . '</b>';
				} elseif ( $dfs ) {
					echo '<b>' . esc_html__( 'DataForSEO configured', 'shambix-growth-console' ) . '</b>' . esc_html__( ', run Refresh to enrich keywords', 'shambix-growth-console' );
				} else {
					echo '<b>' . esc_html__( 'not configured (optional)', 'shambix-growth-console' ) . '</b>';
				}
				?>.</p>
			</section>

			<section id="schedule" class="sgc-card">
				<h2><?php esc_html_e( '8. Automatic refresh', 'shambix-growth-console' ); ?></h2>
				<p><?php echo wp_kses_post( __( 'Settings → Refresh: choose <em>Weekly</em> or <em>Daily</em>, optionally with AI. Needs a <em>ready</em> default profile.', 'shambix-growth-console' ) ); ?></p>
				<p><?php echo wp_kses_post( __( 'WordPress WP-Cron runs when someone visits the site or opens wp-admin. If the due time was missed, Growth Console starts a catch-up when an admin next opens wp-admin.', 'shambix-growth-console' ) ); ?></p>
				<p><?php echo wp_kses_post( __( 'A real server cron that hits <code>wp-cron.php</code> is optional (last resort for fully unattended sites). Example:', 'shambix-growth-console' ) ); ?></p>
				<p><code class="sgc-code"><?php echo esc_html( $cron ); ?></code></p>
				<p><b><?php
					esc_html_e( 'Current state:', 'shambix-growth-console' );
					echo ' ';
					if ( 'off' === $s['schedule'] ) {
						esc_html_e( 'off', 'shambix-growth-console' );
					} else {
						echo esc_html( $s['schedule'] . ( $s['next_cron']
							? sprintf(
								/* translators: %s: next run datetime */
								__( ', next run %s', 'shambix-growth-console' ),
								wp_date( 'D j M H:i', $s['next_cron'] )
							)
							: __( ', not scheduled yet: re-save Settings', 'shambix-growth-console' ) ) );
					}
					if ( class_exists( 'SHAMGRCO_Jobs' ) && SHAMGRCO_Jobs::wp_cron_disabled() ) {
						echo ' · ' . esc_html__( 'WP-Cron disabled in wp-config', 'shambix-growth-console' );
					}
				?></b>.</p>
			</section>

			<section id="settings" class="sgc-card">
				<h2><?php esc_html_e( '9. Settings & Profiles', 'shambix-growth-console' ); ?></h2>
				<p><?php echo wp_kses_post( __( '<b>Settings</b> = connections: Growth Cloud key, Google (including GA4 outcome event lists for this property), optional DataForSEO Trends/SERP, advice language, refresh schedule.', 'shambix-growth-console' ) ); ?></p>
				<p><?php echo wp_kses_post( __( '<b>Advice language</b> controls AI output (summaries, Action plan, Ask). Your WordPress language controls the admin screens.', 'shambix-growth-console' ) ); ?></p>
				<p><?php echo wp_kses_post( __( '<b>Profiles</b> = how the site is understood (business context, owner constraints, KPI test exclusions, money pages, pages to audit, milestones). Build / Recheck until <b>ready</b> before Refresh or Ask.', 'shambix-growth-console' ) ); ?></p>
				<dl class="sgc-dl">
					<dt><?php esc_html_e( 'Owner constraints', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Standing rules for every advice run (e.g. do not change titles). Saving this does not need AI Recheck.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Sites like yours', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Optional 0-10 peer domains for Advice context only (no ranks). Prefer empty if nothing fits. Saving does not need AI Recheck or a dashboard rebuild.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'KPI test exclusions', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Dated test leads or purchases to subtract from Overview and the dashboard widget. Optional event names and page paths limit the subtract. Editable in place; also addable from Tracking. Stays Ready and rebuilds the dashboard (no AI Recheck).', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Site kind', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Services / leads, Shop / ecommerce, or Blog / editorial. Blog / editorial uses your categories as topics and measures reach, engaged visits and optional signups instead of leads. After changing it, run AI Recheck, then Refresh data, so hubs and keyword seeds match.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Money hubs', 'shambix-growth-console' ); ?></dt><dd><?php echo wp_kses_post( __( 'Your money pages (services or product categories). After changes: AI Recheck, then Refresh with <b>+ keywords</b>.', 'shambix-growth-console' ) ); ?></dd>
					<dt><?php esc_html_e( 'Pages to audit', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Paths checked for title, meta, H1, and thin copy.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Chart milestones', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Markers on charts and a before/after date on Overview so you can judge big changes over time.', 'shambix-growth-console' ); ?></dd>
				</dl>
			</section>

			<section id="logs" class="sgc-card">
				<h2><?php esc_html_e( '9b. Logs', 'shambix-growth-console' ); ?></h2>
				<p><?php
					printf(
						/* translators: %s: Logs admin URL */
						wp_kses_post( __( '<a href="%s">Logs</a> lists recent Google, AI, and dashboard Job failures (Refresh, profile Build/Recheck). Export or clear anytime; entries older than 30 days are removed automatically.', 'shambix-growth-console' ) ),
						esc_url( admin_url( 'admin.php?page=shamgrco-logs' ) )
					);
				?></p>
			</section>

			<section id="compatible" class="sgc-card">
				<h2><?php esc_html_e( 'Compatible with', 'shambix-growth-console' ); ?></h2>
				<p><?php esc_html_e( 'Works on a normal WordPress site. These are detected automatically when installed:', 'shambix-growth-console' ); ?></p>
				<ul class="ul-disc">
					<li><?php echo wp_kses_post( __( '<b>Languages:</b> WPML, Polylang', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>Shop:</b> WooCommerce', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>Forms:</b> WPForms, Contact Form 7, Gravity Forms', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>SEO:</b> Yoast SEO, Rank Math, All in One SEO, SEOPress', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>Builders:</b> Elementor, Advanced Custom Fields', 'shambix-growth-console' ) ); ?></li>
					<li><?php echo wp_kses_post( __( '<b>Google:</b> Search Console + GA4 (optional DataForSEO for Trends / SERP)', 'shambix-growth-console' ) ); ?></li>
				</ul>
			</section>

			<section id="troubleshooting" class="sgc-card">
				<h2><?php esc_html_e( '10. Troubleshooting', 'shambix-growth-console' ); ?></h2>
				<dl class="sgc-dl">
					<dt><?php esc_html_e( 'Google permission errors', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Reconnect with an account that can open this site in Search Console / GA4, and pick matching properties in Settings.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Google reconnect needed', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Settings → Connect with Google again.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'AI failed or timed out', 'shambix-growth-console' ); ?></dt><dd><?php
						printf(
							/* translators: %s: Logs admin URL */
							wp_kses_post( __( 'Check <a href="%s">Logs</a>. Low credits → buy a pack in the portal. Wrong key → re-paste it in Settings. Mid-run stops: Regenerate for a full new analysis (completed work is already charged).', 'shambix-growth-console' ) ),
							esc_url( admin_url( 'admin.php?page=shamgrco-logs' ) )
						);
					?></dd>
					<dt><?php esc_html_e( 'Progress bar stuck', 'shambix-growth-console' ); ?></dt><dd><?php echo wp_kses_post( __( 'Open <em>log</em>. If nothing moves for a few minutes, <em>cancel</em> and start again; completed data is kept.', 'shambix-growth-console' ) ); ?></dd>
					<dt><?php esc_html_e( 'Few keywords or slow audits', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Often temporary on shared hosting, or your pages answering slowly. Try again later; page caching helps audits.', 'shambix-growth-console' ); ?></dd>
					<dt><?php esc_html_e( 'Settings or Profiles did not save', 'shambix-growth-console' ); ?></dt><dd><?php esc_html_e( 'Read the red message at the top of the page and fix what it names.', 'shambix-growth-console' ); ?></dd>
				</dl>
			</section>

			<section id="data" class="sgc-card">
				<h2><?php esc_html_e( '11. Data & privacy', 'shambix-growth-console' ); ?></h2>
				<ul class="ul-disc">
					<li><?php esc_html_e( 'Your API key and Google connection are stored encrypted on this WordPress site (PHP OpenSSL required). Only administrators can see the dashboard.', 'shambix-growth-console' ); ?></li>
					<li><?php esc_html_e( 'Dashboard files live under wp-content/uploads/sgc-…/ (blocked on Apache by default). On Nginx, deny that folder in your server config so it is not public.', 'shambix-growth-console' ); ?></li>
					<li><?php esc_html_e( 'Connect with Google sends OAuth and report queries to Google Search Console and Analytics from this server. Keyword research may call Google and Bing public autocomplete endpoints with the keyword only.', 'shambix-growth-console' ); ?></li>
					<li><?php esc_html_e( 'With a Growth Cloud API key, AI (profile, advice, Ask) runs through Growth Cloud. Growth Cloud may use Anthropic to complete those jobs. No visitor personal data is intentionally sent.', 'shambix-growth-console' ); ?></li>
					<li><?php esc_html_e( 'Optional DataForSEO credentials in Settings stay on this site and are used for the Trends column and (when configured) a weekly SERP snapshot (billed by DataForSEO, not Growth Cloud credits).', 'shambix-growth-console' ); ?></li>
					<li><?php esc_html_e( 'The Help overview video is embedded from YouTube (youtube-nocookie.com). Chart.js and language flags are bundled in the plugin (no CDN).', 'shambix-growth-console' ); ?></li>
					<li><?php esc_html_e( 'Deleting the plugin removes its settings, keys, and data files.', 'shambix-growth-console' ); ?></li>
				</ul>
				<p><?php
					printf(
						/* translators: 1: Privacy URL, 2: Terms URL */
						wp_kses_post( __( 'Full details: <a href="%1$s" target="_blank" rel="noopener">Privacy Policy</a> · <a href="%2$s" target="_blank" rel="noopener">Terms of Use</a>', 'shambix-growth-console' ) ),
						esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'privacy' ) : 'https://growthcloud.shambix.com/privacy' ),
						esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'terms' ) : 'https://growthcloud.shambix.com/terms' )
					);
				?></p>
				<p class="description"><?php esc_html_e( 'Service terms (also listed in readme.txt External services):', 'shambix-growth-console' ); ?></p>
				<ul class="ul-disc">
					<li><?php
						printf(
							/* translators: 1: Terms URL, 2: Privacy URL */
							wp_kses_post( __( 'Google APIs: <a href="%1$s" target="_blank" rel="noopener">Terms</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy</a>', 'shambix-growth-console' ) ),
							esc_url( 'https://developers.google.com/terms' ),
							esc_url( 'https://policies.google.com/privacy' )
						);
					?></li>
					<li><?php
						printf(
							/* translators: 1: Terms URL, 2: Privacy URL */
							wp_kses_post( __( 'Growth Cloud: <a href="%1$s" target="_blank" rel="noopener">Terms</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy</a>', 'shambix-growth-console' ) ),
							esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'terms' ) : 'https://growthcloud.shambix.com/terms' ),
							esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'privacy' ) : 'https://growthcloud.shambix.com/privacy' )
						);
					?></li>
					<li><?php
						printf(
							/* translators: 1: Terms URL, 2: Privacy URL */
							wp_kses_post( __( 'Anthropic: <a href="%1$s" target="_blank" rel="noopener">Terms</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy</a>', 'shambix-growth-console' ) ),
							esc_url( 'https://www.anthropic.com/legal/consumer-terms' ),
							esc_url( 'https://www.anthropic.com/legal/privacy' )
						);
					?></li>
					<li><?php
						printf(
							/* translators: 1: Terms URL, 2: Privacy URL */
							wp_kses_post( __( 'DataForSEO (optional): <a href="%1$s" target="_blank" rel="noopener">Terms</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy</a>', 'shambix-growth-console' ) ),
							esc_url( 'https://dataforseo.com/terms-of-service' ),
							esc_url( 'https://dataforseo.com/privacy-policy' )
						);
					?></li>
					<li><?php
						printf(
							/* translators: 1: Terms URL, 2: Privacy URL */
							wp_kses_post( __( 'YouTube (Help video): <a href="%1$s" target="_blank" rel="noopener">Terms</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy</a>', 'shambix-growth-console' ) ),
							esc_url( 'https://www.youtube.com/t/terms' ),
							esc_url( 'https://policies.google.com/privacy' )
						);
					?></li>
					<li><?php
						printf(
							/* translators: 1: Terms URL, 2: Privacy URL */
							wp_kses_post( __( 'Bing autocomplete (keyword research): <a href="%1$s" target="_blank" rel="noopener">Terms</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy</a>', 'shambix-growth-console' ) ),
							esc_url( 'https://www.microsoft.com/servicesagreement' ),
							esc_url( 'https://privacy.microsoft.com/privacystatement' )
						);
					?></li>
				</ul>
			</section>
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_footer(); } ?>
		</div>
		<?php
	}
}
