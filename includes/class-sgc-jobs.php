<?php
/**
 * Resumable job runner. The admin page drives it with short AJAX calls; WP-Cron drives scheduled refreshes.
 * Nothing runs longer than the configured time budget (except a single Claude call).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Jobs {
	const OPT  = 'shamgrco_job';
	const LOCK = 'shamgrco_job_lock';
	/** Last successful wall-clock seconds by segment: data | keywords | ai. */
	const DURATIONS_OPT = 'shamgrco_job_durations';

	/**
	 * Active job-step context for fatal shutdown logging (OOM / hard timeout).
	 *
	 * @var array{active:bool,handled:bool,type:string,step:string,profile_id:string,i:int}|null
	 */
	private static $run_guard = null;

	const PIPELINES = array(
		'refresh' => array( 'init', 'gsc_daily', 'gsc_slices', 'gsc_svc_daily', 'gsc_buyer_daily', 'gsc_inspect', 'gsc_sitemaps', 'ga4', 'woo_sales', 'kpi_commit', 'audit', 'keywords', 'build' ),
		'ai'      => array( 'build', 'ai_start', 'ai_turn', 'build' ),
		'rebuild' => array( 'build' ),
		'ask'     => array( 'ask_turn' ),
		'profile' => array( 'profile_turn' ),
	);
	/** Step labels for admin job progress UI (translated at call time). @return array<string,string> */
	public static function labels() {
		return array(
			'init'          => __( 'Preparing', 'shambix-growth-console' ),
			'gsc_daily'     => __( 'Search Console: daily totals', 'shambix-growth-console' ),
			'gsc_slices'    => __( 'Search Console: queries, pages, countries', 'shambix-growth-console' ),
			'gsc_svc_daily'   => __( 'Search Console: service pages', 'shambix-growth-console' ),
			'gsc_buyer_daily' => __( 'Search Console: buyer-intent daily', 'shambix-growth-console' ),
			'gsc_inspect'     => __( 'URL Inspection', 'shambix-growth-console' ),
			'gsc_sitemaps'  => __( 'Sitemaps', 'shambix-growth-console' ),
			'ga4'           => __( 'GA4 reports', 'shambix-growth-console' ),
			'woo_sales'     => __( 'WooCommerce sales', 'shambix-growth-console' ),
			'kpi_commit'    => __( 'Saving data', 'shambix-growth-console' ),
			'audit'         => __( 'On-page audit', 'shambix-growth-console' ),
			'keywords'      => __( 'Keyword research', 'shambix-growth-console' ),
			'build'         => __( 'Building dashboard', 'shambix-growth-console' ),
			'ai_start'      => __( 'Preparing AI', 'shambix-growth-console' ),
			'ai_turn'       => __( 'AI analysis', 'shambix-growth-console' ),
			'ask_turn'      => __( 'AI', 'shambix-growth-console' ),
			'profile_turn'  => __( 'AI profiling', 'shambix-growth-console' ),
		);
	}

	public static function init() {
		foreach ( array( 'start', 'step', 'status', 'cancel', 'answer' ) as $a ) {
			add_action( 'wp_ajax_shamgrco_job_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
		add_action( 'shamgrco_cron_refresh', array( __CLASS__, 'cron_refresh' ) );
		add_action( 'shamgrco_cron_step', array( __CLASS__, 'cron_step' ) );
		// Catch up overdue scheduled refresh when an admin is in wp-admin (WP-Cron is visit-driven).
		add_action( 'admin_init', array( __CLASS__, 'maybe_admin_catch_up' ), 30 );
	}

	/** Busy if running (with TTL) or waiting_user (no TTL). */
	public static function is_busy( $job = null, $allow_stale_running = true ) {
		$job = $job ? $job : self::current();
		if ( ! $job || empty( $job['status'] ) ) {
			return false;
		}
		if ( 'waiting_user' === $job['status'] ) {
			return true;
		}
		if ( 'running' === $job['status'] ) {
			if ( ! $allow_stale_running ) {
				return true;
			}
			$ttl = HOUR_IN_SECONDS;
			return ( time() - (int) $job['updated'] ) < $ttl;
		}
		return false;
	}

	/* ---------------------------------------------------------------- schedule */
	/** @return string off|daily|weekly */
	public static function schedule_mode() {
		$m = class_exists( 'SHAMGRCO_Settings' ) ? (string) SHAMGRCO_Settings::get( 'schedule' ) : 'off';
		return in_array( $m, array( 'daily', 'weekly' ), true ) ? $m : 'off';
	}

	/** True when wp-config disables the default visit-driven WP-Cron spawner. */
	public static function wp_cron_disabled() {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}

	/**
	 * Ensure the recurring event matches Settings (and drop legacy sgc_cron_refresh).
	 *
	 * @param string|null $mode Optional schedule mode; defaults to Settings.
	 */
	public static function ensure_schedule( $mode = null ) {
		$mode = null !== $mode ? $mode : self::schedule_mode();
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'sgc_cron_refresh' );
			wp_clear_scheduled_hook( 'sgc_cron_step' );
		}
		if ( 'off' === $mode ) {
			wp_clear_scheduled_hook( 'shamgrco_cron_refresh' );
			return;
		}
		$next = wp_next_scheduled( 'shamgrco_cron_refresh' );
		if ( ! $next ) {
			self::reschedule( $mode );
		}
	}

	public static function reschedule( $mode ) {
		wp_clear_scheduled_hook( 'shamgrco_cron_refresh' );
		if ( 'daily' !== $mode && 'weekly' !== $mode ) {
			return;
		}
		$tz   = wp_timezone();
		$next = new DateTimeImmutable( 'today 06:00', $tz );
		if ( 'weekly' === $mode ) {
			$next = new DateTimeImmutable( 'monday this week 06:00', $tz );
		}
		while ( $next->getTimestamp() <= time() ) {
			$next = $next->modify( 'daily' === $mode ? '+1 day' : '+7 days' );
		}
		wp_schedule_event( $next->getTimestamp(), $mode, 'shamgrco_cron_refresh' );
	}

	/**
	 * Whether the configured schedule is due (past this period's 06:00) and no successful cron start yet this period.
	 */
	public static function schedule_is_overdue() {
		$mode = self::schedule_mode();
		if ( 'off' === $mode ) {
			return false;
		}
		$tz = wp_timezone();
		try {
			$due = ( 'weekly' === $mode )
				? new DateTimeImmutable( 'monday this week 06:00', $tz )
				: new DateTimeImmutable( 'today 06:00', $tz );
		} catch ( Exception $e ) {
			return false;
		}
		if ( $due->getTimestamp() > time() ) {
			return false;
		}
		$last = (int) get_option( 'shamgrco_last_cron_refresh', 0 );
		return $last < $due->getTimestamp();
	}

	/**
	 * On admin load: register missing schedule, catch up overdue refresh, resume cron-driven jobs.
	 * WP-Cron only runs when someone hits the site (or a real server cron hits wp-cron.php).
	 */
	public static function maybe_admin_catch_up() {
		if ( ! is_admin() || wp_doing_ajax() || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::ensure_schedule();
		$job = self::current();
		// Resume a cron-sourced job that stalled between steps (no visitor to fire shamgrco_cron_step).
		if ( $job && 'running' === $job['status'] && ! empty( $job['source'] ) && 'cron' === $job['source'] ) {
			if ( ( time() - (int) $job['updated'] ) >= 20 ) {
				self::kick_cron_steps();
			}
			return;
		}
		if ( ! self::schedule_is_overdue() ) {
			return;
		}
		if ( self::is_busy( $job, false ) ) {
			return;
		}
		if ( get_transient( 'shamgrco_cron_catchup_lock' ) ) {
			return;
		}
		set_transient( 'shamgrco_cron_catchup_lock', 1, 15 * MINUTE_IN_SECONDS );
		// Skip Cloud preflight here: account_me retries can stall wp-admin; AI re-enrolls on the job itself.
		self::cron_refresh( array( 'preflight_ai' => false ) );
		// Skipped (busy / waiting / not ready): drop lock so a later admin load can retry.
		if ( self::schedule_is_overdue() ) {
			delete_transient( 'shamgrco_cron_catchup_lock' );
		}
	}

	/** Queue the next cron step and nudge WP-Cron (or run a short slice when WP-Cron is disabled). */
	public static function kick_cron_steps() {
		if ( ! wp_next_scheduled( 'shamgrco_cron_step' ) ) {
			wp_schedule_single_event( time() + 1, 'shamgrco_cron_step' );
		}
		if ( self::wp_cron_disabled() ) {
			// DISABLE_WP_CRON blocks spawn_cron; run one budgeted slice on shutdown so admin visits still progress jobs.
			if ( ! has_action( 'shutdown', array( __CLASS__, 'cron_step' ) ) ) {
				add_action( 'shutdown', array( __CLASS__, 'cron_step' ), 0 );
			}
			return;
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron( time() );
		}
	}

	/**
	 * Start a scheduled refresh when this period is still overdue.
	 *
	 * @param array $opts {
	 *     @type bool $preflight_ai When true (default), probe Growth Cloud before enabling AI.
	 * }
	 */
	public static function cron_refresh( $opts = array() ) {
		// Idempotent: admin catch-up may have already satisfied this period; drop leftover past-due events.
		if ( ! self::schedule_is_overdue() ) {
			$mode = self::schedule_mode();
			if ( 'off' !== $mode ) {
				self::reschedule( $mode );
			}
			return;
		}
		$j = self::current();
		if ( $j && 'waiting_user' === $j['status'] ) {
			self::cron_log( false, 'skipped_waiting_user', __( 'Scheduled refresh skipped: a job is waiting for an answer.', 'shambix-growth-console' ) );
			return;
		}
		if ( $j && 'running' === $j['status'] && time() - $j['updated'] < HOUR_IN_SECONDS ) {
			self::cron_log( false, 'skipped_busy', __( 'Scheduled refresh skipped: another job is still running.', 'shambix-growth-console' ) );
			return;
		}
		$pid = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::default_id() : '';
		if ( $pid && class_exists( 'SHAMGRCO_Profiles' ) && ! SHAMGRCO_Profiles::is_ready( $pid ) ) {
			self::cron_log( false, 'skipped_profile', __( 'Scheduled refresh skipped: default profile is not ready.', 'shambix-growth-console' ) );
			return;
		}
		$want_ai      = (bool) SHAMGRCO_Settings::get( 'with_ai_on_schedule' ) && SHAMGRCO_Settings::ai_ready();
		$do_preflight = ! array_key_exists( 'preflight_ai', $opts ) || ! empty( $opts['preflight_ai'] );
		// Preflight Growth Cloud (enroll / attest) before a long GSC pull so AI does not fail at the end.
		// Skipped on admin catch-up so account_me retries cannot freeze wp-admin.
		if ( $want_ai && $do_preflight && class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled() ) {
			$me = SHAMGRCO_Cloud::account_me();
			if ( is_wp_error( $me ) ) {
				self::cron_log( false, 'ai_preflight', $me->get_error_message() . ' ' . __( 'Continuing with data-only refresh.', 'shambix-growth-console' ) );
				$want_ai = false;
			}
		}
		$job = self::create(
			'refresh',
			array(
				'with_ai'    => $want_ai,
				'source'     => 'cron',
				'profile_id' => $pid,
			)
		);
		if ( is_wp_error( $job ) ) {
			self::cron_log( false, $job->get_error_code(), $job->get_error_message() );
			return;
		}
		update_option( 'shamgrco_last_cron_refresh', time(), false );
		// Clear any past-due shamgrco_cron_refresh and arm the next period (prevents double-fire after catch-up).
		self::reschedule( self::schedule_mode() );
		self::cron_log(
			true,
			'started',
			$want_ai
				? __( 'Scheduled refresh started (with AI advice).', 'shambix-growth-console' )
				: __( 'Scheduled refresh started (data only).', 'shambix-growth-console' )
		);
		self::kick_cron_steps();
	}

	public static function cron_step() {
		$job = self::run( 60 );
		if ( $job && 'running' === $job['status'] ) {
			self::kick_cron_steps();
		}
	}

	/** Log scheduled refresh activity under Jobs (visible in Logs). */
	private static function cron_log( $ok, $code, $summary ) {
		if ( ! class_exists( 'SHAMGRCO_Log' ) ) {
			return;
		}
		SHAMGRCO_Log::set_activity_override( 'settings' );
		SHAMGRCO_Log::add(
			'job',
			(bool) $ok,
			sanitize_key( (string) $code ),
			(string) $summary,
			array( 'source' => 'cron' ),
			null,
			array(
				'method' => 'CRON',
				'url'    => 'shamgrco_cron_refresh',
			)
		);
		SHAMGRCO_Log::clear_activity_override();
	}

	/* ---------------------------------------------------------------- job state */
	public static function current() {
		$j = get_option( self::OPT );
		return is_array( $j ) ? $j : null;
	}

	private static function save( $job ) {
		$job['updated'] = time();
		$job['log']     = array_slice( (array) $job['log'], -80 );
		update_option( self::OPT, $job, false );
	}

	/** @return array|WP_Error */
	public static function create( $type, $opts = array() ) {
		if ( ! isset( self::PIPELINES[ $type ] ) ) {
			return new WP_Error( 'shamgrco_type', __( 'Unknown job type.', 'shambix-growth-console' ) );
		}
		if ( in_array( $type, array( 'refresh' ), true ) && ! SHAMGRCO_Settings::is_configured() ) {
			return new WP_Error( 'shamgrco_cfg', __( 'Connect Google and pick a Search Console property in Settings first.', 'shambix-growth-console' ) );
		}
		if ( in_array( $type, array( 'ai', 'ask', 'profile' ), true ) && ! SHAMGRCO_Settings::ai_ready() ) {
			return new WP_Error( 'shamgrco_cfg', __( 'Add a Growth Cloud API key in Settings.', 'shambix-growth-console' ) );
		}
		$profile_id = '';
		$schema     = 0;
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$schema     = (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 );
			$profile_id = ! empty( $opts['profile_id'] ) ? SHAMGRCO_Profiles::sanitize_id( $opts['profile_id'] ) : SHAMGRCO_Profiles::default_id();
			if ( ! $profile_id ) {
				if ( $schema >= 2 ) {
					return new WP_Error( 'shamgrco_profile', __( 'Create a profile first (Growth Console → Profiles), then continue.', 'shambix-growth-console' ) );
				}
			} else {
				$meta = SHAMGRCO_Profiles::read_meta( $profile_id );
				if ( ! $meta || empty( $meta['enabled'] ) ) {
					return new WP_Error( 'shamgrco_profile', __( 'Profile missing or disabled.', 'shambix-growth-console' ) );
				}
				SHAMGRCO_Profiles::set_current( $profile_id );
			}
			if ( $schema >= 2 && $profile_id && in_array( $type, array( 'refresh', 'ai', 'ask', 'rebuild' ), true ) && ! SHAMGRCO_Profiles::is_ready( $profile_id ) ) {
				return new WP_Error( 'shamgrco_not_ready', __( 'Profile is not ready. Open Profiles, run AI Build or Recheck, then try again.', 'shambix-growth-console' ) );
			}
		}
		if ( in_array( $type, array( 'ai', 'ask', 'rebuild' ), true ) && ! SHAMGRCO_Store::get( 'kpi_data' ) ) {
			return new WP_Error( 'shamgrco_nodata', __( 'No data yet: run "Refresh data" first.', 'shambix-growth-console' ) );
		}
		$cur = self::current();
		if ( $cur && 'waiting_user' === $cur['status'] ) {
			if ( ! empty( $opts['override'] ) ) {
				return new WP_Error( 'shamgrco_busy', __( 'AI is waiting for your answer. Cancel that job first, then start another.', 'shambix-growth-console' ) );
			}
			return new WP_Error(
				'shamgrco_busy',
				sprintf(
					/* translators: %s: job type slug */
					__( 'AI is waiting for your answer on another job (%s). Answer or cancel it first.', 'shambix-growth-console' ),
					$cur['type']
				)
			);
		}
		if ( $cur && 'running' === $cur['status'] && time() - $cur['updated'] < 15 * MINUTE_IN_SECONDS && empty( $opts['override'] ) ) {
			return new WP_Error(
				'shamgrco_busy',
				sprintf(
					/* translators: %s: job type slug */
					__( 'Another job is running (%s). Wait for it or cancel it.', 'shambix-growth-console' ),
					$cur['type']
				)
			);
		}
		$mode = '';
		if ( 'profile' === $type ) {
			$mode   = isset( $opts['mode'] ) && 'check' === $opts['mode'] ? 'check' : 'build';
			$status = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::profile_status( $profile_id ) : '';
			// Status machine: draft → build only; needs_claude_check → check only; ready → either.
			if ( 'draft' === $status ) {
				$mode = 'build';
			} elseif ( 'needs_claude_check' === $status ) {
				$mode = 'check';
			}
		}
		$steps = self::PIPELINES[ $type ];
		if ( 'refresh' === $type && ! empty( $opts['with_ai'] ) ) {
			if ( ! SHAMGRCO_Settings::ai_ready() ) {
				return new WP_Error( 'shamgrco_cfg', __( 'AI advice needs Growth Cloud. Add a Cloud API key in Settings, or untick + AI.', 'shambix-growth-console' ) );
			}
			$cred = self::assert_ai_credits( 'analysis', ! empty( $opts['warn_low_credits'] ) );
			if ( is_wp_error( $cred ) ) {
				return $cred;
			}
			$steps = array_merge( $steps, array( 'ai_start', 'ai_turn', 'build' ) );
		}
		if ( in_array( $type, array( 'ai', 'ask', 'profile' ), true ) && 'direct' !== SHAMGRCO_Settings::ai_mode() ) {
			$cred = self::assert_ai_credits( $type, ! empty( $opts['warn_low_credits'] ) );
			if ( is_wp_error( $cred ) ) {
				return $cred;
			}
		}
		if ( 'ask' === $type ) {
			SHAMGRCO_Advisor::start( 'ask', $opts['question'] );
		}
		if ( 'profile' === $type ) {
			SHAMGRCO_Advisor::start( 'profile', $mode );
		}
		self::clear_build_scratch();
		$job = array(
			'id' => wp_generate_password( 8, false ), 'type' => $type, 'steps' => $steps, 'i' => 0, 'status' => 'running',
			'started' => time(),
			'updated' => time(),
			'log' => array(
				sprintf(
					/* translators: 1: job type, 2: optional /mode, 3: optional (source), 4: optional [profile id] */
					__( 'Started %1$s%2$s%3$s%4$s.', 'shambix-growth-console' ),
					$type,
					$mode ? '/' . $mode : '',
					! empty( $opts['source'] ) ? ' (' . $opts['source'] . ')' : '',
					$profile_id ? ' [' . $profile_id . ']' : ''
				),
			),
			'warnings' => array(), 'error' => null, 'progress' => '', 'force_kw' => ! empty( $opts['force_kw'] ),
			'profile_id' => $profile_id,
			'mode' => $mode,
			'source' => ! empty( $opts['source'] ) ? sanitize_key( (string) $opts['source'] ) : '',
			'user_id' => (int) get_current_user_id(),
			'kw_full' => false,
			'seg_step_t0' => time(),
			'seg_acc' => array( 'data' => 0, 'keywords' => 0, 'ai' => 0 ),
		);
		self::save( $job );
		delete_transient( self::LOCK );
		// Re-check publish/scheduled inventory vs last AI profile after Refresh (Tips + dashboard notice).
		if ( 'refresh' === $type && $profile_id && class_exists( 'SHAMGRCO_Wizard' ) ) {
			SHAMGRCO_Wizard::clear_inventory_drift_cache( $profile_id );
			$drift = SHAMGRCO_Wizard::inventory_drift( $profile_id );
			if ( ! empty( $drift['drift'] ) ) {
				$job['log'][] = __( 'Structural inventory changes since last AI profile (pages/products/key categories): AI Recheck recommended (Tips).', 'shambix-growth-console' );
				self::save( $job );
			}
		}
		return $job;
	}

	/** Runs steps until the time budget is used. @return array|null job */
	public static function run( $budget = null ) {
		$job = self::current();
		if ( ! $job || 'running' !== $job['status'] ) {
			return $job;
		}
		if ( ! empty( $job['profile_id'] ) && class_exists( 'SHAMGRCO_Profiles' ) ) {
			$meta = SHAMGRCO_Profiles::read_meta( $job['profile_id'] );
			if ( ! $meta || empty( $meta['enabled'] ) || ! SHAMGRCO_Profiles::set_current( $job['profile_id'] ) ) {
				$job['status'] = 'error';
				$job['error']  = sprintf(
					/* translators: %s: profile id */
					__( 'Profile missing or disabled: %s', 'shambix-growth-console' ),
					$job['profile_id']
				);
				$job['log'][] = '✗ ' . $job['error'];
				self::save( $job );
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::job_event( $job, false, 'Job stopped: profile missing or disabled', 'profile_missing' );
				}
				return $job;
			}
		}
		if ( get_transient( self::LOCK ) ) {
			return $job;
		}
		ignore_user_abort( true );
		$budget   = $budget ? $budget : SHAMGRCO_Settings::effective_time_budget();
		set_transient( self::LOCK, 1, $budget + 45 );
		$deadline = time() + $budget;
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running refresh/AI job steps
			@set_time_limit( max( 60, $budget + 60 ) );
		}
		$ran = 0;
		$had_log_act = false;
		self::arm_run_guard( $job );
		try {
			while ( $job['i'] < count( $job['steps'] ) ) {
				$step  = $job['steps'][ $job['i'] ];
				$heavy = in_array( $step, array( 'ai_turn', 'ask_turn', 'profile_turn' ), true );
				if ( $heavy && $ran ) {
					break;
				}
				$ran++;
				if ( $heavy ) {
					set_transient( self::LOCK, 1, 400 );
				}
				self::touch_run_guard( $job, $step );
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::set_activity_override( SHAMGRCO_Log::activity_for_job( isset( $job['type'] ) ? $job['type'] : '', $step ) );
					$had_log_act = true;
				}
				// Persist "in progress" before sync once-through steps so a fatal still leaves a trail.
				// Skip multi-ajax AI turns (would spam the log on every poll).
				if ( in_array( $step, array( 'build', 'ai_start' ), true ) ) {
					$labels          = self::labels();
					$job['progress'] = isset( $labels[ $step ] ) ? $labels[ $step ] : $step;
					$mark            = '… ' . $job['progress'];
					$log_tail        = ! empty( $job['log'] ) ? (string) end( $job['log'] ) : '';
					if ( $mark !== $log_tail ) {
						$job['log'][] = $mark;
					}
					self::save( $job );
					self::php_error_log(
						sprintf(
							'job step start type=%s step=%s profile=%s i=%d',
							isset( $job['type'] ) ? $job['type'] : '',
							$step,
							isset( $job['profile_id'] ) ? $job['profile_id'] : '',
							isset( $job['i'] ) ? (int) $job['i'] : 0
						)
					);
				} elseif ( in_array( $step, array( 'ai_turn', 'ask_turn', 'profile_turn' ), true ) ) {
					self::php_error_log(
						sprintf(
							'job step start type=%s step=%s profile=%s i=%d',
							isset( $job['type'] ) ? $job['type'] : '',
							$step,
							isset( $job['profile_id'] ) ? $job['profile_id'] : '',
							isset( $job['i'] ) ? (int) $job['i'] : 0
						)
					);
				}
				$done = self::exec( $step, $job, $deadline );
				if ( $done ) {
					self::accrue_segment( $job, $step, false );
					$labels         = self::labels();
					$job['log'][]   = '✓ ' . ( isset( $labels[ $step ] ) ? $labels[ $step ] : $step );
					$job['i']++;
					unset( $job['cursor'] );
					$job['progress'] = '';
					$job['seg_step_t0'] = time();
				}
				self::save( $job );
				if ( 'waiting_user' === $job['status'] ) {
					// Bank time so far; do not keep seg_step_t0 running across the human wait.
					if ( ! $done ) {
						self::accrue_segment( $job, $step, false );
						self::save( $job );
					}
					break;
				}
				if ( $heavy || time() >= $deadline ) {
					if ( ! $done && 'running' === $job['status'] ) {
						self::accrue_segment( $job, $step, true );
						self::save( $job );
					}
					break;
				}
			}
			if ( 'running' === $job['status'] && $job['i'] >= count( $job['steps'] ) ) {
				$job['status'] = 'done';
				$job['log'][]  = sprintf(
					/* translators: %s: human-readable duration */
					__( 'Finished in %s.', 'shambix-growth-console' ),
					human_time_diff( $job['started'], time() )
				);
				update_option( 'shamgrco_last_' . $job['type'], time(), false );
				self::save_durations_from_job( $job );
				if ( 'refresh' === $job['type'] ) {
					delete_transient( 'shamgrco_notice_refresh_' . get_current_user_id() );
				}
				if ( 'profile' === $job['type'] && class_exists( 'SHAMGRCO_Profiles' ) ) {
					self::maybe_flash_profile_job( $job, true );
				}
			}
		} catch ( Throwable $e ) {
			$raw = $e->getMessage();
			$step_now = ( is_array( self::$run_guard ) && ! empty( self::$run_guard['step'] ) ) ? (string) self::$run_guard['step'] : '';
			self::php_error_log(
				sprintf(
					'job exception type=%s step=%s profile=%s: %s in %s:%d',
					isset( $job['type'] ) ? $job['type'] : '',
					$step_now,
					isset( $job['profile_id'] ) ? $job['profile_id'] : '',
					$raw,
					$e->getFile(),
					(int) $e->getLine()
				)
			);
			$job['status'] = 'error';
			$job['error']  = self::friendly_ai_error( $raw );
			if ( self::is_credits_error( $raw ) ) {
				// Clickable links for the job panel (the plain-text message above keeps the URLs for the log).
				$job['error_links'] = array(
					'credits' => class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : 'https://growthcloud.shambix.com',
					'guide'   => class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url( 'credits' ) : admin_url( 'admin.php?page=shamgrco-help#credits' ),
				);
			}
			if ( $step_now ) {
				$labels = self::labels();
				$job['error'] = sprintf(
					/* translators: 1: step label, 2: error message */
					__( 'Stopped during %1$s: %2$s', 'shambix-growth-console' ),
					isset( $labels[ $step_now ] ) ? $labels[ $step_now ] : $step_now,
					$job['error']
				);
			}
			$job['log'][]  = '✗ ' . $job['error'];
			if ( 'profile' === $job['type'] && class_exists( 'SHAMGRCO_Profiles' ) ) {
				self::maybe_flash_profile_job( $job, false );
			}
			$did_ai = in_array( $job['type'], array( 'ai', 'ask', 'profile' ), true )
				|| ( 'refresh' === $job['type'] && in_array( 'ai_turn', (array) $job['steps'], true ) );
			if ( $did_ai && 'ask' !== $job['type'] && 'profile' !== $job['type'] && class_exists( 'SHAMGRCO_Advisor' ) ) {
				$salvaged = SHAMGRCO_Advisor::salvage_partial_report( $job, $raw );
				if ( $salvaged ) {
					$job['error'] .= ( 'full' === $salvaged )
						? ' ' . __( 'Overview and Action plan from this run were kept. Regenerate AI advice for a full new analysis when ready.', 'shambix-growth-console' )
						: ' ' . __( 'Overview advice from this run was kept; Action plan may be incomplete. Regenerate AI advice for a full new analysis when ready.', 'shambix-growth-console' );
					$job['log'][] = ( 'full' === $salvaged )
						? __( '⚠ Analysis kept despite the error. Regenerate runs a full new analysis (does not resume).', 'shambix-growth-console' )
						: __( '⚠ Partial analysis kept. Regenerate runs a full new analysis (does not resume).', 'shambix-growth-console' );
					try {
						self::build();
						$job['log'][] = __( '✓ Dashboard rebuilt with salvaged AI advice', 'shambix-growth-console' );
					} catch ( Throwable $be ) {
						self::php_error_log( 'salvage rebuild failed: ' . $be->getMessage() );
						$job['log'][] = sprintf(
							/* translators: %s: error message */
							__( 'Dashboard rebuild after salvage failed: %s', 'shambix-growth-console' ),
							$be->getMessage()
						);
					}
				}
			}
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				$type_label = isset( $job['type'] ) ? (string) $job['type'] : 'job';
				SHAMGRCO_Log::job_event(
					$job,
					false,
					sprintf(
						/* translators: %s: job type slug (refresh, ai, profile, …) */
						__( 'Job stopped (%s)', 'shambix-growth-console' ),
						$type_label
					) . ': ' . $job['error'],
					'job_error',
					array( 'exception' => $raw )
				);
			}
			self::clear_build_scratch();
			unset( $job['cursor'], $job['progress'] );
		} finally {
			self::disarm_run_guard();
			if ( $had_log_act && class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
		self::save( $job );
		delete_transient( self::LOCK );
		return $job;
	}

	/**
	 * Prefixed site PHP error_log helper (always available during jobs).
	 *
	 * @param string $message
	 */
	private static function php_error_log( $message ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional operator visibility for fatals/job failures
		error_log( '[shamgrco] ' . (string) $message );
	}

	/**
	 * Arm shutdown fatal capture for the current job run.
	 *
	 * @param array $job
	 */
	private static function arm_run_guard( $job ) {
		self::$run_guard = array(
			'active'     => true,
			'handled'    => false,
			'type'       => isset( $job['type'] ) ? (string) $job['type'] : '',
			'step'       => '',
			'profile_id' => isset( $job['profile_id'] ) ? (string) $job['profile_id'] : '',
			'i'          => isset( $job['i'] ) ? (int) $job['i'] : 0,
		);
		static $registered = false;
		if ( ! $registered ) {
			$registered = true;
			register_shutdown_function( array( __CLASS__, 'handle_run_fatal' ) );
		}
	}

	/**
	 * @param array  $job
	 * @param string $step
	 */
	private static function touch_run_guard( $job, $step ) {
		if ( ! is_array( self::$run_guard ) ) {
			return;
		}
		self::$run_guard['type']       = isset( $job['type'] ) ? (string) $job['type'] : '';
		self::$run_guard['step']       = (string) $step;
		self::$run_guard['profile_id'] = isset( $job['profile_id'] ) ? (string) $job['profile_id'] : '';
		self::$run_guard['i']          = isset( $job['i'] ) ? (int) $job['i'] : 0;
	}

	private static function disarm_run_guard() {
		if ( is_array( self::$run_guard ) ) {
			self::$run_guard['active'] = false;
		}
	}

	/**
	 * Log uncatchable fatals (OOM / hard timeout) that kill job_step before Throwable catch.
	 */
	public static function handle_run_fatal() {
		if ( ! is_array( self::$run_guard ) || empty( self::$run_guard['active'] ) || ! empty( self::$run_guard['handled'] ) ) {
			return;
		}
		$err = error_get_last();
		if ( ! is_array( $err ) || empty( $err['message'] ) ) {
			return;
		}
		$type = isset( $err['type'] ) ? (int) $err['type'] : 0;
		$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );
		if ( ! in_array( $type, $fatal_types, true ) ) {
			return;
		}
		self::$run_guard['handled'] = true;
		$step = isset( self::$run_guard['step'] ) ? (string) self::$run_guard['step'] : '';
		$jtype = isset( self::$run_guard['type'] ) ? (string) self::$run_guard['type'] : '';
		$pid  = isset( self::$run_guard['profile_id'] ) ? (string) self::$run_guard['profile_id'] : '';
		$file = isset( $err['file'] ) ? (string) $err['file'] : '';
		$line = isset( $err['line'] ) ? (int) $err['line'] : 0;
		$raw  = (string) $err['message'];
		$detail = sprintf( 'PHP fatal type=%s step=%s profile=%s: %s in %s:%d', $jtype, $step, $pid, $raw, $file, $line );
		self::php_error_log( $detail );

		$labels = self::labels();
		$step_label = ( $step && isset( $labels[ $step ] ) ) ? $labels[ $step ] : ( $step ? $step : __( 'unknown step', 'shambix-growth-console' ) );
		$friendly = sprintf(
			/* translators: 1: step label, 2: fatal message */
			__( 'Stopped during %1$s (server fatal): %2$s', 'shambix-growth-console' ),
			$step_label,
			self::friendly_ai_error( $raw )
		);

		$job = self::current();
		if ( is_array( $job ) && isset( $job['status'] ) && 'running' === $job['status'] ) {
			$job['status'] = 'error';
			$job['error']  = $friendly;
			$job['log'][]  = '✗ ' . $friendly;
			unset( $job['cursor'], $job['progress'] );
			self::save( $job );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::job_event(
					$job,
					false,
					sprintf(
						/* translators: %s: job type */
						__( 'Job fatal (%s)', 'shambix-growth-console' ),
						$jtype ? $jtype : 'job'
					) . ': ' . $friendly,
					'job_fatal',
					array( 'exception' => $detail )
				);
			}
			if ( isset( $job['type'] ) && 'profile' === $job['type'] && class_exists( 'SHAMGRCO_Profiles' ) ) {
				self::maybe_flash_profile_job( $job, false );
			}
		} elseif ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add(
				'job',
				false,
				'job_fatal',
				$friendly,
				array(
					'type'       => $jtype,
					'step'       => $step,
					'profile_id' => $pid,
				),
				$detail,
				array(
					'method'   => 'JOB',
					'url'      => 'job/' . ( $jtype ? $jtype : 'unknown' ),
					'activity' => SHAMGRCO_Log::activity_for_job( $jtype, $step ),
				)
			);
		}
		self::clear_build_scratch();
		delete_transient( self::LOCK );
	}

	/**
	 * Sticky edit-page flash after a profile AI job ends (cleared on dismiss).
	 * Success flash is normally set in publish_model; here we cover failure / no publish.
	 *
	 * @param array $job Job array.
	 * @param bool  $ok  Job reached done (true) or error (false).
	 */
	private static function maybe_flash_profile_job( &$job, $ok ) {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return;
		}
		$mode_slug = ( isset( $job['mode'] ) && 'check' === $job['mode'] ) ? 'ai_check' : 'ai_build';
		$pid       = isset( $job['profile_id'] ) ? $job['profile_id'] : '';
		$uid       = ! empty( $job['user_id'] ) ? (int) $job['user_id'] : (int) get_current_user_id();
		if ( ! $ok ) {
			$flash = array(
				'ok'         => false,
				'source'     => $mode_slug,
				'profile_id' => $pid,
				'error'      => isset( $job['error'] ) ? (string) $job['error'] : __( 'AI profiling failed.', 'shambix-growth-console' ),
			);
			SHAMGRCO_Profiles::set_edit_flash( $flash, $uid );
			$job['edit_flash'] = $flash;
			return;
		}
		if ( ! empty( $job['edit_flash'] ) && is_array( $job['edit_flash'] ) && ! empty( $job['edit_flash']['ok'] ) ) {
			SHAMGRCO_Profiles::set_edit_flash( $job['edit_flash'], $uid );
			return;
		}
		$existing = null;
		if ( $uid > 0 ) {
			$um = get_user_meta( $uid, 'shamgrco_profile_edit_flash', true );
			if ( is_array( $um ) ) {
				$existing = $um;
			} else {
				$tr = get_transient( 'shamgrco_profile_edit_flash_' . $uid );
				if ( is_array( $tr ) ) {
					$existing = $tr;
				}
			}
		}
		if ( is_array( $existing ) && ! empty( $existing['ok'] ) ) {
			$job['edit_flash'] = $existing;
			SHAMGRCO_Profiles::set_edit_flash( $existing, $uid );
			return;
		}
		// Publish succeeded earlier in the turn but edit_flash was dropped from the job blob.
		$conv      = SHAMGRCO_Store::get( 'conv_profile', array() );
		$published = is_array( $conv ) && ! empty( $conv['published']['model'] );
		if ( $published ) {
			$flash = array(
				'ok'         => true,
				'source'     => $mode_slug,
				'profile_id' => $pid,
				'existing'   => true,
				'sections'   => array(),
				'notes'      => array( __( 'Model was saved. Open Money hubs below to review the structure.', 'shambix-growth-console' ) ),
			);
			SHAMGRCO_Profiles::set_edit_flash( $flash, $uid );
			$job['edit_flash'] = $flash;
			return;
		}
		$flash = array(
			'ok'         => false,
			'source'     => $mode_slug,
			'profile_id' => $pid,
			'error'      => __( 'AI finished without saving a model. Try Build or Recheck again.', 'shambix-growth-console' ),
		);
		SHAMGRCO_Profiles::set_edit_flash( $flash, $uid );
		$job['edit_flash'] = $flash;
	}

	private static function exec( $step, &$job, $deadline ) {
		switch ( $step ) {
			case 'init':
				return SHAMGRCO_Collector::step_init( $job );
			case 'gsc_daily':
				return SHAMGRCO_Collector::step_gsc_daily( $job );
			case 'gsc_slices':
				return SHAMGRCO_Collector::step_gsc_slices( $job, $deadline );
			case 'gsc_svc_daily':
				return SHAMGRCO_Collector::step_gsc_svc_daily( $job );
			case 'gsc_buyer_daily':
				return SHAMGRCO_Collector::step_gsc_buyer_daily( $job );
			case 'gsc_inspect':
				return SHAMGRCO_Collector::step_gsc_inspect( $job, $deadline );
			case 'gsc_sitemaps':
				return SHAMGRCO_Collector::step_gsc_sitemaps( $job );
			case 'ga4':
				return SHAMGRCO_Collector::step_ga4( $job, $deadline );
			case 'woo_sales':
				return SHAMGRCO_Collector::step_woo_sales( $job, $deadline );
			case 'kpi_commit':
				return SHAMGRCO_Collector::step_kpi_commit( $job );
			case 'audit':
				return SHAMGRCO_Collector::step_audit( $job, $deadline );
			case 'keywords':
				return SHAMGRCO_Collector::step_keywords( $job, $deadline );
			case 'build':
				return self::step_build( $job, $deadline );
			case 'ai_start':
				// Bind in this short AJAX step (not mid-AI): Worker challenge needs a free PHP worker.
				if ( class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled() && ! SHAMGRCO_Cloud::skip_attest() ) {
					$bound = SHAMGRCO_Cloud::ensure_bound();
					if ( is_wp_error( $bound ) ) {
						throw new Exception( esc_html( $bound->get_error_message() ) );
					}
					$job['cloud_bound_checked'] = 1;
					$job['log'][]               = __( '✓ Growth Cloud site binding checked', 'shambix-growth-console' );
				}
				SHAMGRCO_Advisor::start( 'report' );
				$job['log'][] = sprintf(
					/* translators: 1: max turns number, 2: source note like (wp-config) or (default) */
					__( 'AI max turns: %1$d %2$s', 'shambix-growth-console' ),
					(int) SHAMGRCO_Settings::claude_max_turns(),
					defined( 'SHAMGRCO_CLAUDE_MAX_TURNS' ) ? __( '(wp-config)', 'shambix-growth-console' ) : __( '(default)', 'shambix-growth-console' )
				);
				return true;
			case 'ai_turn':
				return self::exec_ai_turn( 'report', $job );
			case 'ask_turn':
				return self::exec_ai_turn( 'ask', $job );
			case 'profile_turn':
				return self::exec_ai_turn( 'profile', $job );
		}
		throw new Exception(
			esc_html(
				sprintf(
					/* translators: %s: step slug */
					__( 'Unknown step %s', 'shambix-growth-console' ),
					$step
				)
			)
		);
	}

	/**
	 * Last successful segment durations (seconds).
	 *
	 * @return array{data:int,keywords:int,ai:int}
	 */
	public static function get_durations() {
		$d = get_option( self::DURATIONS_OPT, array() );
		if ( ! is_array( $d ) ) {
			$d = array();
		}
		return array(
			'data'     => isset( $d['data'] ) ? max( 0, (int) $d['data'] ) : 0,
			'keywords' => isset( $d['keywords'] ) ? max( 0, (int) $d['keywords'] ) : 0,
			'ai'       => isset( $d['ai'] ) ? max( 0, (int) $d['ai'] ) : 0,
		);
	}

	/**
	 * Which timing bucket a finished/partial step belongs to.
	 *
	 * @param array  $job
	 * @param string $step
	 * @return string|null data|keywords|ai
	 */
	private static function segment_for_step( $job, $step ) {
		$type = isset( $job['type'] ) ? $job['type'] : '';
		if ( in_array( $type, array( 'ask', 'profile', 'rebuild' ), true ) ) {
			return null;
		}
		if ( 'ai' === $type ) {
			return 'ai';
		}
		if ( 'keywords' === $step ) {
			return ! empty( $job['kw_full'] ) ? 'keywords' : 'data';
		}
		if ( in_array( $step, array( 'ai_start', 'ai_turn' ), true ) ) {
			return 'ai';
		}
		if ( 'build' === $step ) {
			$i     = isset( $job['i'] ) ? (int) $job['i'] : 0;
			$steps = isset( $job['steps'] ) && is_array( $job['steps'] ) ? $job['steps'] : array();
			$done  = array_slice( $steps, 0, max( 0, $i ) );
			if ( in_array( 'ai_start', $done, true ) || in_array( 'ai_turn', $done, true ) ) {
				return 'ai';
			}
			return 'data';
		}
		return 'data';
	}

	/**
	 * Accrue wall time since seg_step_t0 into the step's segment.
	 *
	 * @param array  $job
	 * @param string $step
	 * @param bool   $keep_t0 reset timer for the next chunk of the same step when true.
	 */
	private static function accrue_segment( &$job, $step, $keep_t0 = true ) {
		if ( empty( $job['seg_step_t0'] ) ) {
			$job['seg_step_t0'] = time();
			return;
		}
		$elapsed = max( 0, time() - (int) $job['seg_step_t0'] );
		if ( $keep_t0 ) {
			$job['seg_step_t0'] = time();
		} else {
			unset( $job['seg_step_t0'] );
		}
		$seg = self::segment_for_step( $job, $step );
		if ( ! $seg || $elapsed < 1 ) {
			return;
		}
		if ( empty( $job['seg_acc'] ) || ! is_array( $job['seg_acc'] ) ) {
			$job['seg_acc'] = array( 'data' => 0, 'keywords' => 0, 'ai' => 0 );
		}
		$job['seg_acc'][ $seg ] = (int) ( isset( $job['seg_acc'][ $seg ] ) ? $job['seg_acc'][ $seg ] : 0 ) + $elapsed;
	}

	/**
	 * Persist last-run segment durations from a completed refresh/ai job.
	 *
	 * @param array $job
	 */
	public static function save_durations_from_job( $job ) {
		$type = isset( $job['type'] ) ? $job['type'] : '';
		if ( ! in_array( $type, array( 'refresh', 'ai' ), true ) ) {
			return;
		}
		$acc = isset( $job['seg_acc'] ) && is_array( $job['seg_acc'] ) ? $job['seg_acc'] : array();
		$cur = self::get_durations();
		if ( 'ai' === $type ) {
			$total     = max( 1, time() - (int) $job['started'] );
			$cur['ai'] = ! empty( $acc['ai'] ) ? (int) $acc['ai'] : $total;
		} else {
			if ( ! empty( $acc['data'] ) ) {
				$cur['data'] = (int) $acc['data'];
			}
			if ( ! empty( $acc['keywords'] ) && ! empty( $job['kw_full'] ) ) {
				$cur['keywords'] = (int) $acc['keywords'];
			}
			if ( ! empty( $acc['ai'] ) ) {
				$cur['ai'] = (int) $acc['ai'];
			}
		}
		update_option( self::DURATIONS_OPT, $cur, false );
	}

	/**
	 * Sync dashboard build (salvage / one-shot). Chunked Refresh uses step_build().
	 *
	 * @return true
	 */
	public static function build() {
		self::assert_profile_ready_for_build();
		self::ensure_baseline_pre();
		$d = ( new SHAMGRCO_Builder() )->build();
		if ( is_wp_error( $d ) ) {
			throw new Exception( esc_html( $d->get_error_message() ) );
		}
		self::ensure_baseline_post( $d );
		SHAMGRCO_Store::put( 'dashboard', $d );
		update_option( 'shamgrco_last_built', time(), false );
		self::clear_build_scratch();
		return true;
	}

	/** Drop chunked-build scratch files (cancel / fatal / new job / success). */
	private static function clear_build_scratch() {
		if ( ! class_exists( 'SHAMGRCO_Store' ) ) {
			return;
		}
		SHAMGRCO_Store::delete( '_build_paths' );
		SHAMGRCO_Store::delete( '_build_path_status' );
	}

	/**
	 * Deadline-chunked build: resolve path_status in batches across AJAX polls, then assemble.
	 *
	 * @param array $job
	 * @param int   $deadline Unix time.
	 * @return bool True when fully done.
	 */
	private static function step_build( &$job, $deadline ) {
		self::assert_profile_ready_for_build();
		$cursor     = ( isset( $job['cursor'] ) && is_array( $job['cursor'] ) ) ? $job['cursor'] : array();
		$has_phase  = isset( $cursor['phase'] );
		$phase      = $has_phase ? (string) $cursor['phase'] : 'status';
		$offset     = isset( $cursor['offset'] ) ? max( 0, (int) $cursor['offset'] ) : 0;
		$batch      = 50;

		if ( 'status' === $phase ) {
			$keys = SHAMGRCO_Store::get( '_build_paths' );
			// Fresh build step (no cursor phase) must not reuse leftover paths from a cancelled run.
			if ( ! $has_phase || ! is_array( $keys ) || ! $keys ) {
				$keys = SHAMGRCO_Builder::collect_status_paths();
				SHAMGRCO_Store::put( '_build_paths', array_values( $keys ) );
				SHAMGRCO_Store::put( '_build_path_status', array() );
				$offset = 0;
			}
			$map = SHAMGRCO_Store::get( '_build_path_status', array() );
			if ( ! is_array( $map ) ) {
				$map = array();
			}
			$total = count( $keys );
			while ( $offset < $total && time() < $deadline ) {
				$slice = array_slice( $keys, $offset, $batch );
				if ( ! $slice ) {
					break;
				}
				$part = SHAMGRCO_Collector::path_status_map( $slice );
				foreach ( $part as $pk => $st ) {
					$map[ $pk ] = $st;
				}
				$offset += count( $slice );
				$job['progress'] = sprintf(
					/* translators: 1: resolved count, 2: total paths */
					__( 'Checking pages %1$d / %2$d', 'shambix-growth-console' ),
					min( $offset, $total ),
					$total
				);
				// Persist often so a fatal mid-batch keeps progress.
				SHAMGRCO_Store::put( '_build_path_status', $map );
				if ( time() >= $deadline ) {
					break;
				}
			}
			if ( $offset < $total ) {
				$job['cursor'] = array(
					'phase'  => 'status',
					'offset' => $offset,
				);
				return false;
			}
			SHAMGRCO_Store::delete( '_build_paths' );
			$job['cursor'] = array(
				'phase'  => 'assemble',
				'offset' => 0,
			);
			$phase = 'assemble';
			if ( time() >= $deadline ) {
				$job['progress'] = __( 'Building dashboard', 'shambix-growth-console' );
				return false;
			}
		}

		if ( 'assemble' === $phase ) {
			$job['progress'] = __( 'Building dashboard', 'shambix-growth-console' );
			self::ensure_baseline_pre();
			$pre = SHAMGRCO_Store::get( '_build_path_status', array() );
			// Empty/corrupt pre → null so Builder resolves inline instead of shipping empty path_status.
			$d = ( new SHAMGRCO_Builder() )->build( ( is_array( $pre ) && $pre ) ? $pre : null );
			if ( is_wp_error( $d ) ) {
				self::clear_build_scratch();
				unset( $job['cursor'] );
				throw new Exception( esc_html( $d->get_error_message() ) );
			}
			self::ensure_baseline_post( $d );
			SHAMGRCO_Store::put( 'dashboard', $d );
			update_option( 'shamgrco_last_built', time(), false );
			self::clear_build_scratch();
			unset( $job['cursor'], $job['progress'] );
			return true;
		}

		unset( $job['cursor'] );
		return true;
	}

	/** @throws Exception */
	private static function assert_profile_ready_for_build() {
		if ( class_exists( 'SHAMGRCO_Profiles' ) && (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) >= 2 ) {
			$pid = SHAMGRCO_Profiles::current();
			if ( ! $pid ) {
				$pid = SHAMGRCO_Profiles::default_id();
			}
			if ( $pid && ! SHAMGRCO_Profiles::is_ready( $pid ) ) {
				throw new Exception( esc_html__( 'Profile is not ready. Open Profiles and finish AI profiling first.', 'shambix-growth-console' ) );
			}
		}
	}

	/**
	 * Pre-build: persist change_date + "Growth Console Activated" milestone when missing.
	 * Activated date = site "today" (install / first build day). Builder reads model live.
	 */
	private static function ensure_baseline_pre() {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return;
		}
		$pid = SHAMGRCO_Profiles::current();
		if ( ! $pid ) {
			$pid = SHAMGRCO_Profiles::default_id();
		}
		if ( ! $pid || ! SHAMGRCO_Profiles::exists( $pid ) ) {
			return;
		}
		$model = SHAMGRCO_Profiles::read_model( $pid );
		if ( ! is_array( $model ) ) {
			return;
		}
		$changed = false;
		$today   = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::today()->format( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$date    = isset( $model['change_date'] ) ? trim( (string) $model['change_date'] ) : '';
		if ( '' === $date ) {
			$model['change_date'] = $today;
			$changed              = true;
		}
		$ms = isset( $model['milestones'] ) ? (string) $model['milestones'] : '';
		if ( false === stripos( $ms, 'Growth Console Activated' ) ) {
			$act                  = self::activation_date_from_model( $model );
			$act                  = $act ? $act : $today;
			$line                 = $act . ' | Growth Console Activated';
			$model['milestones']  = '' === trim( $ms ) ? $line : ( rtrim( $ms ) . "\n" . $line );
			$changed              = true;
		}
		if ( $changed ) {
			SHAMGRCO_Profiles::write_model( $pid, $model );
		}
	}

	/**
	 * Plugin install / first-activation day from milestones, else change_date.
	 *
	 * @param array $model profile model
	 * @return string Y-m-d or ''
	 */
	private static function activation_date_from_model( $model ) {
		if ( ! is_array( $model ) ) {
			return '';
		}
		$ms = isset( $model['milestones'] ) ? (string) $model['milestones'] : '';
		foreach ( preg_split( '/\r?\n/', $ms ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || false === stripos( $line, 'Growth Console Activated' ) ) {
				continue;
			}
			if ( preg_match( '/(\d{4}-\d{2}-\d{2})/', $line, $m ) ) {
				return $m[1];
			}
		}
		$cd = isset( $model['change_date'] ) ? trim( (string) $model['change_date'] ) : '';
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $cd ) ? $cd : '';
	}

	/**
	 * Post-build: recompute kpi_baseline from activation + stored GSC daily rows.
	 * Overview UI for this panel is parked (duplicated At a glance absolutes); keep computing for a later redesign.
	 * Baseline window = 28 calendar days before install (Activated milestone).
	 * Compared to current last-28. Payload only once last-28 is fully after activation.
	 *
	 * @param array $d dashboard payload (by ref)
	 */
	private static function ensure_baseline_post( &$d ) {
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) || ! is_array( $d ) ) {
			return;
		}
		unset( $d['baseline'] );
		$pid = SHAMGRCO_Profiles::current();
		if ( ! $pid ) {
			$pid = SHAMGRCO_Profiles::default_id();
		}
		if ( ! $pid || ! SHAMGRCO_Profiles::exists( $pid ) ) {
			return;
		}
		$model = SHAMGRCO_Profiles::read_model( $pid );
		$at    = self::activation_date_from_model( is_array( $model ) ? $model : array() );
		if ( ! $at ) {
			return;
		}
		$kpi = class_exists( 'SHAMGRCO_Store' ) ? SHAMGRCO_Store::get( 'kpi_data' ) : null;
		if ( ! is_array( $kpi ) || empty( $kpi['gsc_daily'] ) || ! is_array( $kpi['gsc_daily'] ) ) {
			return;
		}
		try {
			$at_dt = new DateTimeImmutable( $at, wp_timezone() );
		} catch ( Exception $e ) {
			return;
		}
		$start = $at_dt->modify( '-28 days' )->format( 'Y-m-d' );
		$end   = ( new DateTimeImmutable( $at, wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );

		// Need a full post-install last-28 before "since baseline" is meaningful.
		$l28_start = ( isset( $d['ranges']['last28'][0] ) ) ? (string) $d['ranges']['last28'][0] : '';
		if ( ! $l28_start || $l28_start < $at ) {
			return;
		}

		$clicks = 0;
		$impr   = 0;
		$seen   = array();
		foreach ( $kpi['gsc_daily'] as $row ) {
			if ( ! is_array( $row ) || empty( $row['d'] ) ) {
				continue;
			}
			if ( $row['d'] < $start || $row['d'] > $end ) {
				continue;
			}
			$clicks            += isset( $row['c'] ) ? (int) $row['c'] : 0;
			$impr              += isset( $row['i'] ) ? (int) $row['i'] : 0;
			$seen[ $row['d'] ] = 1;
		}
		if ( count( $seen ) < 14 ) {
			return;
		}

		$hub_map = self::baseline_page_hubs();
		$svc     = 0;
		foreach ( isset( $kpi['gsc_svc_daily'] ) && is_array( $kpi['gsc_svc_daily'] ) ? $kpi['gsc_svc_daily'] : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['d'] ) || $row['d'] < $start || $row['d'] > $end ) {
				continue;
			}
			$page = isset( $row['page'] ) ? (string) $row['page'] : '';
			$hub  = isset( $hub_map[ $page ] ) ? $hub_map[ $page ] : '';
			if ( 'home' === $hub ) {
				continue;
			}
			$svc += isset( $row['i'] ) ? (int) $row['i'] : 0;
		}

		$labels = array();
		foreach ( isset( $d['kpis'] ) ? (array) $d['kpis'] : array() as $k ) {
			if ( is_array( $k ) && ! empty( $k['id'] ) ) {
				$labels[ (string) $k['id'] ] = isset( $k['label'] ) ? (string) $k['label'] : (string) $k['id'];
			}
		}
		// Buyer-intent and leads need query/event slices for that historical window; those are only pulled for rolling ranges.
		$vals = array(
			'clicks' => $clicks,
			'impr'   => $impr,
			'buyer'  => null,
			'svc'    => $svc,
			'leads'  => null,
		);
		$thin = array(
			'at'            => $at,
			'ref'           => 'activation_prev28',
			'compare_range' => array( $start, $end ),
			'kpis'          => array(),
		);
		foreach ( array( 'clicks', 'impr', 'buyer', 'svc', 'leads' ) as $id ) {
			$thin['kpis'][] = array(
				'id'    => $id,
				'label' => isset( $labels[ $id ] ) ? $labels[ $id ] : $id,
				'v'     => $vals[ $id ],
			);
		}

		SHAMGRCO_Profiles::put_blob( $pid, 'kpi_baseline', $thin );
		if ( class_exists( 'SHAMGRCO_Store' ) ) {
			SHAMGRCO_Store::put( 'kpi_baseline', $thin );
		}
		$d['baseline'] = $thin;
	}

	/**
	 * Drop Since baseline from a dashboard payload until last-28 is fully after install.
	 * Also fills baseline from the profile blob when the baked payload omitted it.
	 *
	 * @param array $d dashboard payload (by ref)
	 */
	public static function sanitize_dashboard_baseline( &$d ) {
		if ( ! is_array( $d ) || ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			unset( $d['baseline'] );
			return;
		}
		$pid = SHAMGRCO_Profiles::current();
		if ( ! $pid ) {
			$pid = SHAMGRCO_Profiles::default_id();
		}
		$model = ( $pid && SHAMGRCO_Profiles::exists( $pid ) ) ? SHAMGRCO_Profiles::read_model( $pid ) : array();
		$at    = self::activation_date_from_model( is_array( $model ) ? $model : array() );
		$l28_0 = ( isset( $d['ranges']['last28'][0] ) ) ? (string) $d['ranges']['last28'][0] : '';
		if ( ! $at || ! $l28_0 || $l28_0 < $at ) {
			unset( $d['baseline'] );
			return;
		}
		if ( empty( $d['baseline']['kpis'] ) && $pid ) {
			$bl = SHAMGRCO_Profiles::get_blob( $pid, 'kpi_baseline' );
			if ( is_array( $bl ) && ! empty( $bl['kpis'] ) ) {
				$d['baseline'] = $bl;
			}
		}
		if ( empty( $d['baseline']['kpis'] ) ) {
			unset( $d['baseline'] );
		}
	}

	/**
	 * Path → hub key from the active profile hubs (home pages excluded from service-page totals).
	 *
	 * @return array<string,string>
	 */
	private static function baseline_page_hubs() {
		$map = array();
		if ( ! class_exists( 'SHAMGRCO_Settings' ) ) {
			return $map;
		}
		foreach ( SHAMGRCO_Settings::hubs() as $key => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			foreach ( SHAMGRCO_Profiles::hub_paths( $h, true ) as $u ) {
				$path = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path( $u ) : (string) $u;
				if ( '' !== $path ) {
					$map[ $path ] = (string) $key;
				}
			}
		}
		return $map;
	}

	/* ---------------------------------------------------------------- AJAX */
	private static function guard() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'forbidden', 'shambix-growth-console' ), 403 );
		}
	}

	public static function public_job( $job ) {
		if ( ! $job || ! is_array( $job ) ) {
			return null;
		}
		if ( ! empty( $job['profile_id'] ) && class_exists( 'SHAMGRCO_Profiles' ) ) {
			SHAMGRCO_Profiles::set_current( $job['profile_id'] );
		}
		$steps  = isset( $job['steps'] ) && is_array( $job['steps'] ) ? $job['steps'] : array();
		$n      = count( $steps );
		$i      = isset( $job['i'] ) ? (int) $job['i'] : 0;
		$label  = ( $i < $n && isset( $steps[ $i ] ) ) ? $steps[ $i ] : '';
		$labels = self::labels();
		$log    = isset( $job['log'] ) && is_array( $job['log'] ) ? $job['log'] : array();
		$warns  = isset( $job['warnings'] ) && is_array( $job['warnings'] ) ? $job['warnings'] : array();
		$out    = array(
			'id'       => isset( $job['id'] ) ? $job['id'] : '',
			'type'     => isset( $job['type'] ) ? $job['type'] : '',
			'status'   => isset( $job['status'] ) ? $job['status'] : '',
			'error'    => isset( $job['error'] ) && null !== $job['error'] ? (string) $job['error'] : '',
			'warnings' => array_values( array_map( 'strval', $warns ) ),
			'log'      => array_values( array_map( 'strval', array_slice( $log, -25 ) ) ),
			'pct'      => $n ? (int) floor( $i / $n * 100 ) : 0,
			'step'     => isset( $labels[ $label ] ) ? $labels[ $label ] : $label,
			'progress' => isset( $job['progress'] ) ? (string) $job['progress'] : '',
			'updated'  => isset( $job['updated'] ) ? $job['updated'] : 0,
			'mode'     => isset( $job['mode'] ) ? $job['mode'] : '',
			'profile_id' => isset( $job['profile_id'] ) ? $job['profile_id'] : '',
			'with_ai'  => in_array( 'ai_turn', $steps, true ),
			'force_kw' => ! empty( $job['force_kw'] ) || ! empty( $job['kw_full'] ),
			'pending_question' => isset( $job['pending_question'] ) ? $job['pending_question'] : '',
			'pending_ask'      => ( isset( $job['pending_ask'] ) && is_array( $job['pending_ask'] ) ) ? array(
				'question' => isset( $job['pending_ask']['question'] ) ? (string) $job['pending_ask']['question'] : '',
				'options'  => isset( $job['pending_ask']['options'] ) && is_array( $job['pending_ask']['options'] )
					? array_values( array_map( 'strval', $job['pending_ask']['options'] ) )
					: array(),
				'note'     => isset( $job['pending_ask']['note'] ) ? (string) $job['pending_ask']['note'] : '',
			) : null,
		);
		if ( 'error' === $job['status'] && ! empty( $job['error_links'] ) && is_array( $job['error_links'] ) ) {
			$out['error_links'] = array_map( 'esc_url_raw', $job['error_links'] );
		}
		if ( 'done' === $job['status'] && in_array( $job['type'], array( 'refresh', 'ai' ), true ) ) {
			$out['durations'] = self::get_durations();
		}
		if ( 'ask' === $job['type'] ) {
			$c                 = SHAMGRCO_Store::get( 'conv_ask', array() );
			$out['transcript'] = isset( $c['transcript'] ) ? $c['transcript'] : array();
		}
		if ( 'profile' === $job['type'] ) {
			$c                 = SHAMGRCO_Store::get( 'conv_profile', array() );
			$out['transcript'] = isset( $c['transcript'] ) ? $c['transcript'] : array();
			if ( ! empty( $job['edit_flash'] ) && is_array( $job['edit_flash'] ) ) {
				$out['edit_flash'] = $job['edit_flash'];
			}
		}
		if ( 'ai' === $job['type'] && 'waiting_user' === $job['status'] ) {
			$c                 = SHAMGRCO_Store::get( 'conv_report', array() );
			$out['transcript'] = isset( $c['transcript'] ) ? $c['transcript'] : array();
		}
		if ( class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled() ) {
			$st = SHAMGRCO_Cloud::ui_status( false );
			if ( ! empty( $st['connected'] ) && null !== $st['balance'] ) {
				$out['cloud_balance'] = (int) $st['balance'];
			}
		}
		return $out;
	}

	public static function ajax_start() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard() via check_ajax_referer
		$type = sanitize_key( wp_unslash( isset( $_POST['type'] ) ? $_POST['type'] : '' ) );
		$opts = array(
			'with_ai'    => ! empty( $_POST['with_ai'] ),
			'force_kw'   => ! empty( $_POST['force_kw'] ),
			'override'   => ! empty( $_POST['override'] ),
			// Dashboard starts warn once when the balance is low; the user can confirm and resend with low_ok.
			'warn_low_credits' => empty( $_POST['low_ok'] ),
			'question'   => sanitize_textarea_field( wp_unslash( isset( $_POST['question'] ) ? $_POST['question'] : '' ) ),
			'profile_id' => isset( $_POST['profile_id'] ) ? sanitize_key( wp_unslash( $_POST['profile_id'] ) ) : '',
			'mode'       => isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( 'ask' === $type && '' === trim( $opts['question'] ) ) {
			wp_send_json_error( __( 'Type a question first.', 'shambix-growth-console' ) );
		}
		$job = self::create( $type, $opts );
		if ( is_wp_error( $job ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::job_event(
					array(
						'type'       => $type,
						'mode'       => isset( $opts['mode'] ) ? $opts['mode'] : '',
						'profile_id' => isset( $opts['profile_id'] ) ? $opts['profile_id'] : '',
						'force_kw'   => ! empty( $opts['force_kw'] ),
						'steps'      => ! empty( $opts['with_ai'] ) ? array( 'ai_turn' ) : array(),
						'error'      => $job->get_error_message(),
						'log'        => array( $job->get_error_message() ),
					),
					false,
					sprintf(
						/* translators: 1: job type, 2: error message */
						__( 'Could not start %1$s: %2$s', 'shambix-growth-console' ),
						$type ? $type : 'job',
						$job->get_error_message()
					),
					$job->get_error_code() ? $job->get_error_code() : 'start_refused'
				);
			}
			if ( 'shamgrco_low_credits' === $job->get_error_code() ) {
				wp_send_json_error(
					array(
						'message' => $job->get_error_message(),
						'code'    => 'low_credits',
						'links'   => array(
							'credits' => class_exists( 'SHAMGRCO_Cloud' ) ? esc_url_raw( SHAMGRCO_Cloud::portal_credits_url() ) : '',
							'guide'   => class_exists( 'SHAMGRCO_Help' ) ? esc_url_raw( SHAMGRCO_Help::url( 'credits' ) ) : '',
						),
					)
				);
			}
			wp_send_json_error( $job->get_error_message() );
		}
		wp_send_json_success( self::public_job( $job ) );
	}

	public static function ajax_step() {
		self::guard();
		try {
			$pub = self::public_job( self::run() );
			if ( ! $pub ) {
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add(
						'job',
						false,
						'no_job',
						__( 'Job step called with no active job', 'shambix-growth-console' ),
						null,
						null,
						array(
							'method'   => 'JOB',
							'url'      => 'job/step',
							'activity' => 'refresh',
						)
					);
				}
				wp_send_json_error( __( 'No active job. Start again from the dashboard.', 'shambix-growth-console' ) );
			}
			wp_send_json_success( $pub );
		} catch ( Throwable $e ) {
			self::php_error_log(
				sprintf(
					'ajax_step crash: %s in %s:%d',
					$e->getMessage(),
					$e->getFile(),
					(int) $e->getLine()
				)
			);
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add(
					'job',
					false,
					'ajax_step',
					__( 'Job step crashed', 'shambix-growth-console' ) . ': ' . $e->getMessage(),
					null,
					$e->getMessage(),
					array(
						'method'   => 'JOB',
						'url'      => 'job/step',
						'activity' => 'refresh',
					)
				);
			}
			wp_send_json_error( $e->getMessage() ? $e->getMessage() : __( 'Job step failed.', 'shambix-growth-console' ) );
		}
	}

	public static function ajax_status() {
		self::guard();
		wp_send_json_success( self::public_job( self::current() ) );
	}

	public static function ajax_cancel() {
		self::guard();
		$job = self::current();
		if ( $job && in_array( $job['status'], array( 'running', 'waiting_user' ), true ) ) {
			$job['status'] = 'error';
			$job['error']  = __( 'Cancelled.', 'shambix-growth-console' );
			$job['log'][]  = __( 'Cancelled by user.', 'shambix-growth-console' );
			unset( $job['pending_question'], $job['pending_ask'], $job['pending_tool_use_id'], $job['pending_prior_results'], $job['pending_skipped_results'], $job['cursor'], $job['progress'] );
			self::save( $job );
			if ( isset( $job['type'] ) && 'profile' === $job['type'] ) {
				self::maybe_flash_profile_job( $job, false );
			}
		}
		self::clear_build_scratch();
		delete_transient( self::LOCK );
		wp_send_json_success( self::public_job( $job ) );
	}

	/**
	 * Conversation blob key for a job type that can pause on ask_user.
	 *
	 * @param string $type Job type.
	 * @return string
	 */
	public static function conv_key_for_type( $type ) {
		if ( 'profile' === $type ) {
			return 'conv_profile';
		}
		if ( 'ai' === $type ) {
			return 'conv_report';
		}
		return 'conv_ask';
	}

	/** Resume a waiting_user profile/analysis job with the user's answer. */
	public static function ajax_answer() {
		self::guard();
		$job = self::current();
		if ( ! $job || 'waiting_user' !== $job['status'] ) {
			wp_send_json_error( __( 'No job is waiting for an answer.', 'shambix-growth-console' ) );
		}
		$answer = sanitize_textarea_field( wp_unslash( isset( $_POST['answer'] ) ? $_POST['answer'] : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard()
		if ( '' === trim( $answer ) ) {
			wp_send_json_error( __( 'Pick an option or type an answer first.', 'shambix-growth-console' ) );
		}
		$tool_id = isset( $job['pending_tool_use_id'] ) ? $job['pending_tool_use_id'] : '';
		if ( ! $tool_id ) {
			wp_send_json_error( __( 'Missing tool_use id; cancel and restart the job.', 'shambix-growth-console' ) );
		}
		if ( ! empty( $job['profile_id'] ) && class_exists( 'SHAMGRCO_Profiles' ) ) {
			SHAMGRCO_Profiles::set_current( $job['profile_id'] );
		}
		$conv_key = self::conv_key_for_type( isset( $job['type'] ) ? $job['type'] : '' );
		$conv     = SHAMGRCO_Store::get( $conv_key );
		if ( ! is_array( $conv ) ) {
			wp_send_json_error( __( 'Conversation state lost; cancel and restart.', 'shambix-growth-console' ) );
		}
		$conv['messages'][]   = array(
			'role'    => 'user',
			'content' => array_merge(
				isset( $job['pending_prior_results'] ) && is_array( $job['pending_prior_results'] ) ? $job['pending_prior_results'] : array(),
				array(
					array( 'type' => 'tool_result', 'tool_use_id' => $tool_id, 'content' => $answer ),
				),
				isset( $job['pending_skipped_results'] ) && is_array( $job['pending_skipped_results'] ) ? $job['pending_skipped_results'] : array()
			),
		);
		$conv['transcript'][] = array( 'role' => 'user', 'text' => $answer );
		SHAMGRCO_Store::put( $conv_key, $conv );
		unset( $job['pending_question'], $job['pending_ask'], $job['pending_tool_use_id'], $job['pending_prior_results'], $job['pending_skipped_results'] );
		$job['status']       = 'running';
		$job['seg_step_t0']  = time();
		$job['log'][]        = __( 'Answer received; continuing.', 'shambix-growth-console' );
		self::save( $job );
		delete_transient( self::LOCK );
		wp_send_json_success( self::public_job( self::run() ) );
	}

	/**
	 * Hard-stop AI jobs when Cloud balance cannot cover a minimum viable run.
	 * Ceiling ≈ max_tokens/1000 credits per turn (matches Worker CREDITS_PER_1K default 1).
	 * Requires at least 2 turns of headroom (publish_report + publish_plan path).
	 *
	 * @param string $kind ai|ask|profile|analysis
	 * @return true|WP_Error
	 */
	private static function assert_ai_credits( $kind, $warn_low = false ) {
		if ( 'direct' === SHAMGRCO_Settings::ai_mode() || ! class_exists( 'SHAMGRCO_Cloud' ) || ! SHAMGRCO_Cloud::enabled() ) {
			return true;
		}
		$st = SHAMGRCO_Cloud::ui_status( true );
		if ( empty( $st['connected'] ) || null === $st['balance'] ) {
			// Cannot verify; let the job try (Worker still enforces per turn).
			return true;
		}
		$bal     = (int) $st['balance'];
		$ceiling = max( 1, (int) ceil( SHAMGRCO_Settings::claude_max_tokens() / 1000 ) );
		// Ask = one turn; analysis / profile need headroom for Overview + plan (or multi-turn build).
		$min_full = 2 * $ceiling;
		$portal   = ! empty( $st['portal'] ) ? $st['portal'] : SHAMGRCO_Cloud::portal_credits_url();
		if ( $bal < $ceiling ) {
			return new WP_Error(
				'shamgrco_credits',
				sprintf(
					/* translators: 1: credits needed, 2: current balance, 3: portal URL */
					__( 'Not enough Growth Cloud credits to start AI (need about %1$d for one turn, balance %2$d). Buy credits: %3$s', 'shambix-growth-console' ),
					$ceiling,
					$bal,
					$portal
				)
			);
		}
		$needs_full = in_array( (string) $kind, array( 'ai', 'analysis', 'profile' ), true );
		if ( $needs_full && $bal < $min_full ) {
			return new WP_Error(
				'shamgrco_credits',
				sprintf(
					/* translators: 1: credits needed, 2: current balance, 3: portal URL */
					__( 'Not enough Growth Cloud credits for a full analysis (need about %1$d for Overview + Action plan, balance %2$d). Buy credits: %3$s', 'shambix-growth-console' ),
					$min_full,
					$bal,
					$portal
				)
			);
		}
		$warn_below = class_exists( 'SHAMGRCO_Wizard' ) ? (int) SHAMGRCO_Wizard::MIN_CREDITS : 100;
		if ( $warn_low && $needs_full && $bal < $warn_below ) {
			return new WP_Error(
				'shamgrco_low_credits',
				sprintf(
					/* translators: 1: current credit balance, 2: credits a full run can need */
					__( 'You have %1$d credits left. A full AI run can use about %2$d credits. If your credits run out halfway, the run stops and the credits already used are not refunded, because the AI has already done that work. We recommend adding credits before you continue. Continue anyway?', 'shambix-growth-console' ),
					$bal,
					$warn_below
				)
			);
		}
		$recommended = max( $min_full, (int) ceil( SHAMGRCO_Settings::claude_max_turns() * $ceiling * 0.5 ) );
		if ( $bal < $recommended && class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add(
				'claude',
				true,
				'shamgrco_credits_thin',
				'Thin credit balance for ' . $kind . ' (balance ' . $bal . ', recommended ~' . $recommended . ')',
				array( 'balance' => $bal, 'recommended' => $recommended, 'kind' => $kind ),
				null
			);
		}
		return true;
	}

	/**
	 * One AI advisor turn with soft retry when Cloud attest mismatches.
	 * Re-bind runs on the next AJAX step (fresh PHP request) so the Worker challenge can complete.
	 *
	 * @param string $mode report|ask|profile
	 * @param array  $job
	 * @return bool true when the AI pipeline for this mode finished this turn path
	 */
	private static function exec_ai_turn( $mode, &$job ) {
		if ( ! empty( $job['cloud_rebind'] ) && class_exists( 'SHAMGRCO_Cloud' ) ) {
			unset( $job['cloud_rebind'] );
			$job['log'][] = __( '↻ Re-binding Growth Cloud site…', 'shambix-growth-console' );
			self::save( $job );
			$en = SHAMGRCO_Cloud::reenroll();
			if ( is_wp_error( $en ) ) {
				throw new Exception( esc_html( $en->get_error_message() ) );
			}
			$job['cloud_bound_checked'] = 1;
			$job['log'][]               = __( '✓ Site re-bound; retrying AI…', 'shambix-growth-console' );
			self::save( $job );
		} elseif (
			empty( $job['cloud_bound_checked'] )
			&& class_exists( 'SHAMGRCO_Cloud' )
			&& SHAMGRCO_Cloud::enabled()
			&& ! SHAMGRCO_Cloud::skip_attest()
		) {
			// Ask/profile have no ai_start: bind on its own AJAX tick before the long AI call.
			$job['cloud_bound_checked'] = 1;
			$job['log'][]               = __( 'Checking Growth Cloud site binding…', 'shambix-growth-console' );
			self::save( $job );
			$bound = SHAMGRCO_Cloud::ensure_bound();
			if ( is_wp_error( $bound ) ) {
				throw new Exception( esc_html( $bound->get_error_message() ) );
			}
			$job['log'][] = __( '✓ Growth Cloud site binding checked', 'shambix-growth-console' );
			self::save( $job );
			return false;
		}
		try {
			return SHAMGRCO_Advisor::step( $mode, $job );
		} catch ( Exception $e ) {
			$msg   = $e->getMessage();
			$tries = isset( $job['cloud_rebind_tries'] ) ? (int) $job['cloud_rebind_tries'] : 0;
			if ( class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::is_attest_message( $msg ) && $tries < 2 ) {
				$job['cloud_rebind']       = 1;
				$job['cloud_rebind_tries'] = $tries + 1;
				$job['log'][]             = __( '↻ Site binding mismatch; will re-bind on the next step and retry AI automatically…', 'shambix-growth-console' );
				self::save( $job );
				return false;
			}
			throw $e;
		}
	}

	/** True when the raw error text means the Growth Cloud balance ran out. */
	private static function is_credits_error( $raw ) {
		$low = strtolower( (string) $raw );
		return false !== strpos( $low, 'insufficient' ) || false !== strpos( $low, 'not enough growth cloud credits' ) || false !== strpos( $low, 'shamgrco_credits' );
	}

	/** Map raw API/exception text into a clearer job error for the regeneration log. */
	private static function friendly_ai_error( $raw ) {
		$raw = (string) $raw;
		// Decode accidental HTML entities (e.g. Exception was esc_html'd before display).
		$raw = html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( class_exists( 'SHAMGRCO_Cloud' ) && ( preg_match( '/<\s*(!DOCTYPE|html|script|style)\b/i', $raw ) || false !== stripos( $raw, 'Service Unavailable' ) ) ) {
			$raw = SHAMGRCO_Cloud::summarize_http_body( $raw, 503 );
		}
		$low = strtolower( $raw );
		if ( false !== strpos( $low, 'tool_choice' ) && ( false !== strpos( $low, '"tool"' ) || false !== strpos( $low, 'type "tool"' ) || false !== strpos( $low, 'not supported for this model' ) ) ) {
			return __( 'AI hit a turn limit while finishing the report. Regenerate AI advice to continue (a full new analysis).', 'shambix-growth-console' );
		}
		if ( self::is_credits_error( $raw ) ) {
			$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : 'https://growthcloud.shambix.com';
			$guide  = class_exists( 'SHAMGRCO_Help' ) ? SHAMGRCO_Help::url( 'credits' ) : admin_url( 'admin.php?page=shamgrco-help#credits' );
			return sprintf(
				/* translators: 1: Growth Cloud portal URL, 2: Help page URL (credits guide) */
				__( "You don't have enough credits to complete this operation. Please add more credits: %1\$s. How many credits do you need? See the credits guide: %2\$s. Turns already completed were charged.", 'shambix-growth-console' ),
				$portal,
				$guide
			);
		}
		if ( false !== strpos( $low, 'attest' ) || false !== strpos( $low, 'not bound' ) || false !== strpos( $low, 'not enrolled' ) || false !== strpos( $low, 'site binding' ) ) {
			return __( 'Growth Cloud site binding failed after automatic retries. Open Settings → Test Cloud connection (can be slow on shared hosting), then regenerate AI advice.', 'shambix-growth-console' );
		}
		if ( false !== strpos( $low, '503' ) || false !== strpos( $low, '502' ) || false !== strpos( $low, '504' ) || false !== strpos( $low, 'service unavailable' ) || false !== strpos( $low, 'gateway' ) ) {
			return __( 'Growth Cloud or the host returned a temporary gateway error (often shared-host overload). The plugin retries automatically; if it still fails, try again in a few minutes.', 'shambix-growth-console' );
		}
		if ( false !== strpos( $low, 'anthropic_bad_body' ) || false !== strpos( $low, 'unreadable' ) ) {
			return sprintf(
				/* translators: %s: raw error details */
				__( 'Growth Cloud got an unreadable reply from the AI provider (often a timeout or truncated response on a large publish step). Credits for that failed turn are usually not charged. Regenerate AI advice for a full new analysis; Overview advice is kept if publish_report already ran. Details: %s', 'shambix-growth-console' ),
				$raw
			);
		}
		if ( false !== strpos( $low, 'turn limit' ) ) {
			return $raw;
		}
		return $raw;
	}
}
