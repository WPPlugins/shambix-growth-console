<?php
/**
 * Growth Cloud client: AI messages proxy + account/me (+ enroll/attest).
 * Enabled when a Cloud API key is set in Settings.
 * Trends: use SHAMGRCO_Trends (optional DataForSEO login in Settings) — not this client.
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Cloud {
	const OPT_KEY = 'cloud_api_key';
	const ME_TRANSIENT = 'shamgrco_cloud_me';
	const USAGE_TRANSIENT = 'shamgrco_cloud_usage';
	const ATTEST_OPT = 'shamgrco_cloud_attest';

	/** Production Worker URL (override via SHAMGRCO_CLOUD_API_URL in wp-config for operator staging). */
	const DEFAULT_URL = 'https://sgc-growth-cloud.sgc-shambix.workers.dev';
	/** Official customer portal (custom domain). Only authorized host for keys + credits. */
	const PORTAL_URL = 'https://growthcloud.shambix.com';
	/** Same Pages project — use if the custom domain is down or not yet Active. */
	const PORTAL_URL_FALLBACK = 'https://sgc-portal.pages.dev';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function enabled() {
		return (bool) self::api_key();
	}

	public static function invalidate_account_cache() {
		delete_transient( self::ME_TRANSIENT );
		delete_transient( self::USAGE_TRANSIENT );
	}

	/**
	 * Patch cached /v1/me balance after a debit.
	 * Worker may return sgc_balance (current) or shamgrco_balance / balance (aliases).
	 * Only updates an existing cache entry (avoids a balance-only stub looking like a full /me).
	 *
	 * @param int|float|string|null $balance
	 */
	public static function remember_balance( $balance ) {
		if ( null === $balance || '' === $balance ) {
			return;
		}
		$hit = get_transient( self::ME_TRANSIENT );
		if ( ! is_array( $hit ) ) {
			return;
		}
		$hit['balance'] = (int) $balance;
		set_transient( self::ME_TRANSIENT, $hit, 5 * MINUTE_IN_SECONDS );
		// Balance moved → recent usage list is stale.
		delete_transient( self::USAGE_TRANSIENT );
	}

	/**
	 * After invalidate (e.g. 402), seed a minimal balance so UI can paint until the next /v1/me.
	 *
	 * @param int|float|string|null $balance
	 */
	private static function seed_balance_cache( $balance ) {
		if ( null === $balance || '' === $balance ) {
			return;
		}
		set_transient(
			self::ME_TRANSIENT,
			array(
				'balance' => (int) $balance,
				'label'   => '',
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/** Clear site attest (call when API key changes/clears). */
	public static function clear_attest() {
		delete_option( self::ATTEST_OPT );
		self::invalidate_account_cache();
	}

	/**
	 * Whether enroll/attest is skipped (filter-supplied; default false).
	 *
	 * @return bool
	 */
	public static function skip_attest() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy BC alias before shamgrco rename.
		$skip = apply_filters( 'sgc_cloud_skip_attest', false );
		return (bool) apply_filters( 'shamgrco_cloud_skip_attest', $skip );
	}

	public static function attest_secret() {
		if ( self::skip_attest() ) {
			return '';
		}
		$raw = get_option( self::ATTEST_OPT, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return '';
		}
		if ( class_exists( 'SHAMGRCO_Settings' ) ) {
			return SHAMGRCO_Settings::unwrap( $raw );
		}
		return class_exists( 'SHAMGRCO_Crypto' ) ? SHAMGRCO_Crypto::decrypt( $raw ) : '';
	}

	public static function register_rest() {
		register_rest_route(
			'sgc/v1',
			'/cloud-challenge',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_challenge' ),
				'args'                => array(
					'nonce' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
		register_rest_route(
			'sgc/v1',
			'/cloud-install-attest',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_install_attest' ),
			)
		);
	}

	/** Worker → WP: prove this install has the Cloud API key. */
	public static function rest_challenge( $request ) {
		$nonce = (string) $request->get_param( 'nonce' );
		$key   = self::api_key();
		if ( ! $nonce || ! $key ) {
			return new WP_Error( 'shamgrco_challenge', 'Cloud API key not configured on this site.', array( 'status' => 404 ) );
		}
		return array(
			'proof' => hash_hmac( 'sha256', $nonce, $key ),
			'home'  => home_url( '/' ),
		);
	}

	/** Worker → WP: install attest secret after successful challenge (never returned to portal callers). */
	public static function rest_install_attest( $request ) {
		$auth = (string) $request->get_header( 'authorization' );
		$token = ( 0 === stripos( $auth, 'Bearer ' ) ) ? trim( substr( $auth, 7 ) ) : '';
		$key   = self::api_key();
		if ( ! $key || ! $token || ! hash_equals( $key, $token ) ) {
			return new WP_Error( 'shamgrco_attest_auth', 'Unauthorized.', array( 'status' => 401 ) );
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$secret = isset( $params['attest_secret'] ) ? (string) $params['attest_secret'] : '';
		if ( ! $secret || 0 !== strpos( $secret, 'sgca_' ) ) {
			return new WP_Error( 'shamgrco_attest_body', 'Invalid attest secret.', array( 'status' => 400 ) );
		}
		if ( ! class_exists( 'SHAMGRCO_Crypto' ) || ! SHAMGRCO_Crypto::available() ) {
			return new WP_Error( 'shamgrco_openssl', 'PHP OpenSSL is required to store attest secrets securely.', array( 'status' => 503 ) );
		}
		$stored = SHAMGRCO_Crypto::encrypt( $secret );
		if ( '' === $stored ) {
			return new WP_Error( 'shamgrco_openssl', 'Could not encrypt attest secret.', array( 'status' => 503 ) );
		}
		update_option( self::ATTEST_OPT, $stored, false );
		self::invalidate_account_cache();
		return array( 'ok' => true );
	}

	/**
	 * Bind this WP install to the Cloud site key (Worker challenges this host, then pushes attest).
	 * @return true|WP_Error
	 */
	public static function enroll() {
		if ( self::skip_attest() ) {
			return true;
		}
		if ( ! self::enabled() ) {
			return new WP_Error( 'shamgrco_cloud_off', 'Add a Growth Cloud API key in Settings.' );
		}
		$url = self::api_url() . '/v1/enroll';
		$t0  = microtime( true );
		// Shared hosts are slow to answer the Worker challenge + install round-trip.
		$res = wp_remote_post( $url, array(
			'timeout' => 90,
			'headers' => self::bearer_headers( false ),
			'body'    => '{}',
		) );
		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $res ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $res->get_error_code(), 'enroll failed', null, $res->get_error_message(), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$body = json_decode( $raw, true );
		if ( 200 !== $code || ! is_array( $body ) || empty( $body['enrolled'] ) ) {
			$err = self::http_error( $code, is_array( $body ) ? $body : $raw, 'Cloud enroll failed' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $code, 'enroll HTTP ' . $code, null, is_array( $body ) ? $body : self::summarize_http_body( $raw, $code ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return $err;
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'cloud', true, $code, 'enroll ok', null, array( 'site_id' => isset( $body['site_id'] ) ? $body['site_id'] : '' ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
		}
		return true;
	}

	/**
	 * Cached GET /v1/me for admin UI (balance / label).
	 * @param bool $force Bypass transient.
	 * @return array|WP_Error|null null when Cloud key not set
	 */
	public static function account_cached( $force = false ) {
		if ( ! self::enabled() ) {
			return null;
		}
		if ( ! $force ) {
			$hit = get_transient( self::ME_TRANSIENT );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}
		$me = self::account_me();
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		set_transient( self::ME_TRANSIENT, $me, 5 * MINUTE_IN_SECONDS );
		return $me;
	}

	/**
	 * Compact status for admin notices / dashboard bar.
	 * @return array{connected:bool,balance:?int,label:string,portal:string,error:string}
	 */
	public static function ui_status( $force = false ) {
		$had = false;
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::set_activity_override( '' );
			$had = true;
		}
		try {
			// Buy / Credits links use credits URL (author hatch). Bare portal_url stays for Help/legal.
			$portal = self::portal_credits_url();
			if ( ! self::enabled() ) {
				return array(
					'connected' => false,
					'balance'   => null,
					'label'     => '',
					'portal'    => $portal,
					'error'     => '',
					'key_set'   => false,
				);
			}
			$me = self::account_cached( $force );
			if ( is_wp_error( $me ) ) {
				return array(
					'connected' => false,
					'balance'   => null,
					'label'     => '',
					'portal'    => $portal,
					'error'     => $me->get_error_message(),
					'key_set'   => true,
				);
			}
			return array(
				'connected' => true,
				'balance'   => isset( $me['balance'] ) ? (int) $me['balance'] : null,
				'label'     => isset( $me['label'] ) ? (string) $me['label'] : '',
				'portal'    => $portal,
				'error'     => '',
				'key_set'   => true,
			);
		} finally {
			if ( $had ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
	}

	public static function portal_url() {
		$url = apply_filters( 'shamgrco_cloud_portal_url', self::PORTAL_URL );
		return is_string( $url ) && $url ? untrailingslashit( $url ) : self::PORTAL_URL;
	}

	/**
	 * Portal URL for Buy / Get Credits. When SHAMGRCO_STRIPE_TEST_HATCH is defined (wp-config),
	 * seeds a one-time query param the portal stores for test-mode Checkout (Worker allowlist).
	 * Author-only; never document in Help/readme. Hatch must be ≥16 chars (Worker rejects shorter).
	 */
	public static function portal_credits_url() {
		$url = self::portal_url();
		if ( defined( 'SHAMGRCO_STRIPE_TEST_HATCH' ) && is_string( SHAMGRCO_STRIPE_TEST_HATCH ) && strlen( SHAMGRCO_STRIPE_TEST_HATCH ) >= 16 ) {
			$url = add_query_arg( 'shamgrco_sth', rawurlencode( SHAMGRCO_STRIPE_TEST_HATCH ), $url );
		}
		return $url;
	}

	/** Same Cloudflare Pages project as PORTAL_URL — *.pages.dev hostname if the custom domain is down. */
	public static function portal_url_fallback() {
		return untrailingslashit( self::PORTAL_URL_FALLBACK );
	}

	/**
	 * Legal docs on the portal (static HTML for crawlers / Google OAuth verification).
	 * Prefer extensionless paths (`/privacy`, `/terms`): HTTP 200. `.html` is also served 200 via Pages middleware.
	 * @param string $slug terms|privacy
	 */
	public static function legal_url( $slug = 'terms' ) {
		$slug = in_array( $slug, array( 'terms', 'privacy' ), true ) ? $slug : 'terms';
		return self::portal_url() . '/' . $slug;
	}

	public static function api_url() {
		if ( defined( 'SHAMGRCO_CLOUD_API_URL' ) && SHAMGRCO_CLOUD_API_URL ) {
			return untrailingslashit( (string) SHAMGRCO_CLOUD_API_URL );
		}
		$def = apply_filters( 'shamgrco_cloud_default_url', self::DEFAULT_URL );
		return is_string( $def ) && $def ? untrailingslashit( $def ) : '';
	}

	public static function api_key() {
		$k = SHAMGRCO_Settings::get( self::OPT_KEY );
		if ( is_string( $k ) && $k ) {
			return SHAMGRCO_Settings::unwrap( $k );
		}
		return '';
	}

	private static function bearer_headers( $with_attest = true ) {
		$h = array(
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . self::api_key(),
		);
		$home = home_url();
		if ( $home ) {
			$h['X-SGC-Home'] = $home;
		}
		if ( $with_attest && ! self::skip_attest() ) {
			$attest = self::attest_secret();
			if ( $attest ) {
				$h['X-SGC-Attest'] = $attest;
			}
		}
		return $h;
	}

	/**
	 * Map Advisor mode → Cloud usage purpose (Worker allowlist).
	 * report → analysis for customer-facing labels.
	 *
	 * @param string $purpose
	 * @return string profile|analysis|ask|''
	 */
	private static function normalize_purpose( $purpose ) {
		$p = strtolower( trim( (string) $purpose ) );
		if ( 'report' === $p ) {
			return 'analysis';
		}
		if ( in_array( $p, array( 'profile', 'analysis', 'ask' ), true ) ) {
			return $p;
		}
		return '';
	}

	/**
	 * Map Worker HTTP error bodies to WP_Error (incl. home_mismatch / attest).
	 * @param int          $code
	 * @param array|string $body
	 * @param string       $fallback
	 * @return WP_Error
	 */
	private static function http_error( $code, $body, $fallback ) {
		$err = is_array( $body ) && ! empty( $body['error'] ) ? (string) $body['error'] : '';
		$msg = is_array( $body ) && ! empty( $body['message'] ) ? (string) $body['message'] : '';
		if ( ! $msg && ! is_array( $body ) && is_string( $body ) ) {
			$msg = self::summarize_http_body( $body, $code );
		}
		if ( 'home_mismatch' === $err ) {
			return new WP_Error(
				'shamgrco_cloud_home',
				$msg ? $msg : 'This API key is not registered to this website. Check your sites and API keys in the Portal.'
			);
		}
		if ( in_array( $err, array( 'not_enrolled', 'attest_required', 'attest_invalid', 'enroll_challenge_failed', 'enroll_unreachable', 'enroll_install_failed', 'enroll_install_unreachable', 'enroll_challenge_http', 'enroll_challenge_body' ), true ) ) {
			return new WP_Error( 'shamgrco_cloud_attest', $msg ? $msg : $fallback, array( 'attest_err' => $err ) );
		}
		if ( $msg ) {
			return new WP_Error( 'shamgrco_cloud_http', $msg );
		}
		if ( $err ) {
			return new WP_Error( 'shamgrco_cloud_http', $fallback . ': ' . $err );
		}
		return new WP_Error( 'shamgrco_cloud_http', $fallback . ' (HTTP ' . (int) $code . ').' );
	}

	/**
	 * Human-readable body for logs/UI. Never dump HTML/JS error pages.
	 *
	 * @param string $raw  Response body.
	 * @param int    $code HTTP status.
	 * @return string
	 */
	public static function summarize_http_body( $raw, $code = 0 ) {
		$raw  = (string) $raw;
		$trim = trim( $raw );
		if ( '' === $trim ) {
			return $code ? sprintf( 'HTTP %d (empty body).', (int) $code ) : 'Empty response.';
		}
		$j = json_decode( $trim, true );
		if ( is_array( $j ) ) {
			if ( ! empty( $j['message'] ) && is_string( $j['message'] ) ) {
				return self::clip_plain( $j['message'], 240 );
			}
			if ( ! empty( $j['error'] ) ) {
				if ( is_string( $j['error'] ) ) {
					return self::clip_plain( $j['error'], 240 );
				}
				if ( is_array( $j['error'] ) && ! empty( $j['error']['message'] ) ) {
					return self::clip_plain( (string) $j['error']['message'], 240 );
				}
			}
		}
		if ( preg_match( '/<\s*(!DOCTYPE|html|head|body|script|style)\b/i', $trim ) ) {
			if ( preg_match( '/\b(503\s+Service\s+Unavailable|502\s+Bad\s+Gateway|504\s+Gateway\s+Time-?out|500\s+Internal\s+Server\s+Error)\b/i', $trim, $m ) ) {
				return $m[1] . '. The host or a proxy returned an HTML error page (often temporary overload). Retry shortly.';
			}
			return sprintf( 'HTTP %d HTML error page from host/proxy (temporary). Retry shortly.', (int) $code ? (int) $code : 503 );
		}
		$plain = wp_strip_all_tags( $trim );
		$plain = preg_replace( '/\s+/u', ' ', $plain );
		return self::clip_plain( $plain, 200 );
	}

	/**
	 * @param string $s
	 * @param int    $max
	 * @return string
	 */
	private static function clip_plain( $s, $max = 200 ) {
		$s = trim( (string) $s );
		if ( strlen( $s ) <= $max ) {
			return $s;
		}
		return substr( $s, 0, max( 1, $max - 1 ) ) . '…';
	}

	/**
	 * Clear local attest and re-bind via Worker enroll (challenge + install).
	 * Restores the previous secret if enroll fails so we do not leave the site unbound.
	 *
	 * @return true|WP_Error
	 */
	public static function reenroll() {
		$prev = get_option( self::ATTEST_OPT, '' );
		self::clear_attest();
		$en = self::enroll();
		if ( is_wp_error( $en ) ) {
			if ( is_string( $prev ) && '' !== $prev ) {
				update_option( self::ATTEST_OPT, $prev, false );
			}
			return $en;
		}
		return true;
	}

	/**
	 * Ensure site attest is present and accepted by Cloud (/v1/me).
	 * Safe in short AJAX/job steps. Avoid calling from inside a long AI HTTP request:
	 * enroll needs the Worker to challenge this same PHP process, which deadlocks on many shared hosts.
	 *
	 * @return true|WP_Error
	 */
	public static function ensure_bound() {
		if ( self::skip_attest() ) {
			return true;
		}
		if ( ! self::enabled() ) {
			return new WP_Error( 'shamgrco_cloud_off', 'Add a Growth Cloud API key in Settings.' );
		}
		if ( ! self::attest_secret() ) {
			return self::enroll();
		}
		$url = self::api_url() . '/v1/me';
		$res = wp_remote_get( $url, array( 'timeout' => 30, 'headers' => self::bearer_headers() ) );
		if ( is_wp_error( $res ) ) {
			// Transient network blip: let the AI call try (it has its own retries).
			return true;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$body = json_decode( $raw, true );
		if ( 200 === $code && is_array( $body ) ) {
			return true;
		}
		if ( 401 === $code || 403 === $code ) {
			$err = self::http_error( $code, is_array( $body ) ? $body : $raw, 'Cloud rejected the API key' );
			if ( self::is_attest_error( $err ) ) {
				return self::reenroll();
			}
			return $err;
		}
		return true;
	}

	/** @param WP_Error|null $err */
	public static function is_attest_error( $err ) {
		if ( ! is_wp_error( $err ) ) {
			return false;
		}
		if ( 'shamgrco_cloud_attest' === $err->get_error_code() ) {
			return true;
		}
		$data = $err->get_error_data();
		if ( is_array( $data ) && ! empty( $data['retryable'] ) ) {
			return true;
		}
		if ( is_array( $data ) && ! empty( $data['attest_err'] ) ) {
			return true;
		}
		$msg = strtolower( $err->get_error_message() );
		return false !== strpos( $msg, 'attest' ) || false !== strpos( $msg, 'not bound' ) || false !== strpos( $msg, 'not enrolled' );
	}

	/** Whether a thrown/job message is a retryable attest failure. */
	public static function is_attest_message( $msg ) {
		$low = strtolower( (string) $msg );
		return false !== strpos( $low, 'attest' ) || false !== strpos( $low, 'not bound' ) || false !== strpos( $low, 'not enrolled' ) || false !== strpos( $low, 'site binding' );
	}

	/** Transport / gateway failures worth retrying with a longer timeout. */
	private static function is_transient_http_failure( $res, $code ) {
		if ( is_wp_error( $res ) ) {
			$c = $res->get_error_code();
			return in_array( $c, array( 'http_request_failed', 'http_failure', 'connect_error', 'request_timeout' ), true )
				|| false !== strpos( strtolower( $res->get_error_message() ), 'timed out' )
				|| false !== strpos( strtolower( $res->get_error_message() ), 'timeout' );
		}
		return in_array( (int) $code, array( 408, 429, 500, 502, 503, 504 ), true );
	}

	/**
	 * Customer-facing label for a Cloud usage_events.kind (+ optional purpose meta).
	 *
	 * @param string $kind
	 * @param string $purpose Optional meta.purpose (profile|analysis|ask).
	 * @return string
	 */
	public static function usage_kind_label( $kind, $purpose = '' ) {
		$kind = sanitize_key( (string) $kind );
		$purpose = strtolower( trim( (string) $purpose ) );
		$labels = array(
			'stripe_topup'         => __( 'Credit purchase', 'shambix-growth-console' ),
			'credit_transfer_in'   => __( 'Transfer in', 'shambix-growth-console' ),
			'credit_transfer_out'  => __( 'Transfer out', 'shambix-growth-console' ),
			'ai_profile'           => __( 'Profiling', 'shambix-growth-console' ),
			'ai_analysis'          => __( 'Analysis', 'shambix-growth-console' ),
			'ai_ask'               => __( 'Ask AI', 'shambix-growth-console' ),
			'ai_messages'          => __( 'AI usage', 'shambix-growth-console' ),
		);
		if ( 'ai_messages' === $kind && $purpose && isset( $labels[ 'ai_' . $purpose ] ) ) {
			return $labels[ 'ai_' . $purpose ];
		}
		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind;
	}

	/**
	 * Whether this usage kind adds credits (vs debit).
	 *
	 * @param string $kind
	 * @return bool
	 */
	public static function usage_kind_is_credit( $kind ) {
		return in_array( sanitize_key( (string) $kind ), array( 'stripe_topup', 'credit_transfer_in' ), true );
	}

	/**
	 * Normalize one Cloud usage event for the admin UI.
	 *
	 * @param array $ev Raw {kind,units,meta,created_at}.
	 * @return array{kind:string,units:int,credit:bool,label:string,when:string,line:string}
	 */
	public static function format_usage_event( $ev ) {
		if ( ! is_array( $ev ) ) {
			$ev = array();
		}
		$kind = isset( $ev['kind'] ) ? (string) $ev['kind'] : '';
		$units = isset( $ev['units'] ) ? (int) $ev['units'] : 0;
		$meta = isset( $ev['meta'] ) ? $ev['meta'] : null;
		if ( is_string( $meta ) ) {
			$decoded = json_decode( $meta, true );
			$meta = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}
		$purpose = isset( $meta['purpose'] ) ? (string) $meta['purpose'] : '';
		$label = self::usage_kind_label( $kind, $purpose );
		$credit = self::usage_kind_is_credit( $kind );
		$sign = $credit ? '+' : '-';
		$when = '';
		$raw_at = isset( $ev['created_at'] ) ? (string) $ev['created_at'] : '';
		if ( $raw_at ) {
			$ts = strtotime( $raw_at );
			if ( $ts ) {
				$when = function_exists( 'wp_date' ) ? wp_date( 'j M', $ts ) : gmdate( 'j M', $ts );
			}
		}
		$amt = $sign . ( class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::format_number( abs( $units ) ) : (string) abs( $units ) );
		$parts = array_filter( array( $when, $label, $amt ) );
		return array(
			'kind'  => sanitize_key( $kind ),
			'units' => $units,
			'credit' => $credit,
			'label' => $label,
			'when'  => $when,
			'line'  => implode( ' · ', $parts ),
		);
	}

	/**
	 * Cached GET /v1/usage for the account panel (last N ledger rows).
	 *
	 * @param int  $limit Max rows (1–20, default 5).
	 * @param bool $force Bypass transient.
	 * @return array{events:array}|WP_Error|null null when Cloud key not set
	 */
	public static function usage_recent( $limit = 5, $force = false ) {
		if ( ! self::enabled() ) {
			return null;
		}
		$limit = (int) $limit;
		if ( $limit < 1 ) {
			$limit = 5;
		}
		if ( $limit > 20 ) {
			$limit = 20;
		}
		if ( ! $force ) {
			$hit = get_transient( self::USAGE_TRANSIENT );
			if ( is_array( $hit ) && isset( $hit['events'] ) && (int) ( isset( $hit['limit'] ) ? $hit['limit'] : 0 ) === $limit ) {
				return $hit;
			}
		}
		$url = self::api_url() . '/v1/usage?limit=' . $limit;
		$t0  = microtime( true );
		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => self::bearer_headers(),
			)
		);
		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $res ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $res->get_error_code(), 'usage failed', null, $res->get_error_message(), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
			}
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$body = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$err = self::http_error( $code, is_array( $body ) ? $body : $raw, 'Cloud usage failed' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $code, 'usage HTTP ' . $code, null, is_array( $body ) ? $body : self::summarize_http_body( $raw, $code ), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
			}
			return $err;
		}
		$events = array();
		foreach ( isset( $body['events'] ) && is_array( $body['events'] ) ? $body['events'] : array() as $row ) {
			$events[] = self::format_usage_event( is_array( $row ) ? $row : array() );
		}
		$out = array(
			'limit'  => $limit,
			'events' => $events,
		);
		set_transient( self::USAGE_TRANSIENT, $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * GET /v1/me — balance + site label. Enrolls site attest when missing.
	 * @return array|WP_Error
	 */
	public static function account_me() {
		if ( ! self::enabled() ) {
			return new WP_Error( 'shamgrco_cloud_off', 'Add a Growth Cloud API key in Settings.' );
		}
		$need_enroll = ! self::attest_secret() && ! self::skip_attest();
		if ( $need_enroll ) {
			$en = self::enroll();
			if ( is_wp_error( $en ) ) {
				return $en;
			}
			if ( ! self::attest_secret() && ! self::skip_attest() ) {
				return new WP_Error( 'shamgrco_cloud_attest', 'Site binding ran but no attest secret was saved. Check that this site is publicly reachable and try Test Cloud again.' );
			}
		}
		$url     = self::api_url() . '/v1/me';
		$t0      = microtime( true );
		$did_re  = false;
		$max_try = 3;
		$res     = null;
		$code    = 0;
		$body    = null;
		for ( $attempt = 0; $attempt < $max_try; $attempt++ ) {
			$timeout = 20 + ( $attempt * 20 ); // 20 → 40 → 60s on shared-host slowness.
			$res     = wp_remote_get( $url, array( 'timeout' => $timeout, 'headers' => self::bearer_headers() ) );
			if ( is_wp_error( $res ) ) {
				if ( $attempt < $max_try - 1 && self::is_transient_http_failure( $res, 0 ) ) {
					usleep( (int) ( ( 1 + $attempt * 2 ) * 1000000 ) );
					continue;
				}
				break;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$raw  = (string) wp_remote_retrieve_body( $res );
			$body = json_decode( $raw, true );
			if ( ( 401 === $code || 403 === $code ) && ! $did_re && ! self::skip_attest() ) {
				$err = self::http_error( $code, is_array( $body ) ? $body : $raw, 'Cloud rejected the API key' );
				if ( self::is_attest_error( $err ) ) {
					$did_re = true;
					$en     = self::reenroll();
					if ( is_wp_error( $en ) ) {
						$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
						if ( class_exists( 'SHAMGRCO_Log' ) ) {
							SHAMGRCO_Log::add( 'cloud', false, $en->get_error_code(), 'me re-enroll failed', null, $en->get_error_message(), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
						}
						return $en;
					}
					usleep( 500000 );
					continue;
				}
			}
			if ( self::is_transient_http_failure( $res, $code ) && $attempt < $max_try - 1 ) {
				usleep( (int) ( ( 1 + $attempt * 2 ) * 1000000 ) );
				continue;
			}
			break;
		}
		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $res ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $res->get_error_code(), 'me failed', null, $res->get_error_message(), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
			}
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$body = json_decode( $raw, true );
		if ( 401 === $code || 403 === $code ) {
			$err = self::http_error( $code, is_array( $body ) ? $body : $raw, 'Cloud rejected the API key' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $code, $err->get_error_code() === 'shamgrco_cloud_home' ? 'me home mismatch' : 'me unauthorized', null, is_array( $body ) ? $body : self::summarize_http_body( $raw, $code ), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
			}
			return in_array( $err->get_error_code(), array( 'shamgrco_cloud_home', 'shamgrco_cloud_attest' ), true )
				? $err
				: new WP_Error( 'shamgrco_cloud_auth', $err->get_error_message() );
		}
		if ( 200 !== $code || ! is_array( $body ) ) {
			$err = self::http_error( $code, is_array( $body ) ? $body : $raw, 'Growth Cloud account failed' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'cloud', false, $code, 'me HTTP ' . $code, null, is_array( $body ) ? $body : self::summarize_http_body( $raw, $code ), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
			}
			return $err;
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'cloud', true, $code, 'me balance ' . ( isset( $body['balance'] ) ? $body['balance'] : '?' ), null, array( 'balance' => isset( $body['balance'] ) ? $body['balance'] : null, 'enrolled' => ! empty( $body['enrolled'] ) ), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
		}
		return $body;
	}

	/**
	 * POST /v1/ai/messages — Anthropic-compatible payload; Worker holds the key.
	 * Retries: re-enroll once on attest mismatch; backoff + longer timeouts on 5xx / timeouts.
	 *
	 * @param array  $payload Anthropic Messages body.
	 * @param int    $timeout Seconds (base; retries may increase).
	 * @param string $purpose Advisor mode: profile|report|ask (sent as X-SGC-Purpose for usage labels).
	 * @return array|WP_Error
	 */
	public static function ai_messages( $payload, $timeout = 300, $purpose = '' ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'shamgrco_cloud_off', 'Add a Growth Cloud API key in Settings.' );
		}
		if ( ! self::attest_secret() && ! self::skip_attest() ) {
			$en = self::enroll();
			if ( is_wp_error( $en ) ) {
				return $en;
			}
		}
		$timeout = max( 60, (int) $timeout );
		$url     = self::api_url() . '/v1/ai/messages';
		$t0      = microtime( true );
		$body_payload = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		$purpose      = self::normalize_purpose( $purpose );
		$meta         = array(
			'model'      => isset( $payload['model'] ) ? $payload['model'] : '',
			'max_tokens' => isset( $payload['max_tokens'] ) ? $payload['max_tokens'] : null,
			'tools'      => isset( $payload['tools'] ) && is_array( $payload['tools'] ) ? count( $payload['tools'] ) : 0,
			'messages'   => isset( $payload['messages'] ) && is_array( $payload['messages'] ) ? count( $payload['messages'] ) : 0,
			'via'        => 'growth_cloud',
		);

		$res        = null;
		$code       = 0;
		$raw        = '';
		$j          = null;
		$max_try    = 3;
		$attempt_to = $timeout;

		for ( $attempt = 0; $attempt < $max_try; $attempt++ ) {
			$attempt_to = $timeout + ( $attempt * 60 ); // e.g. 300 → 360 → 420 on slow shared hosts.
			if ( function_exists( 'set_time_limit' ) ) {
				// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running Growth Cloud AI call
				@set_time_limit( $attempt_to + 90 );
			}
			$headers = self::bearer_headers();
			if ( $purpose ) {
				$headers['X-SGC-Purpose'] = $purpose;
			}
			$res = wp_remote_post(
				$url,
				array(
					'timeout' => $attempt_to,
					'headers' => $headers,
					'body'    => $body_payload,
				)
			);
			if ( is_wp_error( $res ) ) {
				if ( $attempt < $max_try - 1 && self::is_transient_http_failure( $res, 0 ) ) {
					usleep( (int) ( ( 2 + $attempt * 3 ) * 1000000 ) ); // 2s → 5s → …
					continue;
				}
				break;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$raw  = (string) wp_remote_retrieve_body( $res );
			$j    = json_decode( $raw, true );

			// Attest mismatch: do NOT re-enroll here. Worker must HTTP-challenge this site while
			// this long AI request still holds PHP — that deadlocks on many shared hosts.
			// Jobs soft-retries: next AJAX step runs ensure_bound/reenroll, then AI again.
			if ( ( 401 === $code || 403 === $code ) && ! self::skip_attest() ) {
				$probe = self::http_error( $code, is_array( $j ) ? $j : $raw, 'Growth Cloud rejected the API key' );
				if ( self::is_attest_error( $probe ) ) {
					if ( class_exists( 'SHAMGRCO_Log' ) ) {
						SHAMGRCO_Log::add( 'claude', false, $code, 'cloud attest mismatch; defer re-bind to next job step', $meta, is_array( $j ) ? $j : self::summarize_http_body( $raw, $code ), array( 'ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ), 'method' => 'POST', 'url' => $url ) );
					}
					break;
				}
			}

			if ( self::is_transient_http_failure( $res, $code ) && $attempt < $max_try - 1 ) {
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add(
						'claude',
						false,
						$code ? $code : 'retry',
						'cloud messages transient failure; retrying',
						$meta,
						is_wp_error( $res ) ? $res->get_error_message() : self::summarize_http_body( $raw, $code ),
						array( 'ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ), 'method' => 'POST', 'url' => $url )
					);
				}
				usleep( (int) ( ( 2 + $attempt * 3 ) * 1000000 ) );
				continue;
			}
			break;
		}

		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $res ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, $res->get_error_code(), 'cloud messages failed', $meta, $res->get_error_message(), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_claude_http', 'Growth Cloud AI request failed: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$j    = json_decode( $raw, true );
		if ( 402 === $code ) {
			$msg = is_array( $j ) && ! empty( $j['message'] ) ? $j['message'] : 'Not enough Growth Cloud credits.';
			$portal = self::portal_credits_url();
			if ( $portal ) {
				$msg .= ' Buy credits: ' . $portal;
			}
			self::invalidate_account_cache();
			if ( is_array( $j ) ) {
				$bal = self::balance_from_payload( $j );
				if ( null !== $bal ) {
					self::seed_balance_cache( $bal );
				}
			}
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, 402, 'insufficient credits', $meta, $j ? $j : $msg, array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_credits', $msg );
		}
		if ( 401 === $code || 403 === $code ) {
			$err = self::http_error( $code, is_array( $j ) ? $j : $raw, 'Growth Cloud rejected the API key' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, $code, $err->get_error_code() === 'shamgrco_cloud_home' ? 'cloud home mismatch' : 'cloud auth failed', $meta, is_array( $j ) ? $j : self::summarize_http_body( $raw, $code ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			if ( 'shamgrco_cloud_home' === $err->get_error_code() ) {
				return $err;
			}
			if ( 'shamgrco_cloud_attest' === $err->get_error_code() || self::is_attest_error( $err ) ) {
				return new WP_Error(
					'shamgrco_cloud_attest',
					$err->get_error_message(),
					array(
						'retryable'  => true,
						'attest_err' => is_array( $err->get_error_data() ) && ! empty( $err->get_error_data()['attest_err'] )
							? $err->get_error_data()['attest_err']
							: 'attest_invalid',
					)
				);
			}
			return new WP_Error( 'shamgrco_cloud_auth', $err->get_error_message() );
		}
		if ( $code >= 400 ) {
			$msg = self::summarize_http_body( $raw, $code );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, $code, 'cloud messages HTTP ' . $code, $meta, is_array( $j ) ? $j : $msg, array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_claude_' . $code, 'Growth Cloud AI ' . $code . ': ' . $msg );
		}
		if ( ! is_array( $j ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, 'bad_body', 'cloud messages unreadable', $meta, self::summarize_http_body( $raw, $code ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_claude_body', 'Unreadable Growth Cloud AI response.' );
		}
		$bal     = self::balance_from_payload( $j );
		$charged = self::credits_charged_from_payload( $j );
		if ( null !== $bal ) {
			self::remember_balance( $bal );
		} else {
			self::invalidate_account_cache();
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'claude', true, $code, 'cloud messages ' . ( isset( $j['model'] ) ? $j['model'] : '' ), $meta, array( 'usage' => isset( $j['usage'] ) ? $j['usage'] : null, 'id' => isset( $j['id'] ) ? $j['id'] : '', 'shamgrco_credits_charged' => $charged, 'shamgrco_balance' => $bal ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
		}
		return $j;
	}

	/**
	 * @param array $j Worker JSON body.
	 * @return int|float|string|null
	 */
	private static function balance_from_payload( array $j ) {
		foreach ( array( 'sgc_balance', 'shamgrco_balance', 'balance' ) as $k ) {
			if ( array_key_exists( $k, $j ) ) {
				return $j[ $k ];
			}
		}
		return null;
	}

	/**
	 * @param array $j Worker JSON body.
	 * @return int|float|string|null
	 */
	private static function credits_charged_from_payload( array $j ) {
		foreach ( array( 'sgc_credits_charged', 'shamgrco_credits_charged', 'credits_charged' ) as $k ) {
			if ( array_key_exists( $k, $j ) ) {
				return $j[ $k ];
			}
		}
		return null;
	}
}
