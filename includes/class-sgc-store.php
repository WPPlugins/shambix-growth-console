<?php
/** JSON blobs (raw pulls, built dashboard data) live in a private uploads sub-folder, not in wp_options. */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Store {
	public static function dir() {
		$token = get_option( 'shamgrco_store_token' );
		if ( ! $token ) {
			$token = strtolower( wp_generate_password( 16, false, false ) );
			update_option( 'shamgrco_store_token', $token, false );
		}
		$up = wp_upload_dir( null, false );
		// Folder prefix stays sgc-{token} on disk (historical path; do not rename).
		return trailingslashit( $up['basedir'] ) . 'sgc-' . $token;
	}

	public static function ensure_dir() {
		$d = self::dir();
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
		}
		if ( ! file_exists( $d . '/.htaccess' ) ) {
			@file_put_contents( $d . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $d . '/index.php' ) ) {
			@file_put_contents( $d . '/index.php', "<?php // Silence.\n" );
		}
		return $d;
	}

	/** Active data directory: profile folder when a profile is current, else store root. */
	private static function data_dir() {
		$root = self::ensure_dir();
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pid = SHAMGRCO_Profiles::current();
			if ( $pid ) {
				$pdir = SHAMGRCO_Profiles::dir( $pid );
				if ( $pdir ) {
					if ( ! is_dir( $pdir ) ) {
						wp_mkdir_p( $pdir );
					}
					return $pdir;
				}
			}
		}
		return $root;
	}

	private static function file( $name ) {
		return self::data_dir() . '/' . sanitize_file_name( $name ) . '.json';
	}

	private static function root_file( $name ) {
		return self::ensure_dir() . '/' . sanitize_file_name( $name ) . '.json';
	}

	public static function put( $name, $data ) {
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR );
		return false !== @file_put_contents( self::file( $name ), $json, LOCK_EX );
	}

	public static function get( $name, $default = null ) {
		$f = self::file( $name );
		if ( file_exists( $f ) ) {
			$d = json_decode( (string) file_get_contents( $f ), true );
			return null === $d ? $default : $d;
		}
		// Dual-read: fall back to store root if a legacy root copy still exists.
		$rf = self::root_file( $name );
		if ( $rf !== $f && file_exists( $rf ) ) {
			$d = json_decode( (string) file_get_contents( $rf ), true );
			return null === $d ? $default : $d;
		}
		return $default;
	}

	/** Read only from store root (migration COPY source). */
	public static function get_root( $name, $default = null ) {
		$f = self::root_file( $name );
		if ( ! file_exists( $f ) ) {
			return $default;
		}
		$d = json_decode( (string) file_get_contents( $f ), true );
		return null === $d ? $default : $d;
	}

	public static function delete_root( $name ) {
		$f = self::root_file( $name );
		if ( file_exists( $f ) ) {
			wp_delete_file( $f );
		}
	}

	public static function mtime( $name ) {
		$f = self::file( $name );
		if ( file_exists( $f ) ) {
			return filemtime( $f );
		}
		$rf = self::root_file( $name );
		return ( $rf !== $f && file_exists( $rf ) ) ? filemtime( $rf ) : 0;
	}

	public static function delete( $name ) {
		$f = self::file( $name );
		if ( file_exists( $f ) ) {
			wp_delete_file( $f );
		}
	}

	/** Recursively remove the private store (including profiles/). */
	public static function wipe() {
		$d = self::dir();
		if ( ! is_dir( $d ) ) {
			return;
		}
		self::rrmdir( $d );
	}

	private static function rrmdir( $dir ) {
		$items = (array) glob( $dir . '/{,.}*', GLOB_BRACE );
		foreach ( $items as $f ) {
			$base = basename( $f );
			if ( '.' === $base || '..' === $base ) {
				continue;
			}
			if ( is_dir( $f ) ) {
				self::rrmdir( $f );
			} else {
				wp_delete_file( $f );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty private uploads dir after files removed
		@rmdir( $dir );
	}
}
