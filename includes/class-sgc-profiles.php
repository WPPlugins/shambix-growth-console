<?php
/**
 * Business/site profiles: model + plan + data scoped under the private store.
 * One default; multiple may be enabled. Site secrets stay in shamgrco_settings / shamgrco_google_oauth (not in profile export).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Profiles {
	const SCHEMA_OPT  = 'shamgrco_schema';
	const DEFAULT_OPT = 'shamgrco_profile_default';
	const SCHEMA      = 3;

	const MODEL_KEYS = array(
		'hubs', 'modifiers', 'audit_pages',
		'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo',
		'milestones', 'changelog', 'change_date', 'context', 'owner_constraints',
		'site_kind', 'catalog_mode', 'primary_lang', 'peer_sites',
	);

	const STORE_BLOBS = array(
		'kpi_data', 'kpi_work', 'kw_research', 'kw_work', 'site_audit', 'audit_work',
		'dashboard', 'conv_report', 'conv_ask', 'conv_profile',
	);

	/** @var string|null request-scoped active profile id */
	private static $current = null;

	public static function init() {
		self::maybe_migrate();
		add_action( 'admin_init', array( __CLASS__, 'handle_admin_actions' ) );
		add_action( 'wp_ajax_shamgrco_profile_export', array( __CLASS__, 'ajax_export' ) );
		add_action( 'wp_ajax_shamgrco_profile_export_blank', array( __CLASS__, 'ajax_export_blank' ) );
		add_action( 'wp_ajax_shamgrco_dismiss_profile_flash', array( __CLASS__, 'ajax_dismiss_profile_flash' ) );
		add_action( 'wp_ajax_shamgrco_persist_profile_flash', array( __CLASS__, 'ajax_persist_profile_flash' ) );
		add_action( 'wp_ajax_shamgrco_kpi_adjustments_save', array( __CLASS__, 'ajax_kpi_adjustments_save' ) );
	}

	/* ---------------------------------------------------------------- id / path */
	public static function sanitize_id( $id ) {
		$id = sanitize_key( (string) $id );
		if ( '' === $id || false !== strpos( $id, '..' ) ) {
			return '';
		}
		return $id;
	}

	public static function profiles_root() {
		return SHAMGRCO_Store::ensure_dir() . '/profiles';
	}

	/** Absolute path to a profile directory, or '' if id invalid / escapes store. */
	public static function dir( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! $id ) {
			return '';
		}
		$root = self::profiles_root();
		$path = $root . '/' . $id;
		if ( ! is_dir( $root ) ) {
			wp_mkdir_p( $root );
		}
		$real_root = realpath( $root );
		if ( is_dir( $path ) ) {
			$real = realpath( $path );
			if ( ! $real || ! $real_root || 0 !== strpos( $real, $real_root ) ) {
				return '';
			}
			return $real;
		}
		// Not created yet, still ensure parent is under store.
		if ( ! $real_root || 0 !== strpos( wp_normalize_path( $path ), wp_normalize_path( $real_root ) ) ) {
			// Before mkdir, check intended path string.
			$norm = wp_normalize_path( $path );
			$base = wp_normalize_path( $root );
			if ( 0 !== strpos( $norm, $base ) ) {
				return '';
			}
		}
		return $path;
	}

	public static function exists( $id ) {
		$dir = self::dir( $id );
		return $dir && file_exists( $dir . '/meta.json' );
	}

	public static function set_current( $id ) {
		$id = self::sanitize_id( $id );
		self::$current = ( $id && self::exists( $id ) ) ? $id : null;
		return self::$current;
	}

	public static function current() {
		if ( null !== self::$current && self::exists( self::$current ) ) {
			return self::$current;
		}
		$def = self::default_id();
		if ( $def ) {
			self::$current = $def;
			return $def;
		}
		return null;
	}

	public static function default_id() {
		$d = self::sanitize_id( (string) get_option( self::DEFAULT_OPT, '' ) );
		if ( $d && self::exists( $d ) ) {
			return $d;
		}
		$list = self::list_ids();
		return $list ? $list[0] : '';
	}

	public static function set_default( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! $id || ! self::exists( $id ) ) {
			return false;
		}
		update_option( self::DEFAULT_OPT, $id, false );
		return true;
	}

	/** meta.profile_status === 'ready'. Missing status = not ready. */
	public static function is_ready( $id = null ) {
		$id = $id ? self::sanitize_id( $id ) : self::current();
		if ( ! $id ) {
			$id = self::default_id();
		}
		if ( ! $id || ! self::exists( $id ) ) {
			return false;
		}
		$m = self::read_meta( $id );
		return is_array( $m ) && isset( $m['profile_status'] ) && 'ready' === $m['profile_status'];
	}

	/** Per-user transient for settings_errors after redirect (import / duplicate). */
	public static function settings_errors_transient_key() {
		return 'shamgrco_settings_errors_' . get_current_user_id();
	}

	/**
	 * @param array $payload ok, source (ai_build|ai_check|manual_save), profile_id, existing, sections[], notes[], summary, error, hubs_*
	 * @param int   $user_id Optional; defaults to current user. Use job user_id when AJAX context is thin.
	 */
	public static function set_edit_flash( $payload, $user_id = 0 ) {
		if ( ! is_array( $payload ) ) {
			return;
		}
		$uid = (int) $user_id;
		if ( $uid <= 0 ) {
			$uid = (int) get_current_user_id();
		}
		$payload['at'] = time();
		$pid           = isset( $payload['profile_id'] ) ? self::sanitize_id( (string) $payload['profile_id'] ) : '';
		if ( $pid ) {
			$payload['profile_id'] = $pid;
		}
		// Profile meta is the sticky source of truth (survives user-meta / object-cache races).
		if ( $pid && self::exists( $pid ) ) {
			self::set_pending_edit_flash( $pid, $payload );
		}
		if ( $uid > 0 ) {
			update_user_meta( $uid, 'shamgrco_profile_edit_flash', $payload );
			set_transient( 'shamgrco_profile_edit_flash_' . $uid, $payload, DAY_IN_SECONDS );
		}
	}

	/**
	 * Store sticky edit banner on profile meta (cleared on dismiss, not on first paint).
	 *
	 * @param string $id      Profile id.
	 * @param array  $payload Flash payload.
	 * @return bool
	 */
	public static function set_pending_edit_flash( $id, $payload ) {
		$id = self::sanitize_id( $id );
		if ( ! $id || ! is_array( $payload ) ) {
			return false;
		}
		$m = self::read_meta( $id );
		if ( ! is_array( $m ) ) {
			return false;
		}
		$payload['at']           = isset( $payload['at'] ) ? (int) $payload['at'] : time();
		$payload['profile_id']   = $id;
		$m['pending_edit_flash'] = $payload;
		return (bool) self::write_meta( $id, $m );
	}

	/**
	 * Peek pending_edit_flash without clearing (ignores stale > 24 h).
	 *
	 * @param string $id Profile id.
	 * @return array|null
	 */
	public static function peek_pending_edit_flash( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! $id ) {
			return null;
		}
		$m = self::read_meta( $id );
		if ( ! is_array( $m ) || empty( $m['pending_edit_flash'] ) || ! is_array( $m['pending_edit_flash'] ) ) {
			return null;
		}
		$flash = $m['pending_edit_flash'];
		$at    = isset( $flash['at'] ) ? (int) $flash['at'] : 0;
		if ( $at && ( time() - $at ) > DAY_IN_SECONDS ) {
			self::clear_pending_edit_flash( $id );
			return null;
		}
		if ( empty( $flash['profile_id'] ) ) {
			$flash['profile_id'] = $id;
		}
		return $flash;
	}

	/**
	 * Drop pending flash on a profile.
	 *
	 * @param string $id Profile id.
	 */
	public static function clear_pending_edit_flash( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! $id ) {
			return;
		}
		$m = self::read_meta( $id );
		if ( ! is_array( $m ) || ! isset( $m['pending_edit_flash'] ) ) {
			return;
		}
		unset( $m['pending_edit_flash'] );
		self::write_meta( $id, $m );
	}

	/**
	 * Read sticky edit flash without clearing.
	 * Prefer profile pending_edit_flash for the edit screen id (SoT), then user meta / transient.
	 *
	 * @param string $profile_id Edit profile id (required for reliable sticky banners).
	 * @return array|null
	 */
	public static function get_edit_flash( $profile_id = '' ) {
		$uid  = (int) get_current_user_id();
		$want = self::sanitize_id( (string) $profile_id );

		// 1) Profile meta for this edit id (never cleared on paint).
		if ( $want ) {
			$pending = self::peek_pending_edit_flash( $want );
			if ( is_array( $pending ) ) {
				return $pending;
			}
		}

		// 2) Per-user copies (must match the edit profile when one is set).
		$flash = null;
		if ( $uid > 0 ) {
			$um = get_user_meta( $uid, 'shamgrco_profile_edit_flash', true );
			if ( is_array( $um ) ) {
				$flash = $um;
			} else {
				$tr = get_transient( 'shamgrco_profile_edit_flash_' . $uid );
				if ( is_array( $tr ) ) {
					$flash = $tr;
				}
			}
		}
		if ( ! is_array( $flash ) ) {
			return null;
		}
		$at = isset( $flash['at'] ) ? (int) $flash['at'] : 0;
		if ( $at && ( time() - $at ) > DAY_IN_SECONDS ) {
			self::clear_edit_flash( $want, $uid );
			return null;
		}
		$flash_pid = isset( $flash['profile_id'] ) ? self::sanitize_id( (string) $flash['profile_id'] ) : '';
		if ( $want && $flash_pid && $flash_pid !== $want ) {
			// Stale flash for another profile must not hide this profile's pending (already checked).
			return null;
		}
		if ( $want && ! $flash_pid ) {
			$flash['profile_id'] = $want;
		}
		// Heal profile meta so the next paint does not depend on user-meta alone.
		if ( $want && self::exists( $want ) ) {
			self::set_pending_edit_flash( $want, $flash );
		}
		return $flash;
	}

	/**
	 * Clear sticky flash for this user (and optional profile pending copy).
	 *
	 * @param string $profile_id Optional profile id.
	 * @param int    $user_id    Optional user id.
	 */
	public static function clear_edit_flash( $profile_id = '', $user_id = 0 ) {
		$uid = (int) $user_id;
		if ( $uid <= 0 ) {
			$uid = (int) get_current_user_id();
		}
		if ( $uid > 0 ) {
			delete_user_meta( $uid, 'shamgrco_profile_edit_flash' );
			delete_transient( 'shamgrco_profile_edit_flash_' . $uid );
		}
		$pid = self::sanitize_id( (string) $profile_id );
		if ( $pid ) {
			self::clear_pending_edit_flash( $pid );
		}
	}

	/** AJAX: dismiss sticky profile success/error banner. */
	public static function ajax_dismiss_profile_flash() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$pid = isset( $_POST['profile_id'] ) ? self::sanitize_id( sanitize_text_field( wp_unslash( $_POST['profile_id'] ) ) ) : '';
		self::clear_edit_flash( $pid );
		wp_send_json_success( array( 'cleared' => true ) );
	}

	/**
	 * AJAX: soft-save KPI test exclusions, then rebuild dashboard so Overview/widget update.
	 * Stays ready (no Claude recheck). Requires set_current before Jobs::build.
	 */
	public static function ajax_kpi_adjustments_save() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'shambix-growth-console' ) ), 403 );
		}
		$id = isset( $_POST['profile_id'] ) ? self::sanitize_id( sanitize_text_field( wp_unslash( $_POST['profile_id'] ) ) ) : '';
		if ( ! $id || ! self::exists( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown profile.', 'shambix-growth-console' ) ) );
		}
		$raw = array();
		if ( isset( $_POST['kpi_adjustments'] ) ) {
			$json = wp_unslash( $_POST['kpi_adjustments'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded then Plan_Util::sanitize_kpi_adjustments
			if ( is_string( $json ) ) {
				$decoded = json_decode( $json, true );
				if ( is_array( $decoded ) ) {
					$raw = $decoded;
				}
			} elseif ( is_array( $json ) ) {
				$raw = $json;
			}
		}
		if ( ! self::save_kpi_adjustments( $raw, $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not save exclusions.', 'shambix-growth-console' ) ) );
		}
		$saved = self::get_kpi_adjustments( $id );
		self::set_current( $id );
		$msg = __( 'KPI exclusions saved. Status stays Ready (no need for Profile Recheck).', 'shambix-growth-console' );
		if ( self::get_blob( $id, 'kpi_data' ) ) {
			if ( ! class_exists( 'SHAMGRCO_Jobs' ) ) {
				require_once SHAMGRCO_DIR . 'includes/class-sgc-jobs.php';
			}
			try {
				SHAMGRCO_Jobs::build();
				$msg = __( 'KPI exclusions saved. Dashboard rebuilt. Status stays Ready (no need for Profile Recheck).', 'shambix-growth-console' );
			} catch ( Exception $e ) {
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add(
						'job',
						false,
						'shamgrco_kpi_adj_rebuild',
						'KPI exclusions saved; dashboard rebuild failed',
						array( 'profile_id' => $id ),
						$e->getMessage(),
						array( 'activity' => 'rebuild' )
					);
				}
				wp_send_json_success(
					array(
						'message' => __( 'Exclusions saved, but dashboard rebuild failed. Run Refresh or rebuild later.', 'shambix-growth-console' ),
						'warn'    => true,
						'rows'    => $saved,
					)
				);
			}
		} else {
			$msg = __( 'KPI exclusions saved. Rebuild the dashboard after the next Refresh to update Overview numbers.', 'shambix-growth-console' );
		}
		wp_send_json_success( array( 'message' => $msg, 'rows' => $saved ) );
	}

	/**
	 * AJAX: re-persist flash from the client when PHP paint missed (sessionStorage / job blob).
	 * Keeps the banner sticky across further reloads until dismiss.
	 */
	public static function ajax_persist_profile_flash() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$raw = isset( $_POST['flash'] ) ? wp_unslash( $_POST['flash'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded then field-sanitized via sanitize_edit_flash_payload
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
		} elseif ( is_array( $raw ) ) {
			$decoded = $raw;
		} else {
			$decoded = null;
		}
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( 'invalid', 400 );
		}
		$pid = isset( $_POST['profile_id'] ) ? self::sanitize_id( sanitize_text_field( wp_unslash( $_POST['profile_id'] ) ) ) : '';
		if ( ! $pid && ! empty( $decoded['profile_id'] ) ) {
			$pid = self::sanitize_id( sanitize_text_field( (string) $decoded['profile_id'] ) );
		}
		if ( ! $pid || ! self::exists( $pid ) ) {
			wp_send_json_error( 'profile', 400 );
		}
		$clean = self::sanitize_edit_flash_payload( $decoded, $pid );
		self::set_edit_flash( $clean );
		wp_send_json_success( array( 'persisted' => true, 'profile_id' => $pid ) );
	}

	/**
	 * Whitelist + sanitize flash banner fields after json_decode (json_decode is not sanitization).
	 *
	 * @param array  $decoded Raw decoded payload.
	 * @param string $pid     Profile id (already sanitized).
	 * @return array
	 */
	public static function sanitize_edit_flash_payload( $decoded, $pid ) {
		$decoded = is_array( $decoded ) ? $decoded : array();
		$clean   = array(
			'ok'            => ! empty( $decoded['ok'] ),
			'profile_id'    => self::sanitize_id( (string) $pid ),
			'source'        => isset( $decoded['source'] ) ? sanitize_key( (string) $decoded['source'] ) : '',
			'error'         => isset( $decoded['error'] ) ? sanitize_text_field( (string) $decoded['error'] ) : '',
			'summary'       => isset( $decoded['summary'] ) ? sanitize_textarea_field( (string) $decoded['summary'] ) : '',
			'existing'      => ! empty( $decoded['existing'] ),
			'paths_refresh' => ! empty( $decoded['paths_refresh'] ),
			'sections'      => array(),
			'notes'         => array(),
		);
		if ( ! empty( $decoded['sections'] ) && is_array( $decoded['sections'] ) ) {
			foreach ( array_slice( $decoded['sections'], 0, 40 ) as $s ) {
				$t = sanitize_text_field( (string) $s );
				if ( '' !== $t ) {
					$clean['sections'][] = $t;
				}
			}
		}
		if ( ! empty( $decoded['notes'] ) && is_array( $decoded['notes'] ) ) {
			foreach ( array_slice( $decoded['notes'], 0, 40 ) as $n ) {
				$t = sanitize_text_field( (string) $n );
				if ( '' !== $t ) {
					$clean['notes'][] = $t;
				}
			}
		}
		// Hub diff summary from publish_model (re-persisted via AJAX).
		foreach ( array( 'hubs_before', 'hubs_after', 'hubs_added', 'hubs_removed' ) as $hk ) {
			$clean[ $hk ] = array();
			if ( empty( $decoded[ $hk ] ) || ! is_array( $decoded[ $hk ] ) ) {
				continue;
			}
			foreach ( array_slice( $decoded[ $hk ], 0, 40 ) as $item ) {
				$t = sanitize_text_field( (string) $item );
				if ( '' !== $t ) {
					$clean[ $hk ][] = $t;
				}
			}
		}
		return $clean;
	}

	/** True when the model already had content (recheck / edit of an existing profile). */
	public static function model_was_populated( $model ) {
		if ( ! is_array( $model ) ) {
			return false;
		}
		if ( ! empty( $model['hubs'] ) && is_array( $model['hubs'] ) ) {
			return true;
		}
		return '' !== trim( (string) ( isset( $model['context'] ) ? $model['context'] : '' ) );
	}

	/**
	 * Human section labels for model fields that differ between two models.
	 *
	 * @return string[]
	 */
	public static function model_changed_sections( $before, $after ) {
		$before = self::filter_model( is_array( $before ) ? $before : array() );
		$after  = self::filter_model( is_array( $after ) ? $after : array() );
		$map    = array(
			'context'           => __( 'Business context', 'shambix-growth-console' ),
			'owner_constraints' => __( 'Owner constraints', 'shambix-growth-console' ),
			'peer_sites'        => __( 'Sites like yours', 'shambix-growth-console' ),
			'site_kind'         => __( 'Site kind', 'shambix-growth-console' ),
			'catalog_mode'      => __( 'Woo catalog mode', 'shambix-growth-console' ),
			'hubs'              => __( 'Money hubs', 'shambix-growth-console' ),
			'modifiers'         => __( 'Keyword modifiers', 'shambix-growth-console' ),
			'audit_pages'       => __( 'Pages to audit', 'shambix-growth-console' ),
			'regex_brand'       => __( 'Brand (regex)', 'shambix-growth-console' ),
			'regex_hobby'       => __( 'Hobbyist (regex)', 'shambix-growth-console' ),
			'regex_buyer'       => __( 'Buyer-intent (regex)', 'shambix-growth-console' ),
			'regex_geo'         => __( 'Geo (regex)', 'shambix-growth-console' ),
			'milestones'        => __( 'Chart milestones', 'shambix-growth-console' ),
			'change_date'       => __( 'Change to evaluate', 'shambix-growth-console' ),
		);
		$out = array();
		foreach ( $map as $k => $label ) {
			$a = array_key_exists( $k, $before ) ? $before[ $k ] : null;
			$b = array_key_exists( $k, $after ) ? $after[ $k ] : null;
			if ( is_array( $a ) || is_array( $b ) ) {
				if ( wp_json_encode( $a ) !== wp_json_encode( $b ) ) {
					$out[] = $label;
				}
			} elseif ( (string) $a !== (string) $b ) {
				$out[] = $label;
			}
		}
		return $out;
	}

	/** @return string draft|needs_claude_check|ready|'' */
	public static function profile_status( $id = null ) {
		$id = $id ? self::sanitize_id( $id ) : self::current();
		if ( ! $id ) {
			$id = self::default_id();
		}
		if ( ! $id ) {
			return '';
		}
		$m = self::read_meta( $id );
		if ( ! is_array( $m ) || empty( $m['profile_status'] ) ) {
			return '';
		}
		$s = (string) $m['profile_status'];
		return in_array( $s, array( 'draft', 'needs_claude_check', 'ready' ), true ) ? $s : '';
	}

	/**
	 * Update profile_status (+ optional source / checked_at).
	 * @param string      $id
	 * @param string      $status draft|needs_claude_check|ready
	 * @param array       $extra  optional profile_source, clear_checked
	 */
	public static function set_profile_status( $id, $status, $extra = array() ) {
		$id = self::sanitize_id( $id );
		if ( ! $id || ! in_array( $status, array( 'draft', 'needs_claude_check', 'ready' ), true ) ) {
			return false;
		}
		$m = self::read_meta( $id );
		if ( ! is_array( $m ) ) {
			return false;
		}
		$m['profile_status'] = $status;
		if ( ! empty( $extra['profile_source'] ) ) {
			$m['profile_source'] = sanitize_key( $extra['profile_source'] );
		}
		if ( 'ready' === $status ) {
			$m['profile_checked_at'] = gmdate( 'c' );
		} elseif ( ! empty( $extra['clear_checked'] ) || 'needs_claude_check' === $status ) {
			unset( $m['profile_checked_at'] );
		}
		return self::write_meta( $id, $m );
	}

	/** Stamp ready for legacy migrate paths. */
	private static function stamp_migrated_ready( $id, $source = 'migrated_legacy' ) {
		return self::set_profile_status( $id, 'ready', array( 'profile_source' => $source ) );
	}

	/** @return string[] */
	public static function list_ids() {
		$root = self::profiles_root();
		if ( ! is_dir( $root ) ) {
			return array();
		}
		$ids = array();
		foreach ( (array) glob( $root . '/*/meta.json' ) as $f ) {
			$id = self::sanitize_id( basename( dirname( $f ) ) );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		sort( $ids );
		return $ids;
	}

	/** @return array[] meta rows */
	public static function list_all() {
		$out = array();
		foreach ( self::list_ids() as $id ) {
			$m = self::read_meta( $id );
			if ( ! is_array( $m ) ) {
				$m = array( 'name' => $id, 'enabled' => true );
			}
			// Folder slug is canonical, never rely on meta.json alone (older live files may omit id).
			$m['id'] = $id;
			if ( empty( $m['name'] ) ) {
				$m['name'] = $id;
			}
			$out[] = $m;
		}
		return $out;
	}

	public static function enabled_ids() {
		$ids = array();
		foreach ( self::list_all() as $m ) {
			if ( ! empty( $m['enabled'] ) ) {
				$ids[] = $m['id'];
			}
		}
		return $ids;
	}

	/* ---------------------------------------------------------------- file IO */
	private static function read_json( $path, $default = null ) {
		if ( ! file_exists( $path ) ) {
			return $default;
		}
		$d = json_decode( (string) file_get_contents( $path ), true );
		return null === $d ? $default : $d;
	}

	private static function write_json( $path, $data ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR );
		$tmp  = $path . '.tmp';
		if ( false === @file_put_contents( $tmp, $json, LOCK_EX ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace of private profile JSON under uploads
		return @rename( $tmp, $path );
	}

	public static function read_meta( $id ) {
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return null;
		}
		$m = self::read_json( $dir . '/meta.json' );
		return is_array( $m ) ? $m : null;
	}

	public static function write_meta( $id, $meta ) {
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return false;
		}
		$meta['id']      = $id;
		$meta['updated'] = gmdate( 'c' );
		return self::write_json( $dir . '/meta.json', $meta );
	}

	public static function read_model( $id = null ) {
		$id = $id ? self::sanitize_id( $id ) : self::current();
		if ( ! $id ) {
			return null;
		}
		$dir = self::dir( $id );
		$m   = $dir ? self::read_json( $dir . '/model.json' ) : null;
		return is_array( $m ) ? self::filter_model( $m ) : null;
	}

	public static function write_model( $id, $model ) {
		$id = self::sanitize_id( $id );
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return false;
		}
		return self::write_json( $dir . '/model.json', self::normalize_model( $model ) );
	}

	/**
	 * Filter MODEL_KEYS and normalize site_kind / catalog_mode.
	 * catalog_mode may sit on shop (product catalog, lead KPIs) or services; it no longer forces services.
	 * A content (blog / editorial) site always has catalog_mode off.
	 *
	 * @param array $model Raw or partial model.
	 * @return array
	 */
	public static function normalize_model( $model ) {
		$out = self::filter_model( is_array( $model ) ? $model : array() );
		if ( array_key_exists( 'site_kind', $out ) ) {
			$out['site_kind'] = self::normalize_site_kind( $out['site_kind'] );
		} else {
			$out['site_kind'] = 'services';
		}
		if ( array_key_exists( 'catalog_mode', $out ) ) {
			$out['catalog_mode'] = self::normalize_catalog_mode( $out['catalog_mode'] );
		} else {
			$out['catalog_mode'] = false;
		}
		// Single choke point for form save, AI publish and imports: a content site is never a Woo catalog.
		if ( 'content' === $out['site_kind'] ) {
			$out['catalog_mode'] = false;
		}
		// json_decode is not sanitization: clean nested strings/paths on every write.
		if ( isset( $out['hubs'] ) ) {
			$out['hubs'] = self::sanitize_hubs( $out['hubs'] );
		}
		if ( isset( $out['modifiers'] ) ) {
			$out['modifiers'] = self::sanitize_modifiers( $out['modifiers'] );
		}
		if ( isset( $out['audit_pages'] ) && is_array( $out['audit_pages'] ) ) {
			$pages = array();
			foreach ( array_slice( $out['audit_pages'], 0, 80 ) as $p ) {
				$n = self::normalize_watch_path( (string) $p );
				if ( ! is_wp_error( $n ) ) {
					$pages[] = $n;
				}
			}
			$out['audit_pages'] = $pages ? array_values( array_unique( $pages ) ) : array( '/' );
		}
		foreach ( array( 'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo', 'change_date' ) as $k ) {
			if ( isset( $out[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( (string) $out[ $k ] );
			}
		}
		foreach ( array( 'context', 'owner_constraints', 'milestones', 'changelog' ) as $k ) {
			if ( isset( $out[ $k ] ) ) {
				$out[ $k ] = sanitize_textarea_field( (string) $out[ $k ] );
			}
		}
		if ( isset( $out['primary_lang'] ) ) {
			$pl = strtolower( preg_replace( '/[^a-z]/', '', (string) $out['primary_lang'] ) );
			$out['primary_lang'] = ( 2 === strlen( $pl ) ) ? $pl : '';
		}
		if ( isset( $out['peer_sites'] ) ) {
			$out['peer_sites'] = self::sanitize_peer_sites( $out['peer_sites'] );
		}
		return $out;
	}

	/**
	 * Format peer_sites for the Profiles textarea (one host per line, optional " | why").
	 *
	 * @param mixed $peers
	 * @return string
	 */
	public static function peer_sites_to_text( $peers ) {
		$lines = array();
		foreach ( self::sanitize_peer_sites( $peers ) as $p ) {
			$line = $p['host'];
			if ( '' !== (string) $p['why'] ) {
				$line .= ' | ' . $p['why'];
			} elseif ( '' !== (string) $p['label'] ) {
				$line .= ' | ' . $p['label'];
			}
			$lines[] = $line;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Parse Profiles textarea into peer_sites rows (source=owner).
	 *
	 * @param string $text
	 * @return array<int,array{host:string,label:string,why:string,source:string}>
	 */
	public static function peer_sites_from_text( $text ) {
		$rows = array();
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$rows[] = array(
				'host'   => isset( $parts[0] ) ? $parts[0] : '',
				'label'  => '',
				'why'    => isset( $parts[1] ) ? $parts[1] : '',
				'source' => 'owner',
			);
		}
		return self::sanitize_peer_sites( $rows );
	}

	/**
	 * Sanitize owner-confirmed peer sites (0-10). Prefer empty.
	 *
	 * @param mixed $peers
	 * @return array<int,array{host:string,label:string,why:string,source:string}>
	 */
	public static function sanitize_peer_sites( $peers ) {
		if ( ! is_array( $peers ) ) {
			return array();
		}
		$own = '';
		if ( function_exists( 'home_url' ) ) {
			$own = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$own = strtolower( preg_replace( '/^www\./', '', $own ) );
		}
		$out  = array();
		$seen = array();
		foreach ( array_slice( $peers, 0, 10 ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$host = isset( $row['host'] ) ? (string) $row['host'] : '';
			$host = strtolower( trim( $host ) );
			$host = preg_replace( '~^https?://~', '', $host );
			$host = preg_replace( '~[/?#].*$~', '', $host );
			$host = preg_replace( '/^www\./', '', $host );
			$host = preg_replace( '/[^a-z0-9.\-]/', '', $host );
			if ( '' === $host || false === strpos( $host, '.' ) || isset( $seen[ $host ] ) ) {
				continue;
			}
			if ( $own && $host === $own ) {
				continue;
			}
			$src = isset( $row['source'] ) ? (string) $row['source'] : 'owner';
			if ( ! in_array( $src, array( 'owner', 'ai_confirmed' ), true ) ) {
				$src = 'owner';
			}
			$seen[ $host ] = true;
			$out[]         = array(
				'host'   => $host,
				'label'  => isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '',
				'why'    => isset( $row['why'] ) ? sanitize_text_field( (string) $row['why'] ) : '',
				'source' => $src,
			);
		}
		return $out;
	}

	/**
	 * Two-letter path-side language codes present on a hub (excludes legacy).
	 *
	 * @param array $hub One hub row.
	 * @return string[]
	 */
	public static function hub_lang_codes( $hub ) {
		if ( ! is_array( $hub ) ) {
			return array();
		}
		$codes = array();
		foreach ( $hub as $k => $v ) {
			if ( ! is_string( $k ) || ! preg_match( '/^[a-z]{2}$/', $k ) ) {
				continue;
			}
			if ( ! is_array( $v ) ) {
				continue;
			}
			$codes[] = $k;
		}
		return $codes;
	}

	/**
	 * Flatten hub path arrays (language sides and optionally legacy).
	 *
	 * @param array $hub            One hub row.
	 * @param bool  $include_legacy Include legacy[] paths.
	 * @return string[]
	 */
	public static function hub_paths( $hub, $include_legacy = true ) {
		$paths = array();
		foreach ( self::hub_lang_codes( $hub ) as $code ) {
			foreach ( (array) $hub[ $code ] as $p ) {
				$p = (string) $p;
				if ( '' !== $p ) {
					$paths[] = $p;
				}
			}
		}
		if ( $include_legacy && ! empty( $hub['legacy'] ) && is_array( $hub['legacy'] ) ) {
			foreach ( $hub['legacy'] as $p ) {
				$p = (string) $p;
				if ( '' !== $p ) {
					$paths[] = $p;
				}
			}
		}
		return $paths;
	}

	/**
	 * Sanitize hubs map after json_decode / import (labels, paths, seeds).
	 * SCHEMA 3: any 2-letter path side + matching seeds_{code} / page_{code}; always keep legacy.
	 * Dual-read: still accepts historical en/it keys from SCHEMA 2 exports.
	 *
	 * @param mixed $hubs
	 * @return array
	 */
	public static function sanitize_hubs( $hubs ) {
		if ( ! is_array( $hubs ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $hubs, 0, 40, true ) as $key => $hub ) {
			$hk = sanitize_key( (string) $key );
			if ( '' === $hk || ! is_array( $hub ) ) {
				continue;
			}
			$row = array(
				'label'  => isset( $hub['label'] ) ? sanitize_text_field( (string) $hub['label'] ) : $hk,
				'legacy' => array(),
			);
			if ( isset( $hub['core'] ) ) {
				$row['core'] = sanitize_text_field( (string) $hub['core'] );
			}
			// Path sides: any 2-letter code + legacy.
			foreach ( $hub as $side => $list ) {
				if ( 'legacy' !== $side && ( ! is_string( $side ) || ! preg_match( '/^[a-z]{2}$/', $side ) ) ) {
					continue;
				}
				if ( empty( $list ) || ! is_array( $list ) ) {
					if ( 'legacy' === $side ) {
						$row['legacy'] = array();
					}
					continue;
				}
				$clean = array();
				foreach ( array_slice( $list, 0, 80 ) as $item ) {
					$n = self::normalize_watch_path( (string) $item );
					if ( ! is_wp_error( $n ) ) {
						$clean[] = $n;
					}
				}
				$row[ $side ] = $clean;
			}
			// seeds_{code} / page_{code} for any 2-letter code (incl. dual-read en/it).
			foreach ( $hub as $sk => $val ) {
				if ( ! is_string( $sk ) || ! preg_match( '/^seeds_([a-z]{2})$/', $sk, $m ) ) {
					continue;
				}
				if ( empty( $val ) || ! is_array( $val ) ) {
					continue;
				}
				$seeds = array();
				foreach ( array_slice( $val, 0, 40 ) as $item ) {
					$t = sanitize_text_field( (string) $item );
					if ( '' !== $t ) {
						$seeds[] = $t;
					}
				}
				if ( $seeds ) {
					$row[ $sk ] = $seeds;
				}
			}
			foreach ( $hub as $pk => $val ) {
				if ( ! is_string( $pk ) || ! preg_match( '/^page_([a-z]{2})$/', $pk, $m ) ) {
					continue;
				}
				if ( empty( $val ) || ! is_string( $val ) ) {
					continue;
				}
				$n = self::normalize_watch_path( $val );
				if ( ! is_wp_error( $n ) ) {
					$row[ $pk ] = $n;
				}
			}
			$out[ $hk ] = $row;
		}
		return $out;
	}

	/**
	 * Remap a SCHEMA 2 hub (fixed en/it buckets) toward SCHEMA 3 flat real-language keys.
	 * Pure arrays only: no sanitize_* / normalize_watch_path (safe for PHPUnit without WP).
	 *
	 * Rules: keep en+it when both have paths; if primary is neither en nor it, it is empty,
	 * and en has paths, rename en / seeds_en / page_en to the primary code. Always keep legacy.
	 *
	 * @param array  $hub     One hub row.
	 * @param string $primary Two-letter primary language code.
	 * @return array
	 */
	public static function remap_hub_v2_to_v3( $hub, $primary ) {
		if ( ! is_array( $hub ) ) {
			return array();
		}
		$primary = strtolower( (string) $primary );
		$primary = preg_replace( '/[^a-z]/', '', $primary );
		if ( 2 !== strlen( $primary ) ) {
			$primary = 'en';
		}

		$out = $hub;
		$en  = ( isset( $hub['en'] ) && is_array( $hub['en'] ) ) ? $hub['en'] : array();
		$it  = ( isset( $hub['it'] ) && is_array( $hub['it'] ) ) ? $hub['it'] : array();
		$en_filled = ! empty( $en );
		$it_filled = ! empty( $it );

		if ( $en_filled && $it_filled ) {
			return $out;
		}

		if ( ! in_array( $primary, array( 'en', 'it' ), true ) && $en_filled && ! $it_filled ) {
			$out[ $primary ] = $en;
			unset( $out['en'] );
			if ( isset( $out['seeds_en'] ) ) {
				$out[ 'seeds_' . $primary ] = $out['seeds_en'];
				unset( $out['seeds_en'] );
			}
			if ( isset( $out['page_en'] ) ) {
				$out[ 'page_' . $primary ] = $out['page_en'];
				unset( $out['page_en'] );
			}
			self::remap_hub_drop_empty_side( $out, 'it' );
			return $out;
		}

		if ( 'it' === $primary && $it_filled && ! $en_filled ) {
			self::remap_hub_drop_empty_side( $out, 'en' );
			return $out;
		}

		if ( 'en' === $primary && $en_filled && ! $it_filled ) {
			self::remap_hub_drop_empty_side( $out, 'it' );
			return $out;
		}

		return $out;
	}

	/**
	 * Drop empty path / seeds / page keys for a language side.
	 *
	 * @param array  $hub Hub row (by ref).
	 * @param string $side Two-letter code.
	 */
	private static function remap_hub_drop_empty_side( &$hub, $side ) {
		if ( isset( $hub[ $side ] ) && ( ! is_array( $hub[ $side ] ) || empty( $hub[ $side ] ) ) ) {
			unset( $hub[ $side ] );
		}
		$sk = 'seeds_' . $side;
		if ( isset( $hub[ $sk ] ) && ( ! is_array( $hub[ $sk ] ) || empty( $hub[ $sk ] ) ) ) {
			unset( $hub[ $sk ] );
		}
		$pk = 'page_' . $side;
		if ( isset( $hub[ $pk ] ) && ( ! is_string( $hub[ $pk ] ) || '' === $hub[ $pk ] ) ) {
			unset( $hub[ $pk ] );
		}
	}

	/**
	 * Sanitize modifiers map after json_decode / import.
	 *
	 * @param mixed $mods
	 * @return array
	 */
	public static function sanitize_modifiers( $mods ) {
		$primary = self::default_primary_lang();
		if ( ! is_array( $mods ) ) {
			return array( $primary => array( '' ) );
		}
		$out = array();
		foreach ( array_slice( $mods, 0, 20, true ) as $lang => $list ) {
			$lk = sanitize_key( (string) $lang );
			if ( '' === $lk ) {
				continue;
			}
			$clean = array();
			if ( is_array( $list ) ) {
				foreach ( array_slice( $list, 0, 40 ) as $m ) {
					$clean[] = sanitize_text_field( (string) $m );
				}
			}
			$out[ $lk ] = $clean ? $clean : array( '' );
		}
		return $out ? $out : array( $primary => array( '' ) );
	}

	/**
	 * Best-effort primary language for empty stubs (Wizard when available).
	 *
	 * @return string
	 */
	public static function default_primary_lang() {
		if ( class_exists( 'SHAMGRCO_Wizard' ) && method_exists( 'SHAMGRCO_Wizard', 'primary_lang_code' ) ) {
			$p = SHAMGRCO_Wizard::primary_lang_code();
			$p = strtolower( preg_replace( '/[^a-z]/', '', (string) $p ) );
			if ( 2 === strlen( $p ) ) {
				return $p;
			}
		}
		return 'en';
	}

	/**
	 * Remap SCHEMA 2 modifiers ({en,it}) toward primary-keyed stubs when appropriate.
	 *
	 * @param array  $mods
	 * @param string $primary
	 * @return array
	 */
	public static function remap_modifiers_v2_to_v3( $mods, $primary ) {
		if ( ! is_array( $mods ) ) {
			return array( self::default_primary_lang() => array( '' ) );
		}
		$primary = strtolower( preg_replace( '/[^a-z]/', '', (string) $primary ) );
		if ( 2 !== strlen( $primary ) ) {
			$primary = 'en';
		}
		$en = isset( $mods['en'] ) && is_array( $mods['en'] ) ? $mods['en'] : array();
		$it = isset( $mods['it'] ) && is_array( $mods['it'] ) ? $mods['it'] : array();
		$en_real = array_filter( array_map( 'strval', $en ), static function ( $s ) {
			return '' !== trim( $s );
		} );
		$it_real = array_filter( array_map( 'strval', $it ), static function ( $s ) {
			return '' !== trim( $s );
		} );
		if ( $en_real && $it_real ) {
			return $mods;
		}
		if ( ! in_array( $primary, array( 'en', 'it' ), true ) && $en_real && ! $it_real ) {
			$out = $mods;
			$out[ $primary ] = array_values( $en );
			unset( $out['en'], $out['it'] );
			return $out;
		}
		if ( 'it' === $primary && $it_real && ! $en_real ) {
			$out = $mods;
			unset( $out['en'] );
			return $out;
		}
		if ( 'en' === $primary && $en_real && ! $it_real ) {
			$out = $mods;
			unset( $out['it'] );
			return $out;
		}
		return $mods;
	}

	/**
	 * Normalize a user path/URL for audit_pages (Watch this page).
	 *
	 * @param string $raw Path or absolute URL.
	 * @return string|WP_Error Absolute path starting with /.
	 */
	public static function normalize_watch_path( $raw ) {
		$raw = sanitize_text_field( (string) $raw );
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return new WP_Error( 'shamgrco_path', __( 'Enter a site path or URL.', 'shambix-growth-console' ) );
		}
		if ( strlen( $raw ) > 500 || false !== strpos( $raw, "\0" ) ) {
			return new WP_Error( 'shamgrco_path', __( 'Invalid path.', 'shambix-growth-console' ) );
		}
		$path = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path( $raw ) : $raw;
		$path = str_replace( '\\', '/', (string) $path );
		$path = preg_replace( '~[?#].*$~', '', $path );
		$path = '/' . ltrim( $path, '/' );
		if ( '//' === substr( $path, 0, 2 ) || false !== strpos( $path, '://' ) ) {
			return new WP_Error( 'shamgrco_path', __( 'Use a path on this site (e.g. /product/example/).', 'shambix-growth-console' ) );
		}
		if ( preg_match( '~\.\.(?:/|$)~', $path ) ) {
			return new WP_Error( 'shamgrco_path', __( 'Invalid path.', 'shambix-growth-console' ) );
		}
		// Collapse duplicate slashes (keep leading /).
		$path = preg_replace( '~/{2,}~', '/', $path );
		if ( '' === $path || '/' !== $path[0] || strlen( $path ) > 300 ) {
			return new WP_Error( 'shamgrco_path', __( 'Invalid path.', 'shambix-growth-console' ) );
		}
		// Restrict to URL-path characters (Unicode letters/digits, slash, hyphen, underscore, dot, percent, tilde).
		if ( ! preg_match( '#^/(?:[\p{L}\p{N}_\-.%~/]|%[0-9A-Fa-f]{2})*$#u', $path ) ) {
			return new WP_Error( 'shamgrco_path', __( 'Invalid path.', 'shambix-growth-console' ) );
		}
		return $path;
	}

	/**
	 * Append a path to audit_pages (Watch this page). Does not change profile_status or hubs.
	 *
	 * @param string      $raw Path or absolute URL.
	 * @param string|null $id  Profile id (current if null).
	 * @return array|WP_Error { path, added, audit_pages }
	 */
	public static function watch_audit_path( $raw, $id = null ) {
		$id = $id ? self::sanitize_id( $id ) : self::current();
		if ( ! $id || ! self::exists( $id ) ) {
			return new WP_Error( 'shamgrco_missing', __( 'No profile selected.', 'shambix-growth-console' ) );
		}
		$path = self::normalize_watch_path( $raw );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$model = self::read_model( $id );
		if ( ! is_array( $model ) ) {
			$model = self::empty_model();
		}
		$pages = isset( $model['audit_pages'] ) && is_array( $model['audit_pages'] ) ? array_values( $model['audit_pages'] ) : array( '/' );
		$pages = array_values( array_filter( array_map( 'strval', $pages ) ) );
		if ( ! in_array( '/', $pages, true ) ) {
			array_unshift( $pages, '/' );
		}
		$added = ! in_array( $path, $pages, true );
		if ( $added ) {
			if ( count( $pages ) >= 80 ) {
				return new WP_Error( 'shamgrco_path', __( 'Pages to audit is full (80). Remove some in Profiles, or skip Watch for this URL.', 'shambix-growth-console' ) );
			}
			$pages[]              = $path;
			$model['audit_pages'] = $pages;
			if ( ! self::write_model( $id, $model ) ) {
				return new WP_Error( 'shamgrco_write', __( 'Could not save the profile.', 'shambix-growth-console' ) );
			}
		}
		return array(
			'path'        => $path,
			'added'       => $added,
			'audit_pages' => $pages,
		);
	}

	public static function filter_model( $model ) {
		$out = array();
		foreach ( self::MODEL_KEYS as $k ) {
			if ( array_key_exists( $k, (array) $model ) ) {
				$out[ $k ] = $model[ $k ];
			}
		}
		return $out;
	}

	public static function put_blob( $id, $name, $data ) {
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return false;
		}
		$name = sanitize_file_name( $name );
		return self::write_json( $dir . '/' . $name . '.json', $data );
	}

	public static function get_blob( $id, $name, $default = null ) {
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return $default;
		}
		return self::read_json( $dir . '/' . sanitize_file_name( $name ) . '.json', $default );
	}

	/**
	 * Delete a profile blob file (e.g. wipe kw_research on SCHEMA 3 lang remap).
	 *
	 * @param string $id   Profile id.
	 * @param string $name Blob name without .json.
	 * @return bool
	 */
	public static function delete_blob( $id, $name ) {
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return false;
		}
		$file = $dir . '/' . sanitize_file_name( $name ) . '.json';
		if ( ! file_exists( $file ) ) {
			return true;
		}
		wp_delete_file( $file );
		return ! file_exists( $file );
	}

	/* ---------------------------------------------------------------- plan / AI helpers (profile files; legacy option fallback for pre-schema-2 only) */
	public static function get_plan( $id = null ) {
		$id = $id ? $id : self::current();
		if ( $id && self::exists( $id ) ) {
			$p = self::get_blob( $id, 'plan' );
			if ( is_array( $p ) ) {
				return $p;
			}
		}
		return (array) get_option( 'shamgrco_plan', shamgrco_default_plan() );
	}

	public static function save_plan( $plan, $id = null ) {
		$id = $id ? $id : self::current();
		if ( $id && self::exists( $id ) ) {
			return self::put_blob( $id, 'plan', array_values( (array) $plan ) );
		}
		return update_option( 'shamgrco_plan', array_values( (array) $plan ), false );
	}

	public static function get_plan_done( $id = null ) {
		$id = $id ? $id : self::current();
		if ( $id && self::exists( $id ) ) {
			$d = self::get_blob( $id, 'plan_done', array() );
			return is_array( $d ) ? $d : array();
		}
		return (array) get_option( 'shamgrco_plan_done', array() );
	}

	public static function save_plan_done( $done, $id = null ) {
		$id   = $id ? $id : self::current();
		$done = SHAMGRCO_Plan_Util::normalize_done_map( $done );
		if ( $id && self::exists( $id ) ) {
			return self::put_blob( $id, 'plan_done', $done );
		}
		return update_option( 'shamgrco_plan_done', $done, false );
	}

	/**
	 * Overview "Shipped" list, derived from action-plan Done marks / done status (not a manual Settings field).
	 * Re-attaches done_impact from the last dashboard build when present (AJAX plan toggles rebuild this list).
	 *
	 * @return array[] [ ['d' => 'Y-m-d', 't' => 'task text', 'id' => …, 'done_impact' => ?], ... ] newest first
	 */
	public static function shipped_entries( $profile_id = null ) {
		$rows = SHAMGRCO_Plan_Util::shipped_rows(
			self::get_plan( $profile_id ),
			self::get_plan_done( $profile_id ),
			self::get_plan_ignored( $profile_id ),
			gmdate( 'Y-m-d' )
		);
		$dash = class_exists( 'SHAMGRCO_Store' ) ? SHAMGRCO_Store::get( 'dashboard', array() ) : array();
		if ( ! is_array( $dash ) ) {
			return $rows;
		}
		$impact_by_id = array();
		foreach ( array( 'changelog', 'plan' ) as $ik ) {
			foreach ( isset( $dash[ $ik ] ) && is_array( $dash[ $ik ] ) ? $dash[ $ik ] : array() as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) {
					continue;
				}
				$blob = null;
				if ( ! empty( $row['done_impact'] ) && is_array( $row['done_impact'] ) ) {
					$blob = $row['done_impact'];
				} elseif ( ! empty( $row['impact'] ) && is_array( $row['impact'] ) && isset( $row['impact']['verdict'] ) ) {
					$blob = $row['impact'];
				}
				if ( $blob ) {
					$impact_by_id[ (string) $row['id'] ] = $blob;
				}
			}
		}
		if ( ! $impact_by_id ) {
			return $rows;
		}
		foreach ( $rows as $i => $crow ) {
			if ( ! is_array( $crow ) || empty( $crow['id'] ) ) {
				continue;
			}
			$tid = (string) $crow['id'];
			if ( isset( $impact_by_id[ $tid ] ) ) {
				$rows[ $i ]['done_impact'] = $impact_by_id[ $tid ];
			}
		}
		return $rows;
	}

	public static function get_plan_ignored( $id = null ) {
		$id = $id ? $id : self::current();
		if ( $id && self::exists( $id ) ) {
			$d = self::get_blob( $id, 'plan_ignored', array() );
			return is_array( $d ) ? $d : array();
		}
		return (array) get_option( 'shamgrco_plan_ignored', array() );
	}

	public static function save_plan_ignored( $ignored, $id = null ) {
		$id = $id ? $id : self::current();
		$clean = array();
		foreach ( (array) $ignored as $k => $v ) {
			if ( ! is_array( $v ) ) {
				$clean[ $k ] = $v;
				continue;
			}
			$row = $v;
			if ( ! empty( $row['spam_hosts'] ) ) {
				$hosts = SHAMGRCO_Plan_Util::sanitize_spam_hosts( $row['spam_hosts'] );
				if ( $hosts ) {
					$row['spam_hosts'] = $hosts;
				} else {
					unset( $row['spam_hosts'] );
				}
			}
			$clean[ $k ] = $row;
		}
		if ( $id && self::exists( $id ) ) {
			return self::put_blob( $id, 'plan_ignored', $clean );
		}
		return update_option( 'shamgrco_plan_ignored', $clean, false );
	}

	/**
	 * Owner-declared test lead/purchase exclusions (dated). Blob kpi_adjustments.json.
	 *
	 * @param string|null $id Profile id.
	 * @return array
	 */
	public static function get_kpi_adjustments( $id = null ) {
		$id = $id ? $id : self::current();
		if ( ! $id || ! self::exists( $id ) ) {
			return array();
		}
		$d = self::get_blob( $id, 'kpi_adjustments', array() );
		return SHAMGRCO_Plan_Util::sanitize_kpi_adjustments( is_array( $d ) ? $d : array() );
	}

	/**
	 * @param array       $rows Rows (sanitized on write).
	 * @param string|null $id   Profile id.
	 * @return bool
	 */
	public static function save_kpi_adjustments( $rows, $id = null ) {
		$id   = $id ? $id : self::current();
		$rows = SHAMGRCO_Plan_Util::sanitize_kpi_adjustments( $rows );
		if ( ! $id || ! self::exists( $id ) ) {
			return false;
		}
		return self::put_blob( $id, 'kpi_adjustments', $rows );
	}

	/**
	 * Count to subtract from an outcome KPI window for the active (or given) profile.
	 *
	 * @param string     $kind               leads|purchases
	 * @param string     $w0                 Y-m-d
	 * @param string     $w1                 Y-m-d
	 * @param array|null $rows               Optional preloaded rows (tests / Builder).
	 * @param array|null $event_counts       Optional eventName => count for the window.
	 * @param array|null $event_detail_rows  Optional [eventName, pagePath, date, eventCount] rows.
	 * @return int
	 */
	public static function kpi_adjustment_subtract( $kind, $w0, $w1, $rows = null, $event_counts = null, $event_detail_rows = null ) {
		if ( null === $rows ) {
			$rows = self::get_kpi_adjustments();
		}
		return SHAMGRCO_Plan_Util::kpi_adjustment_subtract( $kind, $w0, $w1, $rows, $event_counts, $event_detail_rows );
	}

	/**
	 * Mark a plan task done / ignored / todo (undo). Uses current() profile only;
	 * callers must resolve_request_profile or set_current first. Does not read $_REQUEST.
	 *
	 * @param string $task_id Task id.
	 * @param string $state   done|ignored|todo
	 * @param array  $args    Optional: reason (ignored), task (label stamp), note (done).
	 * @return array{ok:bool,error?:string,done?:array,ignored?:array,changelog?:array}
	 */
	public static function set_plan_task_state( $task_id, $state, $args = array() ) {
		$task_id = sanitize_key( (string) $task_id );
		if ( '' === $task_id ) {
			return array( 'ok' => false, 'error' => 'Empty task_id.' );
		}
		$state = (string) $state;
		if ( ! in_array( $state, array( 'done', 'ignored', 'todo' ), true ) ) {
			return array( 'ok' => false, 'error' => 'Invalid state.' );
		}
		$args = (array) $args;
		$done = self::get_plan_done();
		$ignored = self::get_plan_ignored();

		if ( 'done' === $state ) {
			$task = isset( $args['task'] ) ? sanitize_textarea_field( (string) $args['task'] ) : '';
			$note = isset( $args['note'] ) ? sanitize_textarea_field( (string) $args['note'] ) : '';
			if ( '' === $task ) {
				$task = self::plan_task_text( $task_id );
			}
			$row = array( 'at' => gmdate( 'Y-m-d' ) );
			if ( '' !== $task ) {
				$row['task'] = $task;
			}
			if ( '' !== $note ) {
				$row['note'] = $note;
			}
			$host_stamp = self::spam_hosts_stamp_for_task( $task );
			if ( $host_stamp ) {
				$row['spam_hosts'] = $host_stamp;
			}
			$done[ $task_id ] = $row;
			if ( isset( $ignored[ $task_id ] ) ) {
				unset( $ignored[ $task_id ] );
				self::save_plan_ignored( $ignored );
			}
			self::set_plan_item_status( $task_id, 'done' );
			self::save_plan_done( $done );
		} elseif ( 'ignored' === $state ) {
			$reason = isset( $args['reason'] ) ? sanitize_textarea_field( (string) $args['reason'] ) : '';
			$task   = isset( $args['task'] ) ? sanitize_textarea_field( (string) $args['task'] ) : '';
			if ( '' === $task ) {
				$task = self::plan_task_text( $task_id );
			}
			$row = array(
				'reason' => $reason,
				'at'     => gmdate( 'Y-m-d' ),
			);
			if ( '' !== $task ) {
				$row['task'] = $task;
			}
			$host_stamp = self::spam_hosts_stamp_for_task( $task );
			if ( $host_stamp ) {
				$row['spam_hosts'] = $host_stamp;
			}
			$ignored[ $task_id ] = $row;
			if ( isset( $done[ $task_id ] ) ) {
				unset( $done[ $task_id ] );
				self::save_plan_done( $done );
			}
			self::set_plan_item_status( $task_id, 'ignored' );
			self::save_plan_ignored( $ignored );
		} else {
			if ( isset( $done[ $task_id ] ) ) {
				unset( $done[ $task_id ] );
				self::save_plan_done( $done );
			}
			if ( isset( $ignored[ $task_id ] ) ) {
				unset( $ignored[ $task_id ] );
				self::save_plan_ignored( $ignored );
			}
			self::set_plan_item_status( $task_id, 'todo' );
		}

		return array(
			'ok'        => true,
			'done'      => self::get_plan_done(),
			'ignored'   => self::get_plan_ignored(),
			'changelog' => self::shipped_entries(),
		);
	}

	/** Best-effort task text lookup from the current plan. */
	private static function plan_task_text( $id ) {
		$plan = self::get_plan();
		foreach ( (array) $plan as $t ) {
			if ( isset( $t['id'] ) && $t['id'] === $id && ! empty( $t['task'] ) ) {
				return (string) $t['task'];
			}
		}
		return '';
	}

	/**
	 * Hosts to stamp on Done/Ignored when task is referral-spam shaped (or spam-ish with current Store spam).
	 *
	 * @param string $task
	 * @return array<int,string>
	 */
	private static function spam_hosts_stamp_for_task( $task ) {
		$spam_rows = array();
		if ( class_exists( 'SHAMGRCO_Store' ) ) {
			$dash = SHAMGRCO_Store::get( 'dashboard', array() );
			if ( is_array( $dash ) && ! empty( $dash['spam'] ) && is_array( $dash['spam'] ) ) {
				$spam_rows = $dash['spam'];
			}
		}
		$host_in_task = false;
		$task_l       = strtolower( (string) $task );
		if ( '' !== $task_l && $spam_rows ) {
			foreach ( $spam_rows as $s ) {
				$src = is_array( $s ) && ! empty( $s['src'] ) ? strtolower( (string) $s['src'] ) : '';
				if ( '' !== $src && false !== strpos( $task_l, $src ) ) {
					$host_in_task = true;
					break;
				}
			}
		}
		$stamp = SHAMGRCO_Plan_Util::looks_like_referral_spam_task( $task )
			|| ( SHAMGRCO_Plan_Util::looks_spam_ish_task( $task ) && $spam_rows )
			|| $host_in_task;
		if ( ! $stamp ) {
			return array();
		}
		return SHAMGRCO_Plan_Util::collect_spam_hosts_for_stamp( $task, $spam_rows );
	}

	/** Update status on a single plan row (best-effort). */
	private static function set_plan_item_status( $id, $status ) {
		if ( '' === (string) $id ) {
			return;
		}
		$plan = self::get_plan();
		$chg  = false;
		foreach ( $plan as &$t ) {
			if ( isset( $t['id'] ) && $t['id'] === $id ) {
				$t['status'] = $status;
				$chg         = true;
				break;
			}
		}
		unset( $t );
		if ( $chg ) {
			self::save_plan( $plan );
		}
	}

	public static function get_ai_report( $id = null ) {
		$id = $id ? $id : self::current();
		if ( $id && self::exists( $id ) ) {
			$r = self::get_blob( $id, 'ai_report' );
			if ( is_array( $r ) ) {
				return $r;
			}
		}
		$r = get_option( 'shamgrco_ai_report' );
		return is_array( $r ) ? $r : null;
	}

	/**
	 * Unix timestamp for when AI advice was last saved.
	 * Parses report `generated` in the site timezone (not bare strtotime / server TZ).
	 *
	 * @param array|null $report optional report; defaults to get_ai_report()
	 * @return int 0 if unknown
	 */
	public static function ai_report_ts( $report = null ) {
		if ( null === $report ) {
			$report = self::get_ai_report();
		}
		$ts = 0;
		if ( is_array( $report ) && ! empty( $report['generated'] ) ) {
			try {
				$dt = new DateTimeImmutable( (string) $report['generated'], wp_timezone() );
				$ts = $dt->getTimestamp();
			} catch ( Exception $e ) {
				$parsed = strtotime( (string) $report['generated'] );
				$ts     = $parsed ? (int) $parsed : 0;
			}
		}
		$last = (int) get_option( 'shamgrco_last_ai', 0 );
		if ( $last > $ts ) {
			$ts = $last;
		}
		return $ts > 0 ? $ts : 0;
	}

	public static function save_ai_report( $report, $id = null ) {
		$id = $id ? $id : self::current();
		if ( ! is_array( $report ) ) {
			return false;
		}
		$entry = array(
			'generated' => isset( $report['generated'] ) ? $report['generated'] : '',
			'model'     => isset( $report['model'] ) ? $report['model'] : '',
			'headline'  => isset( $report['headline'] ) ? $report['headline'] : '',
			'usage'     => isset( $report['usage'] ) ? $report['usage'] : null,
		);
		if ( $id && self::exists( $id ) ) {
			$prev = self::get_blob( $id, 'ai_report' );
			$hist = ( is_array( $prev ) && ! empty( $prev['history'] ) ) ? (array) $prev['history'] : (array) get_option( 'shamgrco_ai_history', array() );
			array_unshift( $hist, $entry );
			$report['history'] = array_slice( $hist, 0, 20 );
			$ok = self::put_blob( $id, 'ai_report', $report );
			if ( $ok ) {
				update_option( 'shamgrco_last_ai', time(), false );
			}
			return $ok;
		}
		update_option( 'shamgrco_ai_report', $report, false );
		$hist = (array) get_option( 'shamgrco_ai_history', array() );
		array_unshift( $hist, $entry );
		update_option( 'shamgrco_ai_history', array_slice( $hist, 0, 20 ), false );
		update_option( 'shamgrco_last_ai', time(), false );
		return true;
	}

	/* ---------------------------------------------------------------- model from settings helpers */
	public static function model_from_settings_array( $s ) {
		$s     = is_array( $s ) ? $s : array();
		$empty = self::empty_model();
		$hubs  = isset( $s['hubs_json'] ) ? json_decode( (string) $s['hubs_json'], true ) : null;
		$mods  = isset( $s['modifiers_json'] ) ? json_decode( (string) $s['modifiers_json'], true ) : null;
		$pages = isset( $s['audit_pages'] ) ? array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $s['audit_pages'] ) ) ) ) : array();
		return self::filter_model( array(
			'hubs'         => is_array( $hubs ) ? $hubs : $empty['hubs'],
			'modifiers'    => is_array( $mods ) ? $mods : $empty['modifiers'],
			'audit_pages'  => $pages ? $pages : $empty['audit_pages'],
			'regex_brand'  => isset( $s['regex_brand'] ) ? $s['regex_brand'] : $empty['regex_brand'],
			'regex_hobby'  => isset( $s['regex_hobby'] ) ? $s['regex_hobby'] : $empty['regex_hobby'],
			'regex_buyer'  => isset( $s['regex_buyer'] ) ? $s['regex_buyer'] : $empty['regex_buyer'],
			'regex_geo'    => isset( $s['regex_geo'] ) ? $s['regex_geo'] : $empty['regex_geo'],
			'milestones'   => isset( $s['milestones'] ) ? $s['milestones'] : $empty['milestones'],
			'changelog'    => isset( $s['changelog'] ) ? $s['changelog'] : $empty['changelog'],
			'change_date'       => isset( $s['change_date'] ) ? $s['change_date'] : '',
			'context'           => isset( $s['context'] ) ? $s['context'] : $empty['context'],
			'owner_constraints' => isset( $s['owner_constraints'] ) ? $s['owner_constraints'] : $empty['owner_constraints'],
			'site_kind'         => isset( $s['site_kind'] ) ? self::normalize_site_kind( $s['site_kind'] ) : $empty['site_kind'],
			'catalog_mode'      => self::normalize_catalog_mode( isset( $s['catalog_mode'] ) ? $s['catalog_mode'] : false ),
			'peer_sites'        => isset( $s['peer_sites_text'] )
				? self::peer_sites_from_text( (string) $s['peer_sites_text'] )
				: ( isset( $s['peer_sites_json'] ) ? ( json_decode( (string) $s['peer_sites_json'], true ) ?: array() ) : ( isset( $empty['peer_sites'] ) ? $empty['peer_sites'] : array() ) ),
		) );
	}

	public static function settings_fields_from_model( $model ) {
		$empty = self::empty_model();
		$model = self::filter_model( (array) $model );
		return array(
			'hubs_json'         => wp_json_encode( isset( $model['hubs'] ) ? $model['hubs'] : $empty['hubs'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'modifiers_json'    => wp_json_encode( isset( $model['modifiers'] ) ? $model['modifiers'] : $empty['modifiers'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ),
			'peer_sites_text'   => self::peer_sites_to_text( isset( $model['peer_sites'] ) ? $model['peer_sites'] : array() ),
			'audit_pages'       => implode( "\n", isset( $model['audit_pages'] ) ? (array) $model['audit_pages'] : (array) $empty['audit_pages'] ),
			'regex_brand'       => isset( $model['regex_brand'] ) ? $model['regex_brand'] : $empty['regex_brand'],
			'regex_hobby'       => isset( $model['regex_hobby'] ) ? $model['regex_hobby'] : $empty['regex_hobby'],
			'regex_buyer'       => isset( $model['regex_buyer'] ) ? $model['regex_buyer'] : $empty['regex_buyer'],
			'regex_geo'         => isset( $model['regex_geo'] ) ? $model['regex_geo'] : $empty['regex_geo'],
			'milestones'        => isset( $model['milestones'] ) ? $model['milestones'] : $empty['milestones'],
			'changelog'         => isset( $model['changelog'] ) ? $model['changelog'] : $empty['changelog'],
			'change_date'       => isset( $model['change_date'] ) ? $model['change_date'] : '',
			'context'           => isset( $model['context'] ) ? $model['context'] : $empty['context'],
			'owner_constraints' => isset( $model['owner_constraints'] ) ? $model['owner_constraints'] : $empty['owner_constraints'],
			'site_kind'         => self::normalize_site_kind( isset( $model['site_kind'] ) ? $model['site_kind'] : $empty['site_kind'] ),
			'catalog_mode'      => self::normalize_catalog_mode( isset( $model['catalog_mode'] ) ? $model['catalog_mode'] : false ),
		);
	}

	/* ---------------------------------------------------------------- CRUD */
	public static function create( $id, $name = '', $model = null, $plan = null ) {
		$id = self::sanitize_id( $id );
		if ( ! $id ) {
			return new WP_Error( 'shamgrco_id', 'Invalid profile id.' );
		}
		if ( self::exists( $id ) ) {
			return new WP_Error( 'shamgrco_exists', 'A profile with that id already exists.' );
		}
		$dir = self::dir( $id );
		if ( ! $dir ) {
			return new WP_Error( 'shamgrco_path', 'Could not create profile path.' );
		}
		wp_mkdir_p( $dir );
		$now  = gmdate( 'c' );
		$meta = array(
			'id'             => $id,
			'name'           => $name ? $name : $id,
			'description'    => '',
			'enabled'        => true,
			'created'        => $now,
			'updated'        => $now,
			'profile_status' => 'draft',
		);
		self::write_meta( $id, $meta );
		self::write_model( $id, is_array( $model ) ? $model : self::empty_model() );
		self::put_blob( $id, 'plan', is_array( $plan ) ? $plan : array() );
		self::put_blob( $id, 'plan_done', array() );
		self::put_blob( $id, 'plan_ignored', array() );
		if ( ! self::default_id() ) {
			self::set_default( $id );
		}
		return $meta;
	}

	public static function empty_model() {
		$primary = self::default_primary_lang();
		return self::normalize_model( array(
			'hubs'         => array(),
			'modifiers'    => array( $primary => array( '' ) ),
			'audit_pages'  => array( '/' ),
			'regex_brand'  => '',
			'regex_hobby'  => '',
			'regex_buyer'  => '',
			'regex_geo'    => '',
			'milestones'   => '',
			'changelog'    => '',
			'change_date'       => '',
			'context'           => '',
			'owner_constraints' => '',
			'site_kind'         => 'services',
			'catalog_mode'      => false,
			'primary_lang'      => $primary,
			'peer_sites'        => array(),
		) );
	}

	/**
	 * Site kind from the profile model: services, shop or content (blog / editorial). Default services.
	 * Catalog-mode Woo keeps site_kind=shop; lead KPIs come from is_purchase_site() (shop and not catalog).
	 *
	 * @param string|null $id Profile id (current if null).
	 * @return string services|shop|content
	 */
	public static function site_kind( $id = null ) {
		$model = self::read_model( $id );
		$raw   = is_array( $model ) && isset( $model['site_kind'] ) ? $model['site_kind'] : 'services';
		return self::normalize_site_kind( $raw );
	}

	/**
	 * Woo catalog-only (no cart/checkout sales). Product hubs + lead KPIs.
	 *
	 * @param string|null $id Profile id (current if null).
	 * @return bool
	 */
	public static function catalog_mode( $id = null ) {
		$model = self::read_model( $id );
		if ( 'content' === self::site_kind( $id ) ) {
			return false;
		}
		return self::normalize_catalog_mode( is_array( $model ) && isset( $model['catalog_mode'] ) ? $model['catalog_mode'] : false );
	}

	/**
	 * Product-category money chrome (shop or catalog). Not the same as purchase KPIs.
	 *
	 * @param string|null $id
	 * @return bool
	 */
	public static function is_product_site( $id = null ) {
		return ( 'shop' === self::site_kind( $id ) ) || self::catalog_mode( $id );
	}

	/**
	 * Purchase / add_to_cart outcome KPIs (true shop only, not catalog).
	 *
	 * @param string|null $id
	 * @return bool
	 */
	public static function is_purchase_site( $id = null ) {
		return ( 'shop' === self::site_kind( $id ) ) && ! self::catalog_mode( $id );
	}

	/**
	 * Blog / editorial: topics (categories / tags) are the money hubs; goals are reach, engagement and signups.
	 * Content is neither a product site nor a purchase site, so every existing shop/catalog branch is skipped.
	 *
	 * @param string|null $id
	 * @return bool
	 */
	public static function is_content_site( $id = null ) {
		return 'content' === self::site_kind( $id );
	}

	/**
	 * @param mixed $raw
	 * @return string|null services|shop|content, or null if missing/unrecognised
	 */
	public static function parse_site_kind( $raw ) {
		$k = strtolower( trim( (string) $raw ) );
		if ( '' === $k ) {
			return null;
		}
		if ( in_array( $k, array( 'shop', 'ecommerce', 'e-commerce', 'store', 'woo', 'woocommerce' ), true ) ) {
			return 'shop';
		}
		if ( 'services' === $k || 'service' === $k || 'leads' === $k || 'lead' === $k ) {
			return 'services';
		}
		if ( in_array( $k, array( 'content', 'blog', 'editorial', 'publisher', 'media', 'magazine', 'news' ), true ) ) {
			return 'content';
		}
		return null;
	}

	/**
	 * @param mixed $raw
	 * @return string services|shop|content
	 */
	public static function normalize_site_kind( $raw ) {
		$p = self::parse_site_kind( $raw );
		return $p ? $p : 'services';
	}

	/**
	 * @param mixed $raw
	 * @return bool
	 */
	public static function normalize_catalog_mode( $raw ) {
		if ( is_bool( $raw ) ) {
			return $raw;
		}
		if ( is_int( $raw ) || is_float( $raw ) ) {
			return (int) $raw === 1;
		}
		$s = strtolower( trim( (string) $raw ) );
		return in_array( $s, array( '1', 'true', 'yes', 'on', 'catalog', 'catalog_mode' ), true );
	}

	public static function duplicate( $src_id, $new_id, $name = '' ) {
		$src_id = self::sanitize_id( $src_id );
		$new_id = self::sanitize_id( $new_id );
		if ( ! self::exists( $src_id ) ) {
			return new WP_Error( 'shamgrco_missing', 'Source profile not found.' );
		}
		$model = self::read_model( $src_id );
		$plan  = self::get_blob( $src_id, 'plan', array() );
		$r     = self::create( $new_id, $name ? $name : $new_id, $model, $plan );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		foreach ( array( 'plan_done', 'plan_ignored', 'ai_report' ) as $blob ) {
			$data = self::get_blob( $src_id, $blob );
			if ( null !== $data ) {
				self::put_blob( $new_id, $blob, $data );
			}
		}
		// Sanitize on copy so duplicates never keep dirty on-disk rows.
		$kpi_adj = self::get_kpi_adjustments( $src_id );
		if ( $kpi_adj ) {
			self::save_kpi_adjustments( $kpi_adj, $new_id );
		}
		self::set_profile_status( $new_id, 'needs_claude_check', array( 'clear_checked' => true, 'profile_source' => 'duplicate' ) );
		return self::read_meta( $new_id );
	}

	public static function delete( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'shamgrco_missing', 'Profile not found.' );
		}
		if ( $id === self::default_id() ) {
			$others = array_values( array_diff( self::list_ids(), array( $id ) ) );
			if ( ! $others ) {
				return new WP_Error( 'shamgrco_last', 'Cannot delete the only / default profile. Create another and set it as default first.' );
			}
			self::set_default( $others[0] );
		}
		// Orphan scrub: drop a finished/stale job that pointed at this profile; block if still running.
		$job = get_option( 'shamgrco_job' );
		if ( is_array( $job ) && ! empty( $job['profile_id'] ) && $job['profile_id'] === $id ) {
			$st = isset( $job['status'] ) ? $job['status'] : '';
			$busy = in_array( $st, array( 'running', 'waiting_user' ), true );
			if ( 'running' === $st && time() - (int) $job['updated'] >= 15 * MINUTE_IN_SECONDS ) {
				$busy = false; // stale running only, waiting_user never ages out
			}
			if ( $busy ) {
				return new WP_Error( 'shamgrco_busy', 'A job is still running or waiting for this profile. Cancel or wait, then delete.' );
			}
			delete_option( 'shamgrco_job' );
		}
		$dir = self::dir( $id );
		if ( $dir && is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/*' ) as $f ) {
				if ( is_file( $f ) ) {
					wp_delete_file( $f );
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty profile dir after files removed
			@rmdir( $dir );
		}
		if ( self::$current === $id ) {
			self::$current = null;
		}
		return true;
	}

	/** Rename display name (id stays the same). */
	public static function rename( $id, $name ) {
		$id   = self::sanitize_id( $id );
		$name = sanitize_text_field( (string) $name );
		$m    = self::read_meta( $id );
		if ( ! $m ) {
			return new WP_Error( 'shamgrco_missing', 'Profile not found.' );
		}
		if ( '' === $name ) {
			return new WP_Error( 'shamgrco_name', 'Name required.' );
		}
		$m['name']    = $name;
		$m['updated'] = gmdate( 'c' );
		return self::write_meta( $id, $m );
	}

	public static function set_enabled( $id, $enabled ) {
		$m = self::read_meta( $id );
		if ( ! $m ) {
			return new WP_Error( 'shamgrco_missing', 'Profile not found.' );
		}
		if ( ! $enabled ) {
			$enabled_count = 0;
			foreach ( self::list_all() as $row ) {
				if ( ! empty( $row['enabled'] ) && $row['id'] !== $id ) {
					$enabled_count++;
				}
			}
			if ( $enabled_count < 1 && ! empty( $m['enabled'] ) ) {
				return new WP_Error( 'shamgrco_last_en', 'Keep at least one profile enabled.' );
			}
		}
		$m['enabled'] = (bool) $enabled;
		return self::write_meta( $id, $m );
	}

	/* ---------------------------------------------------------------- import / export */
	public static function export_payload( $id, $include_data = false ) {
		$id = self::sanitize_id( $id );
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'shamgrco_missing', 'Profile not found.' );
		}
		$payload = array(
			'format'  => 'sgcprofile',
			'version' => 1,
			'meta'    => self::read_meta( $id ),
			'model'   => self::read_model( $id ),
			'plan'    => self::get_blob( $id, 'plan', array() ),
		);
		if ( $include_data ) {
			$payload['plan_done']        = self::get_blob( $id, 'plan_done', array() );
			$payload['plan_ignored']     = self::get_blob( $id, 'plan_ignored', array() );
			$payload['ai_report']        = self::get_blob( $id, 'ai_report' );
			$payload['kpi_adjustments']  = self::get_kpi_adjustments( $id );
			foreach ( array( 'kpi_data', 'kw_research', 'site_audit', 'dashboard', 'kpi_baseline' ) as $b ) {
				$payload[ $b ] = self::get_blob( $id, $b );
			}
		}
		return $payload;
	}

	public static function import_payload( $payload, $prefer_id = '', $overwrite = false ) {
		if ( ! is_array( $payload ) || empty( $payload['model'] ) ) {
			return new WP_Error( 'shamgrco_bad', 'Invalid profile file.' );
		}
		$meta = isset( $payload['meta'] ) && is_array( $payload['meta'] ) ? $payload['meta'] : array();
		$id   = self::sanitize_id( $prefer_id ? $prefer_id : ( isset( $meta['id'] ) ? $meta['id'] : '' ) );
		if ( ! $id ) {
			$id = 'imported-' . strtolower( wp_generate_password( 6, false, false ) );
		}
		if ( self::exists( $id ) && ! $overwrite ) {
			$base = $id;
			$n    = 2;
			while ( self::exists( $id ) ) {
				$id = self::sanitize_id( $base . '-' . $n );
				$n++;
				if ( $n > 50 ) {
					return new WP_Error( 'shamgrco_exists', 'Could not find a free profile id.' );
				}
			}
		}
		if ( self::exists( $id ) && $overwrite ) {
			self::write_model( $id, $payload['model'] );
			if ( isset( $payload['plan'] ) ) {
				self::put_blob( $id, 'plan', $payload['plan'] );
			}
			$m = self::read_meta( $id );
			if ( isset( $meta['name'] ) ) {
				$m['name'] = $meta['name'];
			}
			self::write_meta( $id, $m );
		} else {
			$name = isset( $meta['name'] ) ? $meta['name'] : $id;
			$r    = self::create( $id, $name, $payload['model'], isset( $payload['plan'] ) ? $payload['plan'] : array() );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		foreach ( array( 'plan_done', 'plan_ignored', 'ai_report', 'kpi_adjustments', 'kpi_data', 'kw_research', 'site_audit', 'dashboard', 'kpi_baseline' ) as $b ) {
			if ( isset( $payload[ $b ] ) && null !== $payload[ $b ] ) {
				if ( 'kpi_adjustments' === $b ) {
					self::save_kpi_adjustments( $payload[ $b ], $id );
				} else {
					self::put_blob( $id, $b, $payload[ $b ] );
				}
			}
		}
		self::set_profile_status( $id, 'needs_claude_check', array( 'clear_checked' => true, 'profile_source' => 'import' ) );
		return $id;
	}

	/* ---------------------------------------------------------------- migrate */
	public static function repair_settings_unslash() {
		$s = get_option( SHAMGRCO_Settings::OPT );
		if ( ! is_array( $s ) ) {
			return $s;
		}
		$changed = false;
		foreach ( shamgrco_default_regex() as $k => $def ) {
			if ( isset( $s[ 'regex_' . $k ] ) && $s[ 'regex_' . $k ] !== $def && stripslashes( $def ) === $s[ 'regex_' . $k ] ) {
				$s[ 'regex_' . $k ] = $def;
				$changed            = true;
			}
		}
		if ( $changed ) {
			update_option( SHAMGRCO_Settings::OPT, $s, false );
		}
		return $s;
	}

	private static function has_legacy_data() {
		$s = get_option( SHAMGRCO_Settings::OPT );
		if ( is_array( $s ) && $s ) {
			return true;
		}
		foreach ( array( 'kpi_data', 'dashboard', 'kw_research', 'site_audit' ) as $b ) {
			if ( SHAMGRCO_Store::get_root( $b ) ) {
				return true;
			}
		}
		$ai = get_option( 'shamgrco_ai_report' );
		if ( is_array( $ai ) && $ai ) {
			return true;
		}
		$done = get_option( 'shamgrco_plan_done' );
		$ign  = get_option( 'shamgrco_plan_ignored' );
		if ( ( is_array( $done ) && $done ) || ( is_array( $ign ) && $ign ) ) {
			return true;
		}
		$plan = get_option( 'shamgrco_plan', false );
		if ( is_array( $plan ) && $plan && wp_json_encode( $plan ) !== wp_json_encode( shamgrco_default_plan() ) ) {
			return true;
		}
		return false;
	}

	public static function maybe_migrate() {
		$schema = (int) get_option( self::SCHEMA_OPT, 0 );
		if ( $schema >= self::SCHEMA ) {
			return;
		}

		SHAMGRCO_Store::ensure_dir();
		self::repair_settings_unslash();
		update_option( 'shamgrco_unslash_repaired', 1, false );

		// Legacy settings/root → profile files (schema 0/1 → 2). Never jump straight to 3 here.
		if ( $schema < 2 ) {
			if ( ! self::migrate_to_schema_2() ) {
				return;
			}
			$schema = (int) get_option( self::SCHEMA_OPT, 0 );
		}

		// SCHEMA 2 → 3: flat real-language hub keys + mandatory Recheck. Do not stamp ready.
		if ( $schema < 3 ) {
			self::migrate_to_schema_3();
		}
	}

	/**
	 * SCHEMA 0/1 → 2: create profiles from legacy options / root store.
	 *
	 * @return bool True when schema is at least 2 (or stamped); false to retry later.
	 */
	private static function migrate_to_schema_2() {
		if ( ! self::has_legacy_data() ) {
			update_option( self::SCHEMA_OPT, 2, false );
			return true;
		}

		$s     = get_option( SHAMGRCO_Settings::OPT, array() );
		$model = self::model_from_settings_array( is_array( $s ) ? $s : array() );
		$plan  = get_option( 'shamgrco_plan', false );
		if ( ! is_array( $plan ) || ! $plan ) {
			$plan = shamgrco_default_plan();
		}
		// Site-agnostic id/label (never bake "Shambix" into third-party upgrades).
		$label = trim( (string) get_bloginfo( 'name' ) );
		if ( '' === $label ) {
			$label = __( 'Default', 'shambix-growth-console' );
		}
		$pid = self::sanitize_id( $label );
		if ( ! $pid ) {
			$pid = 'default';
		}
		if ( self::exists( $pid ) ) {
			$pid = 'default';
		}
		if ( self::exists( $pid ) ) {
			$pid = 'site-' . substr( md5( (string) home_url( '/' ) ), 0, 8 );
		}
		$r = self::create( $pid, $label, $model, $plan );
		if ( is_wp_error( $r ) ) {
			return false;
		}
		self::put_blob( $pid, 'plan_done', (array) get_option( 'shamgrco_plan_done', array() ) );
		self::put_blob( $pid, 'plan_ignored', (array) get_option( 'shamgrco_plan_ignored', array() ) );
		$ai = get_option( 'shamgrco_ai_report' );
		if ( is_array( $ai ) ) {
			$hist = (array) get_option( 'shamgrco_ai_history', array() );
			$ai['history'] = array_slice( $hist, 0, 20 );
			self::put_blob( $pid, 'ai_report', $ai );
		}
		self::finish_legacy_root_copy( $pid );
		if ( ! self::verify_profile( $pid ) ) {
			return false; // Leave schema < 2 so migrate retries on next load.
		}
		self::set_default( $pid );
		self::stamp_migrated_ready( $pid, 'migrated_legacy' );
		update_option( self::SCHEMA_OPT, 2, false );
		return true;
	}

	/**
	 * SCHEMA 2 → 3: remap hubs/modifiers to real language keys; wipe kw_research; force Recheck.
	 * Always stamps schema 3 even if one profile fails (dual-read + needs_claude_check + log).
	 */
	private static function migrate_to_schema_3() {
		$primary = self::default_primary_lang();
		$remapped = 0;
		foreach ( self::list_ids() as $id ) {
			$model = self::read_model( $id );
			if ( ! is_array( $model ) ) {
				continue;
			}
			$hubs = isset( $model['hubs'] ) && is_array( $model['hubs'] ) ? $model['hubs'] : array();
			foreach ( $hubs as $hk => $hub ) {
				$hubs[ $hk ] = self::remap_hub_v2_to_v3( is_array( $hub ) ? $hub : array(), $primary );
			}
			$model['hubs']         = $hubs;
			$model['primary_lang'] = $primary;
			$model['modifiers']    = self::remap_modifiers_v2_to_v3(
				isset( $model['modifiers'] ) ? $model['modifiers'] : array(),
				$primary
			);
			if ( ! self::write_model( $id, $model ) ) {
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add( 'profiles', false, 'schema3_lang', 'Failed writing remapped model for profile ' . $id );
				}
				continue;
			}
			self::delete_blob( $id, 'kw_research' );
			self::set_profile_status(
				$id,
				'needs_claude_check',
				array(
					'clear_checked'  => true,
					'profile_source' => 'schema3_lang',
				)
			);
			$remapped++;
		}
		update_option( self::SCHEMA_OPT, 3, false );
		if ( $remapped > 0 ) {
			self::set_edit_flash(
				array(
					'kind'    => 'notice',
					'message' => __( 'Site languages were updated. Open Profiles and run Recheck before Refresh.', 'shambix-growth-console' ),
				)
			);
		}
	}

	/** True when meta.json exists and is readable for $id. */
	private static function verify_profile( $id ) {
		$m = self::read_meta( $id );
		return is_array( $m ) && ! empty( $m['id'] ) && self::exists( $id );
	}

	/** COPY root store blobs into profiles/{id}/ (leave originals). */
	private static function finish_legacy_root_copy( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! $id ) {
			return;
		}
		foreach ( self::STORE_BLOBS as $name ) {
			$existing = self::get_blob( $id, $name );
			if ( null !== $existing ) {
				continue;
			}
			$root = SHAMGRCO_Store::get_root( $name );
			if ( null !== $root ) {
				self::put_blob( $id, $name, $root );
			}
		}
	}

	/* ---------------------------------------------------------------- admin POST actions */
	public static function handle_admin_actions() {
		if ( empty( $_POST['shamgrco_profile_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'shamgrco_profiles' );
		$action = sanitize_key( wp_unslash( $_POST['shamgrco_profile_action'] ) );
		$pid_post = isset( $_POST['profile_id'] ) ? self::sanitize_id( sanitize_text_field( wp_unslash( $_POST['profile_id'] ) ) ) : '';
		$redir  = admin_url( 'admin.php?page=shamgrco-profiles' );
		if ( in_array( $action, array( 'save_model', 'import_overwrite' ), true ) && $pid_post ) {
			// Cache-buster query args so CF / host admin caches cannot serve a stale empty notice.
			$redir = add_query_arg(
				array(
					'page'       => 'shamgrco-profiles',
					'edit'       => $pid_post,
					'shamgrco_notice' => '1',
					'_sgc'       => (string) time(),
				),
				admin_url( 'admin.php' )
			);
		}

		if ( 'save_model' === $action ) {
			$r = self::save_model_from_post( $pid_post );
			if ( is_wp_error( $r ) ) {
				if ( $pid_post ) {
					self::set_edit_flash( array(
						'ok'         => false,
						'source'     => 'manual_save',
						'profile_id' => $pid_post,
						'error'      => $r->get_error_message(),
					) );
				} else {
					add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
				}
			}
			// Success flash is set inside save_model_from_post.
		} elseif ( 'create' === $action ) {
			$id   = $pid_post;
			$name = isset( $_POST['profile_name'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_name'] ) ) : $id;
			$r    = self::create( $id, $name, self::empty_model(), array() );
			if ( is_wp_error( $r ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
			} else {
				add_settings_error( 'shamgrco_profiles', 'ok', 'Profile created (draft). Run AI Build on the edit page.', 'updated' );
				$redir = admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $id ) );
			}
		} elseif ( 'set_default' === $action ) {
			self::set_default( $pid_post );
		} elseif ( 'enable' === $action || 'disable' === $action ) {
			$r = self::set_enabled( $pid_post, 'enable' === $action );
			if ( is_wp_error( $r ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
			}
		} elseif ( 'delete' === $action ) {
			$r = self::delete( $pid_post );
			if ( is_wp_error( $r ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
			}
		} elseif ( 'duplicate' === $action ) {
			$nid = $pid_post . '-copy';
			$r   = self::duplicate( $pid_post, $nid );
			if ( is_wp_error( $r ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
			} else {
				add_settings_error( 'shamgrco_profiles', 'ok', 'Duplicated, needs AI recheck.', 'updated' );
			}
		} elseif ( 'rename' === $action ) {
			$r = self::rename( $pid_post, isset( $_POST['profile_name'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_name'] ) ) : '' );
			if ( is_wp_error( $r ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
			} elseif ( ! $r ) {
				add_settings_error( 'shamgrco_profiles', 'err', 'Rename failed.' );
			} else {
				add_settings_error( 'shamgrco_profiles', 'ok', 'Profile renamed.', 'updated' );
			}
		} elseif ( 'import' === $action && ! empty( $_FILES['profile_file']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path validated via is_uploaded_file()
			$tmp = wp_unslash( $_FILES['profile_file']['tmp_name'] );
			if ( ! is_uploaded_file( $tmp ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', 'Invalid upload.' );
			} else {
				$raw = json_decode( (string) file_get_contents( $tmp ), true );
				$r   = self::import_payload( $raw, '', false );
				if ( is_wp_error( $r ) ) {
					add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
				} else {
					add_settings_error( 'shamgrco_profiles', 'ok', 'Imported profile: ' . $r . ' (needs AI recheck).', 'updated' );
					$redir = admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $r ) );
				}
			}
		} elseif ( 'import_overwrite' === $action && ! empty( $_FILES['profile_file']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path validated via is_uploaded_file()
			$tmp = wp_unslash( $_FILES['profile_file']['tmp_name'] );
			if ( ! is_uploaded_file( $tmp ) ) {
				add_settings_error( 'shamgrco_profiles', 'err', 'Invalid upload.' );
			} else {
				$raw = json_decode( (string) file_get_contents( $tmp ), true );
				$r   = self::import_payload( $raw, $pid_post, true );
				if ( is_wp_error( $r ) ) {
					add_settings_error( 'shamgrco_profiles', 'err', $r->get_error_message() );
				} else {
					add_settings_error( 'shamgrco_profiles', 'ok', 'Imported overwrite, needs AI recheck.', 'updated' );
				}
			}
		}
		set_transient( self::settings_errors_transient_key(), get_settings_errors( 'shamgrco_profiles' ), 30 );
		wp_safe_redirect( $redir );
		exit;
	}

	/**
	 * Full-merge Profiles save from POST. Status rules: structural → needs_claude_check; milestones/change_date/site_kind/catalog_mode only stay ready.
	 * @return true|WP_Error
	 */
	public static function save_model_from_post( $id ) {
		$id = self::sanitize_id( $id );
		if ( ! $id || ! self::exists( $id ) ) {
			return new WP_Error( 'shamgrco_missing', 'Profile not found.' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- caller handle_admin_actions() verifies check_admin_referer( 'shamgrco_profiles' )
		if ( ! empty( $_POST['profile_name'] ) ) {
			self::rename( $id, sanitize_text_field( wp_unslash( $_POST['profile_name'] ) ) );
		}
		if ( ! empty( $_POST['reset_config'] ) ) {
			self::write_model( $id, self::empty_model() );
			self::set_profile_status( $id, 'draft', array( 'clear_checked' => true, 'profile_source' => 'reset' ) );
			self::set_edit_flash( array(
				'ok'         => true,
				'source'     => 'manual_save',
				'profile_id' => $id,
				'existing'   => true,
				'sections'   => array(
					__( 'Business context', 'shambix-growth-console' ),
					__( 'Owner constraints', 'shambix-growth-console' ),
					__( 'Money hubs', 'shambix-growth-console' ),
					__( 'Keyword modifiers', 'shambix-growth-console' ),
					__( 'Pages to audit', 'shambix-growth-console' ),
					__( 'Brand (regex)', 'shambix-growth-console' ),
					__( 'Hobbyist (regex)', 'shambix-growth-console' ),
					__( 'Buyer-intent (regex)', 'shambix-growth-console' ),
					__( 'Geo (regex)', 'shambix-growth-console' ),
				),
				'notes'      => array( __( 'Site model reset to empty stubs. Run AI Build again.', 'shambix-growth-console' ) ),
			) );
			return true;
		}
		$before = self::read_model( $id );
		$base   = self::settings_fields_from_model( $before ? $before : self::empty_model() );
		$posted = array();
		foreach ( array( 'hubs_json', 'modifiers_json', 'peer_sites_text', 'audit_pages', 'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo', 'milestones', 'change_date', 'context', 'owner_constraints', 'site_kind', 'catalog_mode' ) as $k ) {
			if ( ! isset( $_POST[ $k ] ) || ! is_string( $_POST[ $k ] ) ) {
				continue;
			}
			// Sanitize on intake (json_decode is not sanitization; hubs/modifiers re-validated as JSON below).
			if ( in_array( $k, array( 'site_kind', 'catalog_mode', 'change_date' ), true ) ) {
				$posted[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ) );
			} else {
				$posted[ $k ] = sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// Preserve changelog (no edit UI).
		$posted['changelog'] = isset( $before['changelog'] ) ? $before['changelog'] : '';

		foreach ( array( 'hubs_json' => 'Money hubs', 'modifiers_json' => 'Keyword modifiers' ) as $k => $label ) {
			if ( ! isset( $posted[ $k ] ) ) {
				continue;
			}
			$raw = trim( (string) $posted[ $k ] );
			if ( '' === $raw ) {
				$posted[ $k ] = $base[ $k ];
				delete_transient( 'shamgrco_invalid_' . $k . '_' . get_current_user_id() );
				continue;
			}
			$j  = json_decode( $raw, true );
			$ok = ( JSON_ERROR_NONE === json_last_error() ) && is_array( $j );
			if ( ! $ok ) {
				set_transient( 'shamgrco_invalid_' . $k . '_' . get_current_user_id(), $posted[ $k ], 5 * MINUTE_IN_SECONDS );
				$why = JSON_ERROR_NONE !== json_last_error()
					? json_last_error_msg()
					: 'must be a JSON object or array (not a string/number/boolean)';
				return new WP_Error( 'shamgrco_json', $label . ' not saved: invalid JSON (' . $why . ').' );
			}
			delete_transient( 'shamgrco_invalid_' . $k . '_' . get_current_user_id() );
			$posted[ $k ] = wp_json_encode( $j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		foreach ( array( 'brand', 'hobby', 'buyer', 'geo' ) as $rk ) {
			$key = 'regex_' . $rk;
			if ( ! isset( $posted[ $key ] ) ) {
				continue;
			}
			$rx = trim( $posted[ $key ] );
			if ( '' !== $rx ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- intentional compile check
				if ( false === @preg_match( '~' . str_replace( '~', '\~', $rx ) . '~iu', '' ) ) {
					set_transient( 'shamgrco_invalid_' . $key . '_' . get_current_user_id(), $rx, 5 * MINUTE_IN_SECONDS );
					$perr = function_exists( 'preg_last_error_msg' ) ? preg_last_error_msg() : 'PCRE error';
					return new WP_Error( 'shamgrco_rx', ucfirst( $rk ) . ' regex not saved: does not compile (' . $perr . ').' );
				}
			}
			delete_transient( 'shamgrco_invalid_' . $key . '_' . get_current_user_id() );
			$posted[ $key ] = $rx;
		}
		if ( isset( $posted['change_date'] ) ) {
			$cd = trim( $posted['change_date'] );
			$posted['change_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $cd ) ? $cd : '';
		}
		if ( isset( $posted['site_kind'] ) ) {
			$posted['site_kind'] = self::normalize_site_kind( $posted['site_kind'] );
		}
		// Checkbox: absent from POST means false.
		$posted['catalog_mode'] = self::normalize_catalog_mode( isset( $posted['catalog_mode'] ) ? $posted['catalog_mode'] : false );
		foreach ( array( 'context', 'owner_constraints', 'audit_pages', 'milestones' ) as $k ) {
			if ( isset( $posted[ $k ] ) ) {
				$posted[ $k ] = sanitize_textarea_field( $posted[ $k ] );
			}
		}
		$merged = array_merge( $base, $posted );
		// Empty hubs JSON intentional, don't revive defaults via model_from_settings_array.
		$hubs = isset( $merged['hubs_json'] ) ? json_decode( (string) $merged['hubs_json'], true ) : null;
		$mods = isset( $merged['modifiers_json'] ) ? json_decode( (string) $merged['modifiers_json'], true ) : null;
		$peers = isset( $merged['peer_sites_text'] )
			? self::peer_sites_from_text( (string) $merged['peer_sites_text'] )
			: ( isset( $before['peer_sites'] ) ? $before['peer_sites'] : array() );
		$pages_raw = isset( $merged['audit_pages'] ) ? array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $merged['audit_pages'] ) ) ) ) : array();
		$pages     = array();
		foreach ( $pages_raw as $p ) {
			$n = self::normalize_watch_path( $p );
			if ( ! is_wp_error( $n ) ) {
				$pages[] = $n;
			}
		}
		$pages    = array_values( array_unique( $pages ) );
		$cat_mode = self::normalize_catalog_mode( isset( $merged['catalog_mode'] ) ? $merged['catalog_mode'] : false );
		$kind     = isset( $merged['site_kind'] ) ? self::normalize_site_kind( $merged['site_kind'] ) : 'services';
		// primary_lang is inventory/migrate-owned; Profiles form has no field — never wipe on soft save.
		$primary_keep = '';
		if ( is_array( $before ) && ! empty( $before['primary_lang'] ) ) {
			$primary_keep = (string) $before['primary_lang'];
		}
		$model = self::filter_model( array(
			'hubs'              => is_array( $hubs ) ? $hubs : array(),
			'modifiers'         => is_array( $mods ) ? $mods : array( self::default_primary_lang() => array( '' ) ),
			'audit_pages'       => $pages ? $pages : array( '/' ),
			'regex_brand'       => isset( $merged['regex_brand'] ) ? $merged['regex_brand'] : '',
			'regex_hobby'       => isset( $merged['regex_hobby'] ) ? $merged['regex_hobby'] : '',
			'regex_buyer'       => isset( $merged['regex_buyer'] ) ? $merged['regex_buyer'] : '',
			'regex_geo'         => isset( $merged['regex_geo'] ) ? $merged['regex_geo'] : '',
			'milestones'        => isset( $merged['milestones'] ) ? $merged['milestones'] : '',
			'changelog'         => isset( $merged['changelog'] ) ? $merged['changelog'] : '',
			'change_date'       => isset( $merged['change_date'] ) ? $merged['change_date'] : '',
			'context'           => isset( $merged['context'] ) ? $merged['context'] : '',
			'owner_constraints' => isset( $merged['owner_constraints'] ) ? $merged['owner_constraints'] : '',
			'site_kind'         => $kind,
			'catalog_mode'      => $cat_mode,
			'peer_sites'        => $peers,
			'primary_lang'      => $primary_keep,
		) );
		self::write_model( $id, $model );

		$was_ready = self::is_ready( $id );
		$structural_keys = array( 'hubs', 'modifiers', 'audit_pages', 'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo', 'context' );
		$struct_changed = false;
		$hubs_changed   = false;
		$before_f = $before ? self::filter_model( $before ) : array();
		foreach ( $structural_keys as $k ) {
			$a = isset( $before_f[ $k ] ) ? $before_f[ $k ] : null;
			$b = isset( $model[ $k ] ) ? $model[ $k ] : null;
			if ( wp_json_encode( $a ) !== wp_json_encode( $b ) ) {
				$struct_changed = true;
				if ( 'hubs' === $k ) {
					$hubs_changed = true;
				}
			}
		}
		// Soft keys: stay ready (no Claude recheck).
		// Chart/site-kind keys may rebuild dashboard; owner_constraints only affects the next Advice run.
		$chart_changed  = false;
		$advice_changed = false;
		foreach ( array( 'milestones', 'change_date', 'site_kind', 'catalog_mode' ) as $k ) {
			$a = isset( $before_f[ $k ] ) ? $before_f[ $k ] : null;
			$b = isset( $model[ $k ] ) ? $model[ $k ] : null;
			if ( wp_json_encode( $a ) !== wp_json_encode( $b ) ) {
				$chart_changed = true;
			}
		}
		$oc_before = isset( $before_f['owner_constraints'] ) ? (string) $before_f['owner_constraints'] : '';
		$oc_after  = isset( $model['owner_constraints'] ) ? (string) $model['owner_constraints'] : '';
		if ( $oc_before !== $oc_after ) {
			$advice_changed = true;
		}
		$peers_before = isset( $before_f['peer_sites'] ) ? $before_f['peer_sites'] : array();
		$peers_after  = isset( $model['peer_sites'] ) ? $model['peer_sites'] : array();
		if ( wp_json_encode( $peers_before ) !== wp_json_encode( $peers_after ) ) {
			$advice_changed = true;
		}
		$notes = array();
		if ( $cat_mode && 'shop' === $kind ) {
			$notes[] = __( 'Catalog mode is on with Shop: product-category hubs stay, outcome KPI stays leads / inquiries (not purchases).', 'shambix-growth-console' );
		} elseif ( $cat_mode && 'services' === $kind ) {
			$notes[] = __( 'Catalog mode is on with Services. If Woo products are the main business, set Site kind to Shop / ecommerce (catalog mode can stay checked).', 'shambix-growth-console' );
		}
		$kind_before = isset( $before_f['site_kind'] ) ? self::normalize_site_kind( $before_f['site_kind'] ) : 'services';
		if ( 'content' === $kind && 'content' !== $kind_before ) {
			$notes[] = __( 'Blog / editorial: run AI Recheck, then Refresh data, so hubs become topics and keyword seeds match.', 'shambix-growth-console' );
		}
		if ( $struct_changed && $was_ready ) {
			self::set_profile_status( $id, 'needs_claude_check', array( 'clear_checked' => true ) );
			if ( $hubs_changed ) {
				$notes[] = __( 'Hubs changed: run AI Recheck, then Refresh data to apply the hub URL map.', 'shambix-growth-console' );
			} else {
				$notes[] = __( 'Structural changes need AI Recheck before Refresh.', 'shambix-growth-console' );
			}
		} elseif ( ! $struct_changed && $chart_changed && $was_ready ) {
			// Stay ready; rebuild dashboard if kpi exists.
			if ( self::get_blob( $id, 'kpi_data' ) && class_exists( 'SHAMGRCO_Jobs' ) ) {
				self::set_current( $id );
				try {
					SHAMGRCO_Jobs::build();
					$notes[] = __( 'Site kind / milestones / change date updated; dashboard rebuilt.', 'shambix-growth-console' );
				} catch ( Exception $e ) {
					$notes[] = sprintf(
						/* translators: %s: error message */
						__( 'Saved. Rebuild required on Dashboard (build failed: %s).', 'shambix-growth-console' ),
						$e->getMessage()
					);
				}
			} else {
				$notes[] = __( 'Saved. Rebuild the dashboard after the next Refresh to update charts.', 'shambix-growth-console' );
			}
			if ( $advice_changed ) {
				$notes[] = __( 'Owner constraints or sites like yours updated. They apply on the next Advice run (no Recheck needed).', 'shambix-growth-console' );
			}
		} elseif ( ! $struct_changed && $advice_changed && $was_ready ) {
			$notes[] = __( 'Owner constraints or sites like yours updated. They apply on the next Advice run (no Recheck needed).', 'shambix-growth-console' );
		} elseif ( ! $model['hubs'] && '' === trim( (string) $model['context'] ) ) {
			self::set_profile_status( $id, 'draft', array( 'clear_checked' => true ) );
		}

		$sections       = self::model_changed_sections( $before_f, $model );
		$paths_changed  = class_exists( 'SHAMGRCO_Advisor' ) && SHAMGRCO_Advisor::model_paths_need_refresh( $before_f, $model );
		$uid            = get_current_user_id();
		if ( $paths_changed && $uid ) {
			set_transient( 'shamgrco_notice_refresh_' . $uid, 1, DAY_IN_SECONDS );
		}
		self::set_edit_flash( array(
			'ok'            => true,
			'source'        => 'manual_save',
			'profile_id'    => $id,
			'existing'      => self::model_was_populated( $before_f ),
			'sections'      => $sections,
			'notes'         => $notes,
			'paths_refresh' => $paths_changed,
		) );
		return true;
	}

	public static function ajax_export() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'forbidden', 403 );
		}
		$id = isset( $_GET['profile'] ) ? self::sanitize_id( sanitize_text_field( wp_unslash( $_GET['profile'] ) ) ) : '';
		$p  = self::export_payload( $id, ! empty( $_GET['data'] ) );
		if ( is_wp_error( $p ) ) {
			wp_die( esc_html( $p->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sgc-profile-' . $id . '.json"' );
		echo wp_json_encode( $p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		exit;
	}

	/** Blank template = sgcprofile wrapper + empty_model (import → needs_claude_check). */
	public static function ajax_export_blank() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'forbidden', 403 );
		}
		$payload = array(
			'format'  => 'sgcprofile',
			'version' => 1,
			'meta'    => array(
				'id'             => 'blank',
				'name'           => 'Blank profile',
				'enabled'        => true,
				'profile_status' => 'draft',
			),
			'model'   => self::empty_model(),
			'plan'    => array(),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sgc-profile-blank.json"' );
		echo wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		exit;
	}

	/** Resolve profile from request (GET/POST), else default. */
	public static function resolve_request_profile() {
		$id = '';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only profile switch in admin UI; capability-gated callers
		if ( isset( $_REQUEST['profile'] ) ) {
			$id = self::sanitize_id( sanitize_text_field( wp_unslash( $_REQUEST['profile'] ) ) );
		} elseif ( isset( $_REQUEST['profile_id'] ) ) {
			$id = self::sanitize_id( sanitize_text_field( wp_unslash( $_REQUEST['profile_id'] ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $id && self::exists( $id ) ) {
			$meta = self::read_meta( $id );
			if ( $meta && ! empty( $meta['enabled'] ) ) {
				return self::set_current( $id );
			}
		}
		return self::set_current( self::default_id() );
	}
}
