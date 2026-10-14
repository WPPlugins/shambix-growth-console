<?php
/** Thin Claude Messages client: filter-supplied Anthropic key or Growth Cloud proxy. */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Claude {
	const API = 'https://api.anthropic.com/v1/';

	private static function headers( $key ) {
		return array(
			'x-api-key'         => $key,
			'anthropic-version' => '2023-06-01',
			'content-type'      => 'application/json',
		);
	}

	/**
	 * POST messages — filter key → Anthropic (with retries); else cloud → SHAMGRCO_Cloud::ai_messages (transport retries; attest re-bind is a separate job step).
	 *
	 * @param array  $payload Anthropic Messages body.
	 * @param int    $timeout Seconds.
	 * @param string $purpose Advisor mode: profile|report|ask (Cloud usage labels only).
	 * @return array|WP_Error decoded response
	 */
	public static function messages( $payload, $timeout = 300, $purpose = '' ) {
		if ( is_array( $payload ) && ! empty( $payload['messages'] ) && is_array( $payload['messages'] ) ) {
			$payload['messages'] = self::normalize_tool_use_inputs( $payload['messages'] );
		}
		$mode = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::ai_mode() : 'none';
		if ( 'cloud' === $mode ) {
			return SHAMGRCO_Cloud::ai_messages( $payload, $timeout, $purpose );
		}
		if ( 'direct' !== $mode ) {
			$err = new WP_Error( 'shamgrco_no_key', 'Add a Growth Cloud API key in Settings.' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, 'shamgrco_no_key', 'messages: no AI backend', self::log_payload_meta( $payload ), $err->get_error_message() );
			}
			return $err;
		}

		$key = SHAMGRCO_Settings::claude_key();
		if ( ! $key ) {
			$err = new WP_Error( 'shamgrco_no_key', 'Add a Growth Cloud API key in Settings.' );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, 'shamgrco_no_key', 'messages: no key', self::log_payload_meta( $payload ), $err->get_error_message() );
			}
			return $err;
		}
		// Settings helpers already apply model / max_tokens filters.
		$payload['model']      = SHAMGRCO_Settings::claude_model();
		$payload['max_tokens'] = SHAMGRCO_Settings::claude_max_tokens();
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running Anthropic API call
			@set_time_limit( $timeout + 60 );
		}
		$url  = self::API . 'messages';
		$t0   = microtime( true );
		$code = 0;
		$r    = null;
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$r = wp_remote_post( $url, array(
				'timeout' => $timeout,
				'headers' => self::headers( $key ),
				'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ),
			) );
			if ( is_wp_error( $r ) ) {
				$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
				if ( class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add( 'claude', false, $r->get_error_code(), 'messages request failed', self::log_payload_meta( $payload ), $r->get_error_message(), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
				}
				return new WP_Error( 'shamgrco_claude_http', 'AI request failed: ' . $r->get_error_message() . ' (if this is a timeout, lower max tokens or pick a faster model).' );
			}
			$code = wp_remote_retrieve_response_code( $r );
			if ( in_array( $code, array( 429, 500, 502, 503, 529 ), true ) && $attempt < 2 ) {
				$ra = (int) wp_remote_retrieve_header( $r, 'retry-after' );
				sleep( min( 20, max( 3, $ra ? $ra : 5 * ( $attempt + 1 ) ) ) );
				continue;
			}
			break;
		}
		$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		$body = wp_remote_retrieve_body( $r );
		$j    = json_decode( $body, true );
		if ( $code >= 400 ) {
			$msg = isset( $j['error']['message'] ) ? $j['error']['message'] : substr( $body, 0, 300 );
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, $code, 'messages HTTP ' . $code, self::log_payload_meta( $payload ), $j ? $j : $body, array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_claude_' . $code, 'AI API ' . $code . ': ' . $msg );
		}
		if ( ! is_array( $j ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::add( 'claude', false, 'bad_body', 'messages unreadable body', self::log_payload_meta( $payload ), $body, array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
			}
			return new WP_Error( 'shamgrco_claude_body', 'Unreadable AI response.' );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'claude', true, $code, 'messages ' . ( isset( $payload['model'] ) ? $payload['model'] : '' ), self::log_payload_meta( $payload ), self::log_response_meta( $j ), array( 'ms' => $ms, 'method' => 'POST', 'url' => $url ) );
		}
		return $j;
	}

	private static function log_payload_meta( $payload ) {
		$p = is_array( $payload ) ? $payload : array();
		return array(
			'model'      => isset( $p['model'] ) ? $p['model'] : '',
			'max_tokens' => isset( $p['max_tokens'] ) ? $p['max_tokens'] : null,
			'tools'      => isset( $p['tools'] ) && is_array( $p['tools'] ) ? count( $p['tools'] ) : 0,
			'messages'   => isset( $p['messages'] ) && is_array( $p['messages'] ) ? count( $p['messages'] ) : 0,
			'payload'    => $p,
		);
	}

	/**
	 * Anthropic requires tool_use.input to be a JSON object.
	 * After JSON store round-trips (json_decode true), empty {} become PHP [] and re-encode as [], which 400s.
	 *
	 * @param array $messages
	 * @return array
	 */
	public static function normalize_tool_use_inputs( $messages ) {
		if ( ! is_array( $messages ) ) {
			return array();
		}
		foreach ( $messages as $mi => $msg ) {
			if ( ! is_array( $msg ) || empty( $msg['content'] ) || ! is_array( $msg['content'] ) ) {
				continue;
			}
			foreach ( $msg['content'] as $bi => $block ) {
				if ( ! is_array( $block ) || empty( $block['type'] ) || 'tool_use' !== $block['type'] ) {
					continue;
				}
				$in = array_key_exists( 'input', $block ) ? $block['input'] : null;
				if ( is_object( $in ) ) {
					continue;
				}
				if ( is_string( $in ) && '' !== $in ) {
					$decoded = json_decode( $in, true );
					$in      = is_array( $decoded ) ? $decoded : array();
				}
				if ( ! is_array( $in ) ) {
					$messages[ $mi ]['content'][ $bi ]['input'] = new stdClass();
					continue;
				}
				if ( ! $in ) {
					// Empty list/assoc → {}
					$messages[ $mi ]['content'][ $bi ]['input'] = new stdClass();
					continue;
				}
				// List (0..n-1 keys) must still encode as an object for this field.
				$keys = array_keys( $in );
				if ( $keys === range( 0, count( $in ) - 1 ) ) {
					$messages[ $mi ]['content'][ $bi ]['input'] = (object) $in;
				}
			}
		}
		return $messages;
	}

	private static function log_response_meta( $j ) {
		$usage = isset( $j['usage'] ) ? $j['usage'] : null;
		$types = array();
		foreach ( isset( $j['content'] ) && is_array( $j['content'] ) ? $j['content'] : array() as $b ) {
			if ( isset( $b['type'] ) ) {
				$types[] = $b['type'] . ( isset( $b['name'] ) ? ':' . $b['name'] : '' );
			}
		}
		return array(
			'id'            => isset( $j['id'] ) ? $j['id'] : '',
			'stop_reason'   => isset( $j['stop_reason'] ) ? $j['stop_reason'] : '',
			'content_types' => $types,
			'usage'         => $usage,
			'body'          => $j,
		);
	}
}
