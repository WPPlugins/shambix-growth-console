<?php
/** Encrypts secrets at rest (AES-256-GCM, key derived from the site's wp-config salts). */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Crypto {
	const PREFIX = 'sgc1:';

	private static function key() {
		$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) . wp_salt( 'auth' );
		return hash( 'sha256', 'sgc|' . $material, true );
	}

	/**
	 * Whether OpenSSL AES-GCM is available for at-rest encryption.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' );
	}

	/**
	 * Encrypt a secret. Returns empty string if OpenSSL is unavailable (never store reversible Base64).
	 *
	 * @param string $plain
	 * @return string Ciphertext with sgc1: prefix, or '' on failure / missing OpenSSL.
	 */
	public static function encrypt( $plain ) {
		if ( '' === (string) $plain ) {
			return '';
		}
		if ( ! self::available() ) {
			return '';
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ct || '' === $tag ) {
			return '';
		}
		return self::PREFIX . base64_encode( $iv . $tag . $ct );
	}

	/**
	 * Decrypt a value from encrypt(). Legacy b64: blobs are rejected (not encrypted at rest).
	 *
	 * @param string $stored
	 * @return string Plaintext or ''.
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored ) {
			return '';
		}
		// Legacy reversible Base64 (pre-review): refuse to use as a secret.
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			return '';
		}
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}
		if ( ! self::available() ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ) );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$out = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $out ? '' : $out; // Empty if salts changed: user re-enters the secret.
	}
}
