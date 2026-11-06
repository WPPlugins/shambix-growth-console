<?php
/**
 * Google API client: OAuth refresh token (site-wide) or quiet SA hatch.
 * Search Console + GA4 Data API + Analytics Admin listing. Pure PHP wp_remote_* (no Composer).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Google {
	/** SA JWT / API call scopes (readonly). */
	const SCOPES = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

	/** User OAuth authorize scopes (includes openid email for Connected label). */
	const OAUTH_SCOPES = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly openid email';

	private $sa;
	private $oauth;
	private $site;
	private $prop;

	public function __construct( $sa = null, $site = null, $prop = null ) {
		$this->oauth = SHAMGRCO_Settings::google_oauth();
		$this->sa    = null !== $sa ? $sa : SHAMGRCO_Settings::google_sa();
		$this->site  = $site ? $site : SHAMGRCO_Settings::get( 'gsc_site' );
		$this->prop  = $prop ? $prop : SHAMGRCO_Settings::get( 'ga4_property' );
	}

	/** Display identity: OAuth email or SA client_email. */
	public function client_email() {
		if ( $this->oauth && ! empty( $this->oauth['email'] ) ) {
			return (string) $this->oauth['email'];
		}
		return $this->sa ? (string) $this->sa['client_email'] : '';
	}

	/**
	 * Normalises a PEM private key: literal "\n" -> newline, and repairs keys whose line breaks were
	 * turned into a plain "n". Returns the input unchanged if unsure.
	 */
	public static function repair_pem( $pk ) {
		$pk = (string) $pk;
		if ( false === strpos( $pk, "\n" ) && false !== strpos( $pk, '\\n' ) ) {
			return str_replace( '\\n', "\n", $pk );
		}
		if ( false !== strpos( $pk, "\n" ) || ! preg_match( '/^-----BEGIN ([A-Z ]*PRIVATE KEY)-----n(.+)n-----END \1-----n?$/s', trim( $pk ), $m ) ) {
			return $pk;
		}
		$lines = str_split( $m[2], 65 );
		$body  = '';
		foreach ( $lines as $i => $l ) {
			if ( $i < count( $lines ) - 1 ) {
				if ( 'n' !== substr( $l, 64 ) ) {
					return $pk;
				}
				$l = substr( $l, 0, 64 );
			}
			$body .= $l . "\n";
		}
		if ( false === base64_decode( str_replace( "\n", '', $body ), true ) ) {
			return $pk;
		}
		return '-----BEGIN ' . $m[1] . "-----\n" . $body . '-----END ' . $m[1] . "-----\n";
	}

	public static function normalize_host( $url_or_host ) {
		$s = trim( (string) $url_or_host );
		if ( '' === $s ) {
			return '';
		}
		if ( 0 === stripos( $s, 'sc-domain:' ) ) {
			$s = substr( $s, 10 );
		}
		if ( false !== strpos( $s, '://' ) ) {
			$host = (string) wp_parse_url( $s, PHP_URL_HOST );
		} else {
			$host = preg_replace( '~/.*$~', '', $s );
		}
		$host = strtolower( (string) $host );
		return preg_replace( '/^www\./', '', $host );
	}

	/** Expected site host for property matching (home_url SoT). */
	public static function expected_host() {
		return self::normalize_host( home_url() );
	}

	/** Whether a GSC property string matches the WP host. */
	public static function gsc_matches_host( $gsc_site, $host = null ) {
		$host = null !== $host ? self::normalize_host( $host ) : self::expected_host();
		$gsc  = trim( (string) $gsc_site );
		if ( '' === $host || '' === $gsc ) {
			return false;
		}
		return self::normalize_host( $gsc ) === $host;
	}

	/** Whether any web stream defaultUri host matches. */
	public static function ga4_streams_match_host( $stream_uris, $host = null ) {
		$host = null !== $host ? self::normalize_host( $host ) : self::expected_host();
		if ( '' === $host || ! is_array( $stream_uris ) ) {
			return false;
		}
		foreach ( $stream_uris as $u ) {
			if ( self::normalize_host( $u ) === $host ) {
				return true;
			}
		}
		return false;
	}

	public static function site_base_from_gsc( $gsc_site ) {
		$gsc = trim( (string) $gsc_site );
		if ( 0 === stripos( $gsc, 'sc-domain:' ) ) {
			return untrailingslashit( home_url() );
		}
		if ( preg_match( '~^https?://~i', $gsc ) ) {
			return untrailingslashit( $gsc );
		}
		return untrailingslashit( home_url() );
	}

	private static function b64url( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	private static function b64url_decode( $s ) {
		$s = strtr( (string) $s, '-_', '+/' );
		$pad = strlen( $s ) % 4;
		if ( $pad ) {
			$s .= str_repeat( '=', 4 - $pad );
		}
		return base64_decode( $s );
	}

	/** Transient key for access token cache. */
	private function token_cache_key() {
		$id = $this->client_email();
		if ( ! $id && $this->oauth ) {
			$id = 'oauth';
		}
		if ( ! $id && $this->sa ) {
			$id = $this->sa['client_email'];
		}
		return 'shamgrco_gtok_' . md5( (string) $id );
	}

	/** Clear cached access token(s). */
	public static function clear_token_cache( $email = '' ) {
		if ( $email ) {
			delete_transient( 'shamgrco_gtok_' . md5( $email ) );
		}
		delete_transient( 'shamgrco_gtok_' . md5( 'oauth' ) );
	}

	/** Flag Settings/Help that Google must be reconnected. */
	public static function mark_needs_reauth( $reason = '' ) {
		// Token rejected: cached property lists may no longer be accessible.
		delete_option( 'shamgrco_google_props' );
		update_option(
			'shamgrco_google_reauth',
			array(
				'time'   => time(),
				'reason' => (string) $reason,
			),
			false
		);
	}

	public static function clear_reauth_flag() {
		delete_option( 'shamgrco_google_reauth' );
	}

	public static function needs_reauth() {
		$o = get_option( 'shamgrco_google_reauth', null );
		return is_array( $o ) && ! empty( $o['time'] );
	}

	/** @return string|WP_Error */
	public function token() {
		if ( $this->oauth && ! empty( $this->oauth['refresh_token'] ) ) {
			return $this->token_oauth();
		}
		if ( $this->sa ) {
			return $this->token_sa_jwt();
		}
		return new WP_Error( 'shamgrco_no_google', 'Google is not connected (Growth Console → Settings → Connect with Google).' );
	}

	/** @return string|WP_Error */
	private function token_oauth() {
		$ck = $this->token_cache_key();
		$c  = get_transient( $ck );
		if ( $c ) {
			$t = SHAMGRCO_Crypto::decrypt( $c );
			if ( $t ) {
				return $t;
			}
		}
		$api = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::api_url() : '';
		if ( ! $api ) {
			return new WP_Error( 'shamgrco_no_cloud_url', 'Growth Cloud API URL is not available for Google token refresh.' );
		}
		$t0 = microtime( true );
		$r  = wp_remote_post(
			untrailingslashit( $api ) . '/v1/google/oauth/refresh',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'refresh_token' => $this->oauth['refresh_token'] ) ),
			)
		);
		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $r ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'google', false, $r->get_error_code(), 'oauth refresh failed', array(), $r->get_error_message(), array( 'ms' => $ms, 'method' => 'POST', 'url' => untrailingslashit( $api ) . '/v1/google/oauth/refresh' ) );
			}
			return $r;
		}
		$code = wp_remote_retrieve_response_code( $r );
		$j    = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['access_token'] ) ) {
			$msg = isset( $j['error_description'] ) ? $j['error_description'] : ( isset( $j['error'] ) ? $j['error'] : wp_remote_retrieve_body( $r ) );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'google', false, $code ? $code : 'shamgrco_token', 'oauth refresh error', array( 'err' => isset( $j['error'] ) ? $j['error'] : '' ), $msg, array( 'ms' => $ms, 'method' => 'POST', 'url' => untrailingslashit( $api ) . '/v1/google/oauth/refresh' ) );
			}
			if ( isset( $j['error'] ) && in_array( $j['error'], array( 'invalid_grant', 'unauthorized_client' ), true ) ) {
				SHAMGRCO_Settings::clear_google_oauth( false );
				self::mark_needs_reauth( (string) $j['error'] );
			}
			return new WP_Error( 'shamgrco_token', 'Google token error: ' . $msg );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'google', true, $code ? $code : 200, 'oauth token issued', array( 'email' => $this->client_email() ), array( 'expires_in' => isset( $j['expires_in'] ) ? $j['expires_in'] : null ), array( 'ms' => $ms, 'method' => 'POST', 'url' => untrailingslashit( $api ) . '/v1/google/oauth/refresh' ) );
		}
		$ttl = ! empty( $j['expires_in'] ) ? max( 60, (int) $j['expires_in'] - 60 ) : 3000;
		$enc = SHAMGRCO_Crypto::encrypt( $j['access_token'] );
		if ( '' === $enc ) {
			return new WP_Error( 'shamgrco_openssl', 'PHP OpenSSL is required to store Google access tokens securely.' );
		}
		set_transient( $ck, $enc, min( 3000, $ttl ) );
		return $j['access_token'];
	}

	/** @return string|WP_Error */
	private function token_sa_jwt() {
		$ck = $this->token_cache_key();
		$c  = get_transient( $ck );
		if ( $c ) {
			$t = SHAMGRCO_Crypto::decrypt( $c );
			if ( $t ) {
				return $t;
			}
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'shamgrco_openssl', 'PHP OpenSSL extension is required to sign Google tokens.' );
		}
		$aud  = ! empty( $this->sa['token_uri'] ) ? $this->sa['token_uri'] : 'https://oauth2.googleapis.com/token';
		$now  = time();
		$jwt  = self::b64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . self::b64url( wp_json_encode( array(
			'iss'   => $this->sa['client_email'],
			'scope' => self::SCOPES,
			'aud'   => $aud,
			'iat'   => $now - 30,
			'exp'   => $now + 3300,
		) ) );
		$sig = '';
		$pk  = self::repair_pem( $this->sa['private_key'] );
		if ( false === strpos( $pk, "\n" ) && false !== strpos( $pk, '\\n' ) ) {
			$pk = str_replace( '\\n', "\n", $pk );
		}
		while ( openssl_error_string() ) {
		}
		$key = openssl_pkey_get_private( $pk );
		if ( ! $key || ! openssl_sign( $jwt, $sig, $key, OPENSSL_ALGO_SHA256 ) ) {
			$reasons = array();
			while ( $e = openssl_error_string() ) {
				$reasons[] = $e;
			}
			$detail = $reasons ? ' (' . implode( '; ', $reasons ) . ')' : ' (no OpenSSL error detail available - check the PHP OpenSSL extension/config on this server)';
			$err    = new WP_Error( 'shamgrco_sign', 'Could not sign the Google token: the private_key in the service-account JSON looks invalid.' . $detail );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'google', false, 'shamgrco_sign', 'token sign failed', array( 'email' => $this->sa['client_email'] ), $err->get_error_message() );
			}
			return $err;
		}
		$t0 = microtime( true );
		$r  = wp_remote_post(
			$aud,
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt . '.' . self::b64url( $sig ),
				),
			)
		);
		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $r ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'google', false, $r->get_error_code(), 'token request failed', array( 'aud' => $aud ), $r->get_error_message(), array( 'ms' => $ms, 'method' => 'POST', 'url' => $aud ) );
			}
			return $r;
		}
		$code = wp_remote_retrieve_response_code( $r );
		$j    = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['access_token'] ) ) {
			$msg = isset( $j['error_description'] ) ? $j['error_description'] : wp_remote_retrieve_body( $r );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'google', false, $code ? $code : 'shamgrco_token', 'token error', array( 'aud' => $aud ), $j ? $j : $msg, array( 'ms' => $ms, 'method' => 'POST', 'url' => $aud ) );
			}
			return new WP_Error( 'shamgrco_token', 'Google token error: ' . $msg );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'google', true, $code ? $code : 200, 'token issued', array( 'aud' => $aud, 'email' => $this->sa['client_email'] ), array( 'expires_in' => isset( $j['expires_in'] ) ? $j['expires_in'] : null ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $aud ) );
		}
		$enc = SHAMGRCO_Crypto::encrypt( $j['access_token'] );
		if ( '' === $enc ) {
			return new WP_Error( 'shamgrco_openssl', 'PHP OpenSSL is required to store Google access tokens securely.' );
		}
		set_transient( $ck, $enc, 3000 );
		return $j['access_token'];
	}

	/** @return array|WP_Error decoded JSON */
	public function request( $method, $url, $body = null, $timeout = 45 ) {
		$tok = $this->token();
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$t0   = microtime( true );
		$code = 0;
		$r    = null;
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$r = wp_remote_request( $url, $args );
			if ( is_wp_error( $r ) ) {
				$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
				$ch = class_exists( 'SHAMGRCO_Log' ) ? SHAMGRCO_Log::channel_from_url( $url ) : 'google';
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add( $ch, false, $r->get_error_code(), $method . ' failed', array( 'body' => $body ), $r->get_error_message(), array( 'ms' => $ms, 'method' => $method, 'url' => $url ) );
				}
				return $r;
			}
			$code = wp_remote_retrieve_response_code( $r );
			if ( 401 === $code && 0 === $attempt && $this->oauth ) {
				delete_transient( $this->token_cache_key() );
				$tok = $this->token();
				if ( is_wp_error( $tok ) ) {
					return $tok;
				}
				$args['headers']['Authorization'] = 'Bearer ' . $tok;
				continue;
			}
			if ( 429 === $code || $code >= 500 ) {
				sleep( 2 + 3 * $attempt );
				continue;
			}
			break;
		}
		$ms  = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		$raw = wp_remote_retrieve_body( $r );
		$j   = json_decode( $raw, true );
		$ch  = class_exists( 'SHAMGRCO_Log' ) ? SHAMGRCO_Log::channel_from_url( $url ) : 'google';
		$sum = $method . ' ' . self::url_label( $url );
		if ( $code >= 400 ) {
			$msg = isset( $j['error']['message'] ) ? $j['error']['message'] : substr( $raw, 0, 300 );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( $ch, false, $code, $sum . ' HTTP ' . $code, array( 'body' => $body ), $j ? $j : $raw, array( 'ms' => $ms, 'method' => $method, 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_google_' . $code, 'Google API ' . $code . ': ' . $msg );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			$resp_meta         = is_array( $j ) ? self::response_summary( $j ) : array( 'raw' => substr( $raw, 0, 500 ) );
			$resp_meta['body'] = $j ? $j : $raw;
			SHAMGRCO_Log::add( $ch, true, $code, $sum, array( 'body' => $body ), $resp_meta, array( 'ms' => $ms, 'method' => $method, 'url' => $url ) );
		}
		return is_array( $j ) ? $j : array();
	}

	private static function url_label( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( $path ) {
			$parts = array_values( array_filter( explode( '/', $path ) ) );
			return implode( '/', array_slice( $parts, -3 ) );
		}
		return substr( (string) $url, 0, 80 );
	}

	private static function response_summary( $j ) {
		$s = array();
		if ( isset( $j['rows'] ) && is_array( $j['rows'] ) ) {
			$s['rows'] = count( $j['rows'] );
		}
		if ( isset( $j['rowCount'] ) ) {
			$s['rowCount'] = $j['rowCount'];
		}
		if ( isset( $j['sitemap'] ) && is_array( $j['sitemap'] ) ) {
			$s['sitemaps'] = count( $j['sitemap'] );
		}
		if ( isset( $j['siteEntry'] ) && is_array( $j['siteEntry'] ) ) {
			$s['sites'] = count( $j['siteEntry'] );
		}
		if ( isset( $j['accountSummaries'] ) && is_array( $j['accountSummaries'] ) ) {
			$s['accounts'] = count( $j['accountSummaries'] );
		}
		if ( isset( $j['inspectionResult'] ) ) {
			$s['inspection'] = true;
		}
		return $s;
	}

	private function site_enc() {
		return rawurlencode( $this->site );
	}

	/**
	 * Search Analytics query, paginated.
	 * Uses dataState=final so incomplete/fresh GSC days (the ones Google still marks as incomplete) are omitted.
	 *
	 * @param array       $range       [ startDate, endDate ] Y-m-d.
	 * @param array       $dims        Dimension names.
	 * @param int         $row_limit   Page size (max 25000).
	 * @param array|null  $filters     Optional dimensionFilterGroups.
	 * @param int         $max_rows    Cap on total rows.
	 * @param string      $search_type web|image|video|news|discover|googleNews.
	 * @return array|WP_Error
	 */
	public function gsc_query( $range, $dims, $row_limit = 25000, $filters = null, $max_rows = 100000, $search_type = 'web' ) {
		$rows  = array();
		$start = 0;
		$rl    = min( 25000, max( 1, (int) $row_limit ) );
		while ( true ) {
			// final = finalized rows only (omit dataState=all incomplete recent days that dip charts).
			$b = array(
				'startDate'  => $range[0],
				'endDate'    => $range[1],
				'dimensions' => array_values( $dims ),
				'rowLimit'   => $rl,
				'startRow'   => $start,
				'dataState'  => 'final',
				'type'       => $search_type,
			);
			if ( $filters ) {
				$b['dimensionFilterGroups'] = $filters;
			}
			$r = $this->request( 'POST', 'https://www.googleapis.com/webmasters/v3/sites/' . $this->site_enc() . '/searchAnalytics/query', $b );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$got  = isset( $r['rows'] ) ? $r['rows'] : array();
			$rows = array_merge( $rows, $got );
			if ( count( $got ) < $rl || count( $rows ) >= $max_rows ) {
				break;
			}
			$start += $rl;
		}
		return $rows;
	}

	public function gsc_inspect( $url ) {
		$r = $this->request( 'POST', 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', array( 'inspectionUrl' => $url, 'siteUrl' => $this->site ), 30 );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return isset( $r['inspectionResult'] ) ? $r['inspectionResult'] : array();
	}

	public function gsc_sitemaps() {
		$r = $this->request( 'GET', 'https://www.googleapis.com/webmasters/v3/sites/' . $this->site_enc() . '/sitemaps' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return isset( $r['sitemap'] ) ? $r['sitemap'] : array();
	}

	/** @return array|WP_Error list of siteUrl strings */
	public function gsc_sites_list() {
		$r = $this->request( 'GET', 'https://www.googleapis.com/webmasters/v3/sites' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array();
		foreach ( isset( $r['siteEntry'] ) ? $r['siteEntry'] : array() as $e ) {
			if ( ! empty( $e['siteUrl'] ) ) {
				$out[] = (string) $e['siteUrl'];
			}
		}
		return $out;
	}

	/**
	 * GA4 properties with optional web stream URIs for host matching.
	 * @return array|WP_Error [ [ 'id' => '123', 'name' => '…', 'uris' => […], 'match' => bool ], … ]
	 */
	public function ga4_list_properties() {
		$r = $this->request( 'GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$host  = self::expected_host();
		$props = array();
		foreach ( isset( $r['accountSummaries'] ) ? $r['accountSummaries'] : array() as $acct ) {
			foreach ( isset( $acct['propertySummaries'] ) ? $acct['propertySummaries'] : array() as $ps ) {
				$res = isset( $ps['property'] ) ? (string) $ps['property'] : '';
				$id  = preg_replace( '/\D/', '', $res );
				if ( ! $id ) {
					continue;
				}
				$props[ $id ] = isset( $ps['displayName'] ) ? (string) $ps['displayName'] : $id;
			}
		}
		// Web stream URIs decide the host match: fetch them in parallel (was one sequential call per property).
		$streams = $this->ga4_stream_uris_many( array_keys( $props ) );
		$out     = array();
		foreach ( $props as $id => $name ) {
			$id    = (string) $id;
			$uris  = isset( $streams[ $id ] ) ? $streams[ $id ] : array();
			$out[] = array(
				'id'    => $id,
				'name'  => $name,
				'uris'  => $uris,
				'match' => self::ga4_streams_match_host( $uris, $host ),
			);
		}
		return $out;
	}

	/**
	 * Web stream defaultUri lists for many GA4 properties, fetched in parallel batches.
	 * Any request that fails in the batch is retried through request() (token refresh, 429/5xx backoff).
	 *
	 * @param array $ids numeric property IDs
	 * @return array property id (string) => defaultUri strings; ids that still fail are omitted
	 */
	public function ga4_stream_uris_many( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( function ( $i ) {
			return preg_replace( '/\D/', '', (string) $i );
		}, $ids ) ) ) );
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		$tok = $this->token();
		if ( is_wp_error( $tok ) ) {
			return $out;
		}
		$parse = function ( $body ) {
			$j    = json_decode( (string) $body, true );
			$uris = array();
			foreach ( ( is_array( $j ) && isset( $j['dataStreams'] ) ) ? $j['dataStreams'] : array() as $ds ) {
				if ( ! empty( $ds['webStreamData']['defaultUri'] ) ) {
					$uris[] = (string) $ds['webStreamData']['defaultUri'];
				}
			}
			return $uris;
		};
		$retry = array();
		if ( count( $ids ) > 1 && class_exists( '\WpOrg\Requests\Requests' ) ) {
			$t0      = microtime( true );
			$options = array(
				'timeout'         => 20,
				'connect_timeout' => 10,
				'useragent'       => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
			);
			$ca = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
			if ( is_readable( $ca ) ) {
				$options['verify'] = $ca;
			}
			foreach ( array_chunk( $ids, 10 ) as $chunk ) {
				$reqs = array();
				foreach ( $chunk as $id ) {
					$reqs[ 'p' . $id ] = array(
						'url'     => 'https://analyticsadmin.googleapis.com/v1beta/properties/' . rawurlencode( $id ) . '/dataStreams',
						'headers' => array( 'Authorization' => 'Bearer ' . $tok ),
						'type'    => 'GET',
					);
				}
				try {
					$resps = \WpOrg\Requests\Requests::request_multiple( $reqs, $options );
				} catch ( \Exception $e ) {
					$resps = array();
				}
				foreach ( $chunk as $id ) {
					$resp = isset( $resps[ 'p' . $id ] ) ? $resps[ 'p' . $id ] : null;
					if ( $resp instanceof \WpOrg\Requests\Response && 200 === (int) $resp->status_code ) {
						$out[ $id ] = $parse( $resp->body );
					} else {
						$retry[] = $id;
					}
				}
			}
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'ga4', true, 'streams_batch', 'GA4 web streams (parallel)', null, null, array(
					'ms'      => (int) round( ( microtime( true ) - $t0 ) * 1000 ),
					'method'  => 'GET',
					'url'     => 'https://analyticsadmin.googleapis.com/v1beta/properties/*/dataStreams',
					'count'   => count( $ids ),
					'retried' => count( $retry ),
				) );
			}
		} else {
			$retry = $ids;
		}
		foreach ( $retry as $id ) {
			$uris = $this->ga4_stream_uris( $id );
			if ( ! is_wp_error( $uris ) ) {
				$out[ $id ] = $uris;
			}
		}
		return $out;
	}

	/** @return array|WP_Error defaultUri strings for a GA4 property */
	public function ga4_stream_uris( $property_id ) {
		$r = $this->request( 'GET', 'https://analyticsadmin.googleapis.com/v1beta/properties/' . rawurlencode( $property_id ) . '/dataStreams' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$uris = array();
		foreach ( isset( $r['dataStreams'] ) ? $r['dataStreams'] : array() as $ds ) {
			if ( ! empty( $ds['webStreamData']['defaultUri'] ) ) {
				$uris[] = (string) $ds['webStreamData']['defaultUri'];
			}
		}
		return $uris;
	}

	/**
	 * GA4 runReport -> rows as flat string arrays.
	 * @return array|WP_Error
	 */
	public function ga4_report( $dims, $mets, $range, $limit = 250, $order_metric = null, $dim_filter = null ) {
		if ( ! $this->prop ) {
			return new WP_Error( 'shamgrco_no_ga4', 'No GA4 property ID configured.' );
		}
		$b = array(
			'dimensions' => array_map( function ( $d ) { return array( 'name' => $d ); }, array_values( $dims ) ),
			'metrics'    => array_map( function ( $m ) { return array( 'name' => $m ); }, array_values( $mets ) ),
			'dateRanges' => array( array( 'startDate' => $range[0], 'endDate' => $range[1] ) ),
			'limit'      => (int) $limit,
		);
		if ( $order_metric ) {
			$b['orderBys'] = array( array( 'metric' => array( 'metricName' => $order_metric ), 'desc' => true ) );
		}
		if ( $dim_filter ) {
			$b['dimensionFilter'] = $dim_filter;
		}
		$r = $this->request( 'POST', 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( $this->prop ) . ':runReport', $b );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array();
		foreach ( isset( $r['rows'] ) ? $r['rows'] : array() as $row ) {
			$line = array();
			foreach ( isset( $row['dimensionValues'] ) ? $row['dimensionValues'] : array() as $v ) {
				$line[] = isset( $v['value'] ) ? $v['value'] : '';
			}
			foreach ( isset( $row['metricValues'] ) ? $row['metricValues'] : array() as $v ) {
				$line[] = isset( $v['value'] ) ? $v['value'] : '0';
			}
			$out[] = $line;
		}
		return $out;
	}

	/* ---------- OAuth seal helpers (WP side) ---------- */

	public static function oauth_client_id() {
		return defined( 'SHAMGRCO_GOOGLE_CLIENT_ID' ) ? (string) SHAMGRCO_GOOGLE_CLIENT_ID : '';
	}

	public static function oauth_redirect_uri() {
		$base = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::api_url() : '';
		return $base ? untrailingslashit( $base ) . '/v1/google/oauth/callback' : '';
	}

	/** Decrypt Worker sealed blob with seal hex (AES-256-GCM, iv|ciphertext+tag). */
	public static function oauth_unseal( $seal_hex, $blob_b64url ) {
		$raw = self::b64url_decode( $blob_b64url );
		if ( strlen( $raw ) < 29 ) {
			return null;
		}
		$key = @hex2bin( $seal_hex );
		if ( ! $key || 32 !== strlen( $key ) ) {
			return null;
		}
		$iv  = substr( $raw, 0, 12 );
		$ct  = substr( $raw, 12 );
		$tag = substr( $ct, -16 );
		$ct  = substr( $ct, 0, -16 );
		$out = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $out ) {
			return null;
		}
		$j = json_decode( $out, true );
		return is_array( $j ) ? $j : null;
	}

	public static function revoke_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return;
		}
		wp_remote_post(
			'https://oauth2.googleapis.com/revoke',
			array(
				'timeout' => 15,
				'body'    => array( 'token' => $token ),
			)
		);
	}
}
