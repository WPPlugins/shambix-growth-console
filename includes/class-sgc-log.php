<?php
/**
 * Ops log (Claude / GSC / GA4 / Cloud / Google auth / HTTP / Jobs).
 * Stored as JSONL under the private uploads store — not per-profile (site-wide ops log).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Log {
	const RETENTION_DAYS = 30;
	const MAX_ENTRIES    = 5000;
	const MAX_FIELD_BYTES = 49152; // ~48KB per request/response field

	/** @var string|null|false false = unset; null/'' = blank override; string = forced activity */
	private static $activity_override = false;

	/**
	 * Request-scoped activity override for Log::add.
	 * Pass null or '' to force blank (no activity). Call clear_activity_override() after.
	 *
	 * @param string|null $activity
	 */
	public static function set_activity_override( $activity ) {
		self::$activity_override = null === $activity ? '' : (string) $activity;
	}

	public static function clear_activity_override() {
		self::$activity_override = false;
	}

	/**
	 * Map job type (+ optional step) to a stable activity key for Logs.
	 *
	 * @param string $type job type
	 * @param string $step current pipeline step (optional)
	 * @return string
	 */
	public static function activity_for_job( $type, $step = '' ) {
		$type = sanitize_key( (string) $type );
		$step = sanitize_key( (string) $step );
		if ( in_array( $step, array( 'ai_start', 'ai_turn' ), true ) ) {
			return 'analyzing';
		}
		$map = array(
			'profile' => 'profiling',
			'ai'      => 'analyzing',
			'ask'     => 'asking',
			'refresh' => 'refresh',
			'rebuild' => 'rebuild',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : $type;
	}

	/** Resolve activity label for this write (override → extra → busy job → omit). */
	private static function resolve_activity( $extra = array() ) {
		if ( false !== self::$activity_override ) {
			return sanitize_key( (string) self::$activity_override );
		}
		if ( isset( $extra['activity'] ) ) {
			return sanitize_key( (string) $extra['activity'] );
		}
		if ( ! class_exists( 'SHAMGRCO_Jobs' ) ) {
			return '';
		}
		$job = SHAMGRCO_Jobs::current();
		if ( ! is_array( $job ) || empty( $job['status'] ) ) {
			return '';
		}
		// Attribute while the job is actively working or paused on ask_user.
		if ( ! in_array( $job['status'], array( 'running', 'waiting_user' ), true ) ) {
			return '';
		}
		$type = isset( $job['type'] ) ? (string) $job['type'] : '';
		$step = '';
		if ( ! empty( $job['steps'] ) && isset( $job['i'] ) && isset( $job['steps'][ (int) $job['i'] ] ) ) {
			$step = (string) $job['steps'][ (int) $job['i'] ];
		}
		return self::activity_for_job( $type, $step );
	}

	/** @return string absolute path to logs dir */
	public static function dir() {
		$d = SHAMGRCO_Store::ensure_dir() . '/logs';
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
		}
		return $d;
	}

	private static function file() {
		return self::dir() . '/api.jsonl';
	}

	/**
	 * Record a dashboard job outcome (Refresh, AI, Ask, profile Build/Recheck, rebuild).
	 *
	 * @param array        $job     Job array.
	 * @param bool         $ok
	 * @param string       $summary Short table label.
	 * @param string|int   $code    Stable code (e.g. error, cancelled, start_refused).
	 * @param array        $extra   Optional exception message under key exception.
	 * @return string|false log id
	 */
	public static function job_event( $job, $ok, $summary, $code = 'error', $extra = array() ) {
		$job  = is_array( $job ) ? $job : array();
		$type = isset( $job['type'] ) ? sanitize_key( (string) $job['type'] ) : '';
		$step = '';
		if ( ! empty( $job['steps'] ) && is_array( $job['steps'] ) && isset( $job['i'] ) ) {
			$i = (int) $job['i'];
			if ( isset( $job['steps'][ $i ] ) ) {
				$step = (string) $job['steps'][ $i ];
			}
		}
		$activity = self::activity_for_job( $type, $step );
		self::set_activity_override( $activity ? $activity : 'refresh' );
		$req = array(
			'type'       => $type,
			'step'       => $step,
			'mode'       => isset( $job['mode'] ) ? (string) $job['mode'] : '',
			'with_ai'    => ! empty( $job['steps'] ) && in_array( 'ai_turn', (array) $job['steps'], true ),
			'force_kw'   => ! empty( $job['force_kw'] ) || ! empty( $job['kw_full'] ),
			'profile_id' => isset( $job['profile_id'] ) ? (string) $job['profile_id'] : '',
		);
		$res = array(
			'error'    => isset( $job['error'] ) ? (string) $job['error'] : '',
			'log'      => isset( $job['log'] ) && is_array( $job['log'] ) ? array_slice( array_map( 'strval', $job['log'] ), -15 ) : array(),
			'warnings' => isset( $job['warnings'] ) && is_array( $job['warnings'] ) ? array_slice( array_map( 'strval', $job['warnings'] ), -15 ) : array(),
		);
		if ( ! empty( $extra['exception'] ) ) {
			$res['exception'] = (string) $extra['exception'];
		}
		$id = self::add(
			'job',
			(bool) $ok,
			$code,
			$summary,
			$req,
			$res,
			array(
				'method'   => 'JOB',
				'url'      => 'job/' . ( $type ? $type : 'unknown' ),
				'activity' => $activity,
			)
		);
		self::clear_activity_override();
		return $id;
	}

	/**
	 * Record one outbound API call or plugin job event.
	 *
	 * @param string       $channel claude|gsc|ga4|google|cloud|http|job|trends
	 * @param bool         $ok
	 * @param string|int   $code    HTTP status or error code
	 * @param string       $summary short label for the table
	 * @param mixed        $request payload / URL meta (redacted + truncated)
	 * @param mixed        $response body or error (truncated)
	 * @param array        $extra   optional ms, method, url, profile, activity
	 * @return string|false log id
	 */
	public static function add( $channel, $ok, $code, $summary, $request = null, $response = null, $extra = array() ) {
		$id = 'lg_' . substr( bin2hex( function_exists( 'random_bytes' ) ? random_bytes( 6 ) : md5( uniqid( '', true ), true ) ), 0, 12 );
		$profile = '';
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$profile = (string) SHAMGRCO_Profiles::current();
		}
		$entry = array(
			'id'       => $id,
			'ts'       => gmdate( 'c' ),
			'channel'  => sanitize_key( (string) $channel ),
			'ok'       => (bool) $ok,
			'code'     => is_scalar( $code ) ? (string) $code : '',
			'summary'  => self::clip( (string) $summary, 240 ),
			'profile'  => $profile,
			'ms'       => isset( $extra['ms'] ) ? (int) $extra['ms'] : 0,
			'method'   => isset( $extra['method'] ) ? strtoupper( (string) $extra['method'] ) : '',
			'url'      => isset( $extra['url'] ) ? self::clip( (string) $extra['url'], 500 ) : '',
			'request'  => self::pack_field( $request ),
			'response' => self::pack_field( $response ),
		);
		$activity = self::resolve_activity( $extra );
		if ( '' !== $activity ) {
			$entry['activity'] = $activity;
		}
		$line = wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR );
		if ( ! $line ) {
			return false;
		}
		$path = self::file();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- append-only private log under uploads with flock
		$fp = @fopen( $path, 'ab' );
		if ( ! $fp ) {
			return false;
		}
		flock( $fp, LOCK_EX );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( $fp, $line . "\n" );
		flock( $fp, LOCK_UN );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fp );

		// Opportunistic prune (every ~20 writes via file size heuristic is overkill — prune when file grows).
		static $n = 0;
		if ( 0 === ( ++$n % 25 ) ) {
			self::prune();
		}
		return $id;
	}

	/** Classify Google API URL into gsc|ga4|google. */
	public static function channel_from_url( $url ) {
		$u = (string) $url;
		if ( false !== strpos( $u, 'analyticsdata.googleapis.com' )
			|| false !== strpos( $u, 'analyticsadmin.googleapis.com' ) ) {
			return 'ga4';
		}
		if ( false !== strpos( $u, 'webmasters.googleapis.com' )
			|| false !== strpos( $u, 'searchconsole.googleapis.com' )
			|| false !== strpos( $u, '/webmasters/' ) ) {
			return 'gsc';
		}
		if ( false !== strpos( $u, 'oauth2.googleapis.com' ) || false !== strpos( $u, 'accounts.google.com' ) ) {
			return 'google';
		}
		return 'google';
	}

	/** Redact secrets from arrays/strings before storage. */
	public static function redact( $data ) {
		if ( is_string( $data ) ) {
			$data = preg_replace( '/(Bearer\\s+)[A-Za-z0-9._\\-]+/i', '$1[redacted]', $data );
			$data = preg_replace( '/(x-api-key["\'\\s:=]+)[A-Za-z0-9_\\-]+/i', '$1[redacted]', $data );
			$data = preg_replace( '/("private_key"\\s*:\\s*")[^"]+"/i', '$1[redacted]"', $data );
			$data = preg_replace( '/("assertion"\\s*:\\s*")[^"]+"/i', '$1[redacted]"', $data );
			$data = preg_replace( '/("refresh_token"\\s*:\\s*")[^"]+"/i', '$1[redacted]"', $data );
			$data = preg_replace( '/("access_token"\\s*:\\s*")[^"]+"/i', '$1[redacted]"', $data );
			$data = preg_replace( '/([?&]authorization_code=)[^&\\s]+/i', '$1[redacted]', $data );
			$data = preg_replace( '/("authorization_code"\\s*:\\s*")[^"]+"/i', '$1[redacted]"', $data );
			// OAuth authorize/callback query `code=` (not HTTP status field named code).
			$data = preg_replace( '/([?&]code=)[A-Za-z0-9._\\-\\/%]+/i', '$1[redacted]', $data );
			return $data;
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( $data as $k => $v ) {
			$lk = strtolower( (string) $k );
			if ( in_array( $lk, array( 'authorization', 'x-api-key', 'private_key', 'api_key', 'claude_key', 'assertion', 'access_token', 'refresh_token', 'authorization_code', 'password', 'blob', 'seal' ), true ) ) {
				$out[ $k ] = '[redacted]';
			} elseif ( is_array( $v ) ) {
				$out[ $k ] = self::redact( $v );
			} elseif ( is_string( $v ) && ( false !== stripos( $lk, 'key' ) || false !== stripos( $lk, 'token' ) || false !== stripos( $lk, 'secret' ) ) ) {
				$out[ $k ] = '[redacted]';
			} else {
				// Do not redact HTTP status field named `code`.
				$out[ $k ] = is_string( $v ) ? self::redact( $v ) : $v;
			}
		}
		return $out;
	}

	private static function pack_field( $data ) {
		if ( null === $data ) {
			return array( 'truncated' => false, 'body' => null );
		}
		$clean = self::redact( $data );
		if ( is_string( $clean ) && ( preg_match( '/<\s*(!DOCTYPE|html|head|body|script|style)\b/i', $clean ) || false !== stripos( $clean, '<!DOCTYPE' ) ) ) {
			$clean = class_exists( 'SHAMGRCO_Cloud' )
				? SHAMGRCO_Cloud::summarize_http_body( $clean, 503 )
				: wp_strip_all_tags( $clean );
		}
		if ( is_array( $clean ) || is_object( $clean ) ) {
			$json = wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRETTY_PRINT );
		} else {
			$json = (string) $clean;
		}
		$trunc = false;
		if ( strlen( $json ) > self::MAX_FIELD_BYTES ) {
			$json  = substr( $json, 0, self::MAX_FIELD_BYTES ) . "\n… [truncated]";
			$trunc = true;
		}
		return array( 'truncated' => $trunc, 'body' => $json );
	}

	private static function clip( $s, $n ) {
		$s = (string) $s;
		return strlen( $s ) > $n ? substr( $s, 0, $n - 1 ) . '…' : $s;
	}

	/** @return array[] newest first */
	public static function list_entries( $limit = 200, $channel = '', $ok_only = null, $activity = '' ) {
		self::prune();
		$path = self::file();
		if ( ! file_exists( $path ) ) {
			return array();
		}
		$lines = @file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( ! is_array( $lines ) ) {
			return array();
		}
		$activity = sanitize_key( (string) $activity );
		$out      = array();
		for ( $i = count( $lines ) - 1; $i >= 0; $i-- ) {
			$e = json_decode( $lines[ $i ], true );
			if ( ! is_array( $e ) || empty( $e['id'] ) ) {
				continue;
			}
			if ( $channel && ( ! isset( $e['channel'] ) || $e['channel'] !== $channel ) ) {
				continue;
			}
			if ( null !== $ok_only && (bool) $e['ok'] !== (bool) $ok_only ) {
				continue;
			}
			if ( $activity && ( ! isset( $e['activity'] ) || $e['activity'] !== $activity ) ) {
				continue;
			}
			// List view: drop heavy bodies (modal loads full via get).
			$out[] = array(
				'id'       => $e['id'],
				'ts'       => isset( $e['ts'] ) ? $e['ts'] : '',
				'channel'  => isset( $e['channel'] ) ? $e['channel'] : '',
				'activity' => isset( $e['activity'] ) ? $e['activity'] : '',
				'ok'       => ! empty( $e['ok'] ),
				'code'     => isset( $e['code'] ) ? $e['code'] : '',
				'summary'  => isset( $e['summary'] ) ? $e['summary'] : '',
				'profile'  => isset( $e['profile'] ) ? $e['profile'] : '',
				'ms'       => isset( $e['ms'] ) ? (int) $e['ms'] : 0,
				'method'   => isset( $e['method'] ) ? $e['method'] : '',
				'url'      => isset( $e['url'] ) ? $e['url'] : '',
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** @return array|null full entry */
	public static function get( $id ) {
		$id   = preg_replace( '/[^a-z0-9_]/', '', (string) $id );
		$path = self::file();
		if ( ! $id || ! file_exists( $path ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming read of private NDJSON log
		$fp = @fopen( $path, 'rb' );
		if ( ! $fp ) {
			return null;
		}
		$found = null;
		while ( ( $line = fgets( $fp ) ) !== false ) {
			$e = json_decode( $line, true );
			if ( is_array( $e ) && isset( $e['id'] ) && $e['id'] === $id ) {
				$found = $e;
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fp );
		return $found;
	}

	public static function delete_all() {
		$path = self::file();
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		return true;
	}

	/** Drop entries older than RETENTION_DAYS; cap MAX_ENTRIES. */
	public static function prune() {
		$path = self::file();
		if ( ! file_exists( $path ) ) {
			return 0;
		}
		$cutoff = time() - self::RETENTION_DAYS * DAY_IN_SECONDS;
		$lines  = @file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( ! is_array( $lines ) || ! $lines ) {
			return 0;
		}
		$keep = array();
		foreach ( $lines as $line ) {
			$e = json_decode( $line, true );
			if ( ! is_array( $e ) || empty( $e['ts'] ) ) {
				continue;
			}
			$t = strtotime( $e['ts'] );
			if ( false === $t || $t < $cutoff ) {
				continue;
			}
			$keep[] = $line;
		}
		if ( count( $keep ) > self::MAX_ENTRIES ) {
			$keep = array_slice( $keep, -self::MAX_ENTRIES );
		}
		$removed = count( $lines ) - count( $keep );
		if ( $removed <= 0 && count( $keep ) === count( $lines ) ) {
			return 0;
		}
		$tmp = $path . '.tmp';
		@file_put_contents( $tmp, $keep ? implode( "\n", $keep ) . "\n" : '', LOCK_EX );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace of private log under uploads
		@rename( $tmp, $path );
		return $removed;
	}

	/**
	 * Flatten a stored request/response pack (or raw value) to a single CSV string.
	 * Arrays/objects become JSON so fputcsv never sees nested arrays.
	 *
	 * @param mixed $field
	 * @return string
	 */
	public static function field_to_csv_string( $field ) {
		if ( is_array( $field ) && array_key_exists( 'body', $field ) ) {
			$field = $field['body'];
		}
		if ( null === $field ) {
			return '';
		}
		if ( is_bool( $field ) ) {
			return $field ? '1' : '0';
		}
		if ( is_array( $field ) || is_object( $field ) ) {
			$json = wp_json_encode( $field, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR );
			return is_string( $json ) ? $json : '';
		}
		return (string) $field;
	}

	/**
	 * Excel-friendly CSV cell (matches dashboard toCSV): quote when needed, double internal quotes.
	 * Works for both `,` and `;` delimiters.
	 *
	 * @param mixed  $value
	 * @param string $delim
	 * @return string
	 */
	public static function csv_cell( $value, $delim = ',' ) {
		$s = self::field_to_csv_string( $value );
		$delim = ( ';' === $delim ) ? ';' : ',';
		if ( false !== strpbrk( $s, $delim . "\"\n\r" ) ) {
			return '"' . str_replace( '"', '""', $s ) . '"';
		}
		return $s;
	}

	/** Stream CSV of recent entries (list shape + request/response bodies). */
	public static function export_csv() {
		self::prune();
		$path  = self::file();
		$lines = file_exists( $path ) ? @file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array();
		$delim = ',';
		if ( class_exists( 'SHAMGRCO_Settings' ) ) {
			$prefs = SHAMGRCO_Settings::prefs();
			if ( ! empty( $prefs['csv_delim'] ) && in_array( $prefs['csv_delim'], array( ',', ';' ), true ) ) {
				$delim = $prefs['csv_delim'];
			}
		}
		$headers = array( 'id', 'ts', 'channel', 'activity', 'ok', 'code', 'summary', 'profile', 'ms', 'method', 'url', 'request', 'response' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="shamgrco-logs-' . gmdate( 'Ymd-His' ) . '.csv"' );
		// BOM so Excel picks UTF-8 + respects delimiter.
		echo "\xEF\xBB\xBF";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download (cells escaped via csv_cell)
		echo implode( $delim, array_map( function ( $h ) use ( $delim ) {
			return self::csv_cell( $h, $delim );
		}, $headers ) ) . "\r\n";
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$e = json_decode( $line, true );
				if ( ! is_array( $e ) ) {
					continue;
				}
				$row = array(
					isset( $e['id'] ) ? $e['id'] : '',
					isset( $e['ts'] ) ? $e['ts'] : '',
					isset( $e['channel'] ) ? $e['channel'] : '',
					isset( $e['activity'] ) ? $e['activity'] : '',
					! empty( $e['ok'] ) ? '1' : '0',
					isset( $e['code'] ) ? $e['code'] : '',
					isset( $e['summary'] ) ? $e['summary'] : '',
					isset( $e['profile'] ) ? $e['profile'] : '',
					isset( $e['ms'] ) ? $e['ms'] : '',
					isset( $e['method'] ) ? $e['method'] : '',
					isset( $e['url'] ) ? $e['url'] : '',
					isset( $e['request'] ) ? $e['request'] : '',
					isset( $e['response'] ) ? $e['response'] : '',
				);
				$cells = array();
				foreach ( $row as $cell ) {
					$cells[] = self::csv_cell( $cell, $delim );
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download (cells escaped via csv_cell)
				echo implode( $delim, $cells ) . "\r\n";
			}
		}
		exit;
	}
}
