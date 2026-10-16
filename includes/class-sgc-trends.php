<?php
/**
 * Optional Google Trends via DataForSEO (customer login in Settings).
 * Not Growth Cloud — no credits. Skip entirely when login/password unset.
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Trends {

	/** True when both DataForSEO login and password are saved. */
	public static function configured() {
		$c = self::credentials();
		return $c && $c['login'] && $c['password'];
	}

	/**
	 * @return array{login:string,password:string}|null
	 */
	public static function credentials() {
		if ( ! class_exists( 'SHAMGRCO_Settings' ) ) {
			return null;
		}
		$login = trim( (string) SHAMGRCO_Settings::get( 'dfs_login' ) );
		$pass  = '';
		$enc   = SHAMGRCO_Settings::get( 'dfs_password' );
		if ( $enc && class_exists( 'SHAMGRCO_Crypto' ) ) {
			$pass = (string) SHAMGRCO_Settings::unwrap( $enc );
		}
		if ( '' === $login || '' === $pass ) {
			return null;
		}
		return array( 'login' => $login, 'password' => $pass );
	}

	/**
	 * Enrich keywords missing trend_rel via DataForSEO Google Trends Explore.
	 *
	 * @param array $rows list of [lang, kw] (max 60 used by caller)
	 * @return array|WP_Error map lang|kw => [trend_rel, trend_dir] (trend_dir: 1|-1|0)
	 */
	public static function enrich( $rows ) {
		$cred = self::credentials();
		if ( ! $cred ) {
			return new WP_Error( 'shamgrco_dfs_off', 'DataForSEO is not configured.' );
		}
		$rows = array_slice( array_values( (array) $rows ), 0, 60 );
		if ( ! $rows ) {
			return array();
		}

		$by_lang = array();
		foreach ( $rows as $r ) {
			$lang = isset( $r['lang'] ) ? (string) $r['lang'] : 'en';
			$kw   = isset( $r['kw'] ) ? substr( (string) $r['kw'], 0, 100 ) : '';
			if ( '' === $kw ) {
				continue;
			}
			if ( ! isset( $by_lang[ $lang ] ) ) {
				$by_lang[ $lang ] = array();
			}
			$by_lang[ $lang ][] = $kw;
		}

		$auth = base64_encode( $cred['login'] . ':' . $cred['password'] );
		$out  = array();
		$t0   = microtime( true );

		foreach ( $by_lang as $lang => $kws ) {
			$kws = array_values( array_unique( $kws ) );
			for ( $i = 0; $i < count( $kws ); $i += 5 ) {
				$chunk = array_slice( $kws, $i, 5 );
				$got   = self::explore_chunk( $chunk, $lang, $auth );
				if ( is_wp_error( $got ) ) {
					if ( class_exists( 'SHAMGRCO_Log' ) ) {
						SHAMGRCO_Log::add( 'trends', false, $got->get_error_code(), $got->get_error_message(), array( 'lang' => $lang, 'keywords' => count( $chunk ) ), '', array( 'ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ) ) );
					}
					return $got;
				}
				foreach ( $got as $key => $val ) {
					$out[ $key ] = $val;
				}
			}
		}

		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::add( 'trends', true, 200, 'DataForSEO Trends (' . count( $out ) . ')', array( 'keywords' => count( $rows ) ), array( 'results' => count( $out ) ), array( 'ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ) ) );
		}
		return $out;
	}

	/**
	 * @param string[] $chunk up to 5 keywords
	 * @return array|WP_Error
	 */
	/**
	 * DataForSEO Google Trends market for a keyword lang code (not IT-or-EN-only).
	 *
	 * @param string $lang ISO-ish code from keyword rows.
	 * @return array{0:int,1:string} location_code, language_code
	 */
	private static function dfs_market( $lang ) {
		$lang = strtolower( preg_replace( '/[^a-z]/', '', (string) $lang ) );
		if ( strlen( $lang ) > 2 ) {
			$lang = substr( $lang, 0, 2 );
		}
		$map = array(
			'it' => array( 2380, 'it' ), // Italy
			'de' => array( 2276, 'de' ), // Germany
			'fr' => array( 2250, 'fr' ), // France
			'es' => array( 2724, 'es' ), // Spain
			'nl' => array( 2528, 'nl' ), // Netherlands
			'pt' => array( 2076, 'pt' ), // Brazil (larger Trends sample)
			'pl' => array( 2616, 'pl' ), // Poland
			'en' => array( 2840, 'en' ), // United States
		);
		return isset( $map[ $lang ] ) ? $map[ $lang ] : array( 2840, 'en' );
	}

	private static function explore_chunk( $chunk, $lang, $auth ) {
		list( $location, $language ) = self::dfs_market( $lang );
		$payload  = array(
			array(
				'keywords'      => array_values( $chunk ),
				'location_code' => $location,
				'language_code' => $language,
				'type'          => 'web',
				'time_range'    => 'past_12_months',
			),
		);
		$res = wp_remote_post(
			'https://api.dataforseo.com/v3/keywords_data/google_trends/explore/live',
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Basic ' . $auth,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$msg = is_array( $data ) && ! empty( $data['status_message'] ) ? $data['status_message'] : ( 'DataForSEO HTTP ' . $code );
			return new WP_Error( 'shamgrco_dfs_http', $msg );
		}
		if ( ! empty( $data['status_code'] ) && (int) $data['status_code'] >= 40000 ) {
			return new WP_Error( 'shamgrco_dfs_api', isset( $data['status_message'] ) ? $data['status_message'] : 'DataForSEO error' );
		}

		$out = array();
		foreach ( isset( $data['tasks'] ) ? $data['tasks'] : array() as $task ) {
			foreach ( isset( $task['result'] ) ? $task['result'] : array() as $item ) {
				$kw = '';
				if ( ! empty( $item['keywords'][0] ) ) {
					$kw = (string) $item['keywords'][0];
				} elseif ( ! empty( $item['keyword'] ) ) {
					$kw = (string) $item['keyword'];
				}
				$points = self::flatten_points( $item );
				$sum    = self::summarize( $points );
				if ( '' !== $kw ) {
					$out[ $lang . '|' . $kw ] = $sum;
				}
			}
		}
		foreach ( $chunk as $kw ) {
			$key = $lang . '|' . $kw;
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array( 'trend_rel' => 50, 'trend_dir' => 0 );
			}
		}
		return $out;
	}

	private static function flatten_points( $item ) {
		$pts = array();
		foreach ( isset( $item['items'] ) ? $item['items'] : ( isset( $item['data'] ) ? $item['data'] : array() ) as $g ) {
			$values = isset( $g['data'] ) ? $g['data'] : ( isset( $g['values'] ) ? $g['values'] : array() );
			foreach ( $values as $v ) {
				if ( is_numeric( $v ) ) {
					$pts[] = (float) $v;
				} elseif ( is_array( $v ) ) {
					if ( isset( $v['values'][0] ) && is_numeric( $v['values'][0] ) ) {
						$pts[] = (float) $v['values'][0];
					} elseif ( isset( $v['value'] ) && is_numeric( $v['value'] ) ) {
						$pts[] = (float) $v['value'];
					}
				}
			}
		}
		return $pts;
	}

	/** @return array{trend_rel:int,trend_dir:int} dir 1=up -1=down 0=flat */
	private static function summarize( $points ) {
		if ( ! $points ) {
			return array( 'trend_rel' => 50, 'trend_dir' => 0 );
		}
		$first = $points[0];
		$last  = $points[ count( $points ) - 1 ];
		$avg   = array_sum( $points ) / count( $points );
		$rel   = (int) max( 1, min( 100, round( $avg ) ) );
		$delta = $last - $first;
		$dir   = $delta > 5 ? 1 : ( $delta < -5 ? -1 : 0 );
		return array( 'trend_rel' => $rel, 'trend_dir' => $dir );
	}

	/** Normalize stored trend_dir (string or int) to 1|-1|0|null for the dashboard. */
	public static function normalize_dir( $dir ) {
		if ( null === $dir || '' === $dir ) {
			return null;
		}
		if ( is_numeric( $dir ) ) {
			$n = (int) $dir;
			return $n > 0 ? 1 : ( $n < 0 ? -1 : 0 );
		}
		$s = strtolower( (string) $dir );
		if ( 'up' === $s ) {
			return 1;
		}
		if ( 'down' === $s ) {
			return -1;
		}
		if ( 'flat' === $s ) {
			return 0;
		}
		return null;
	}
}
