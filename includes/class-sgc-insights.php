<?php
/**
 * Pure KPI math for the dashboard builder. No Settings, Store, or WordPress APIs.
 * Builder::build() is the only production caller that feeds these functions.
 */
class SHAMGRCO_Insights {

	/** Min impressions for a query to enter CTR-gap candidate set. */
	const CTR_GAP_MIN_IMPR = 100;

	/** Flag when observed CTR is below this fraction of the bucket median. */
	const CTR_GAP_RATIO = 0.6;

	/** Max CTR-gap rows returned (digest / blob caps applied by caller). */
	const CTR_GAP_CAP = 40;

	/** Min impressions (current or prior) to score a mover. */
	const QUERY_CHANGE_MIN_IMPR = 5;

	/** Cap per query_changes segment. */
	const QUERY_CHANGE_CAP = 40;

	/** Prior-period clicks floor before decay/rise flags apply. */
	const PAGE_TREND_MIN_CLICKS = 10;

	/** Absolute relative click change for decaying / rising. */
	const PAGE_TREND_DELTA = 0.3;

	/** Cap for decaying / rising lists. */
	const PAGE_TREND_CAP = 40;

	/** Min impression share per page for cannibalisation. */
	const CANNIBAL_MIN_SHARE = 0.2;

	/** Cap cannibalisation rows. */
	const CANNIBAL_CAP = 40;

	/** GSC reporting lag (days) before post-Done window starts. */
	const TASK_IMPACT_LAG_DAYS = 3;

	/** Minimum post-Done days with data before a verdict other than too_early. */
	const TASK_IMPACT_MIN_POST_DAYS = 14;

	/** Window length (days) before and after Done for impact. */
	const TASK_IMPACT_WINDOW = 28;

	/** Seconds per day (avoid WordPress DAY_IN_SECONDS in unit tests). */
	const DAY_SECONDS = 86400;

	/**
	 * Known AI referral host suffixes (match source or source host).
	 *
	 * @return string[]
	 */
	public static function ai_source_hosts() {
		return array(
			'chatgpt.com',
			'chat.openai.com',
			'openai.com',
			'perplexity.ai',
			'claude.ai',
			'anthropic.com',
			'gemini.google.com',
			'bard.google.com',
			'copilot.microsoft.com',
			'bing.com/chat',
			'you.com',
			'poe.com',
			'phind.com',
			'meta.ai',
		);
	}

	/**
	 * Sitewide funnel steps: impressions → clicks → organic sessions → outcomes.
	 * Missing / null inputs hide that step (caller may also hide on GA4 _error).
	 *
	 * @param array $current Keys: impressions, clicks, sessions, outcomes (int|null).
	 * @param array $prior   Same keys for previous window.
	 * @return array{steps:array<int,array>,note:?string}
	 */
	public static function funnel_steps( $current, $prior ) {
		$current = is_array( $current ) ? $current : array();
		$prior   = is_array( $prior ) ? $prior : array();
		$defs    = array(
			array( 'impressions', 'impressions' ),
			array( 'clicks', 'clicks' ),
			array( 'sessions', 'sessions' ),
			array( 'outcomes', 'outcomes' ),
		);
		$steps = array();
		foreach ( $defs as $def ) {
			$key = $def[0];
			if ( ! array_key_exists( $key, $current ) || null === $current[ $key ] ) {
				continue;
			}
			$val = (int) $current[ $key ];
			$prv = array_key_exists( $key, $prior ) && null !== $prior[ $key ]
				? (int) $prior[ $key ]
				: null;
			$steps[] = array(
				'key'   => $key,
				'value' => $val,
				'prior' => $prv,
				'dir'   => self::dir( $val, $prv ),
				'delta' => null !== $prv ? $val - $prv : null,
			);
		}
		$note = null;
		if ( $steps ) {
			$last = $steps[ count( $steps ) - 1 ];
			if ( 'outcomes' === $last['key'] && 0 === (int) $last['value'] ) {
				$note = 'no_outcomes';
			}
		}
		return array(
			'steps' => $steps,
			'note'  => $note,
		);
	}

	/**
	 * Queries ranking well but clicked rarely vs the site's own CTR curve.
	 * Derives CTR as c/i when i > 0. Rows with cls === brand are excluded.
	 *
	 * @param array $queries Rows with q, c, i, p, optional page, cls.
	 * @return array<int,array>
	 */
	public static function ctr_gaps( $queries ) {
		$queries = is_array( $queries ) ? $queries : array();
		$buckets = array();
		foreach ( $queries as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			if ( isset( $r['cls'] ) && 'brand' === $r['cls'] ) {
				continue;
			}
			$i = isset( $r['i'] ) ? (int) $r['i'] : 0;
			$c = isset( $r['c'] ) ? (int) $r['c'] : 0;
			$p = isset( $r['p'] ) ? (float) $r['p'] : 0.0;
			if ( $i < 1 || $p < 0.5 || $p > 10.5 ) {
				continue;
			}
			$bucket = (int) max( 1, min( 10, (int) round( $p ) ) );
			$ctr    = $c / $i;
			$buckets[ $bucket ][] = $ctr;
		}
		$medians = array();
		foreach ( $buckets as $b => $ctrs ) {
			if ( count( $ctrs ) < 3 ) {
				continue;
			}
			sort( $ctrs, SORT_NUMERIC );
			$n              = count( $ctrs );
			$medians[ $b ] = 0 === $n % 2
				? ( $ctrs[ $n / 2 - 1 ] + $ctrs[ $n / 2 ] ) / 2
				: $ctrs[ (int) floor( $n / 2 ) ];
		}
		$out = array();
		foreach ( $queries as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			if ( isset( $r['cls'] ) && 'brand' === $r['cls'] ) {
				continue;
			}
			$i = isset( $r['i'] ) ? (int) $r['i'] : 0;
			$c = isset( $r['c'] ) ? (int) $r['c'] : 0;
			$p = isset( $r['p'] ) ? (float) $r['p'] : 0.0;
			if ( $i < self::CTR_GAP_MIN_IMPR || $p < 0.5 || $p > 10.5 ) {
				continue;
			}
			$bucket = (int) max( 1, min( 10, (int) round( $p ) ) );
			if ( ! isset( $medians[ $bucket ] ) || $medians[ $bucket ] <= 0 ) {
				continue;
			}
			$ctr = $c / $i;
			$exp = $medians[ $bucket ];
			if ( $ctr >= $exp * self::CTR_GAP_RATIO ) {
				continue;
			}
			$missed = (int) round( ( $exp - $ctr ) * $i );
			if ( $missed < 1 ) {
				continue;
			}
			$out[] = array(
				'q'            => isset( $r['q'] ) ? (string) $r['q'] : '',
				'page'         => isset( $r['page'] ) ? (string) $r['page'] : '',
				'pos'          => round( $p, 1 ),
				'impr'         => $i,
				'ctr'          => round( $ctr, 4 ),
				'expected_ctr' => round( $exp, 4 ),
				'missed_clicks'=> $missed,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['missed_clicks'] <=> $a['missed_clicks'];
			}
		);
		return array_slice( $out, 0, self::CTR_GAP_CAP );
	}

	/**
	 * Four segments for the movers panel. Blob movers (gainers only) stays separate.
	 *
	 * @param array $l28 Current window query rows (q, c, i, p, cls…).
	 * @param array $p28 Prior window query rows.
	 * @return array{new:array,lost:array,gainers:array,losers:array}
	 */
	public static function query_changes( $l28, $p28 ) {
		$l28 = is_array( $l28 ) ? $l28 : array();
		$p28 = is_array( $p28 ) ? $p28 : array();
		$cur = array();
		foreach ( $l28 as $r ) {
			if ( ! is_array( $r ) || empty( $r['q'] ) ) {
				continue;
			}
			$cur[ (string) $r['q'] ] = $r;
		}
		$prv = array();
		foreach ( $p28 as $r ) {
			if ( ! is_array( $r ) || empty( $r['q'] ) ) {
				continue;
			}
			$prv[ (string) $r['q'] ] = $r;
		}
		$new     = array();
		$lost    = array();
		$gainers = array();
		$losers  = array();
		foreach ( $cur as $q => $r ) {
			$i = isset( $r['i'] ) ? (int) $r['i'] : 0;
			$c = isset( $r['c'] ) ? (int) $r['c'] : 0;
			if ( ! isset( $prv[ $q ] ) ) {
				if ( $i >= self::QUERY_CHANGE_MIN_IMPR ) {
					$new[] = self::change_row( $r, null );
				}
				continue;
			}
			$pr = $prv[ $q ];
			$pi = isset( $pr['i'] ) ? (int) $pr['i'] : 0;
			$pc = isset( $pr['c'] ) ? (int) $pr['c'] : 0;
			if ( $i < self::QUERY_CHANGE_MIN_IMPR && $pi < self::QUERY_CHANGE_MIN_IMPR ) {
				continue;
			}
			$dc = $c - $pc;
			$di = $i - $pi;
			$row = self::change_row( $r, $pr );
			if ( $dc > 0 || ( 0 === $dc && $di > 0 ) ) {
				$gainers[] = $row;
			} elseif ( $dc < 0 || ( 0 === $dc && $di < 0 ) ) {
				$losers[] = $row;
			}
		}
		foreach ( $prv as $q => $r ) {
			if ( isset( $cur[ $q ] ) ) {
				continue;
			}
			$i = isset( $r['i'] ) ? (int) $r['i'] : 0;
			if ( $i >= self::QUERY_CHANGE_MIN_IMPR ) {
				$lost[] = self::change_row( null, $r );
			}
		}
		$by_clicks = static function ( $a, $b ) {
			$da = abs( (int) $a['dc'] );
			$db = abs( (int) $b['dc'] );
			if ( $da !== $db ) {
				return $db <=> $da;
			}
			return abs( (int) $b['di'] ) <=> abs( (int) $a['di'] );
		};
		usort( $gainers, $by_clicks );
		usort( $losers, $by_clicks );
		usort(
			$new,
			static function ( $a, $b ) {
				return (int) $b['i'] <=> (int) $a['i'];
			}
		);
		usort(
			$lost,
			static function ( $a, $b ) {
				return (int) $b['pi'] <=> (int) $a['pi'];
			}
		);
		$cap = self::QUERY_CHANGE_CAP;
		return array(
			'new'     => array_slice( $new, 0, $cap ),
			'lost'    => array_slice( $lost, 0, $cap ),
			'gainers' => array_slice( $gainers, 0, $cap ),
			'losers'  => array_slice( $losers, 0, $cap ),
		);
	}

	/**
	 * Per-page deltas and decaying / rising flags.
	 *
	 * @param array $pages Rows with page, c, i, p, and prior pc/pi/pp (or nested prior).
	 * @return array{pages:array,decaying:array,rising:array}
	 */
	public static function page_trends( $pages ) {
		$pages = is_array( $pages ) ? $pages : array();
		$all   = array();
		$dec   = array();
		$rise  = array();
		foreach ( $pages as $r ) {
			if ( ! is_array( $r ) || empty( $r['page'] ) ) {
				continue;
			}
			$c  = isset( $r['c'] ) ? (int) $r['c'] : 0;
			$i  = isset( $r['i'] ) ? (int) $r['i'] : 0;
			$p  = isset( $r['p'] ) ? (float) $r['p'] : 0.0;
			$pc = array_key_exists( 'pc', $r ) && null !== $r['pc'] ? (int) $r['pc'] : null;
			$pi = array_key_exists( 'pi', $r ) && null !== $r['pi'] ? (int) $r['pi'] : null;
			$pp = array_key_exists( 'pp', $r ) && null !== $r['pp'] ? (float) $r['pp'] : null;
			$d_clicks = null !== $pc ? $c - $pc : null;
			$d_impr   = null !== $pi ? $i - $pi : null;
			$d_pos    = null !== $pp ? round( $p - $pp, 1 ) : null;
			$d_impr_pct = ( null !== $pi && $pi > 0 ) ? round( ( $i - $pi ) / $pi, 4 ) : null;
			$d_clicks_pct = ( null !== $pc && $pc > 0 ) ? ( $c - $pc ) / $pc : null;
			$flag = null;
			if ( null !== $pc && $pc >= self::PAGE_TREND_MIN_CLICKS && null !== $d_clicks_pct ) {
				if ( $d_clicks_pct <= -self::PAGE_TREND_DELTA ) {
					$flag = 'decaying';
				} elseif ( $d_clicks_pct >= self::PAGE_TREND_DELTA ) {
					$flag = 'rising';
				}
			}
			$row = array(
				'page'       => (string) $r['page'],
				'c'          => $c,
				'i'          => $i,
				'p'          => $p,
				'pc'         => $pc,
				'pi'         => $pi,
				'pp'         => $pp,
				'd_clicks'   => $d_clicks,
				'd_impr'     => $d_impr,
				'd_pos'      => $d_pos,
				'd_impr_pct' => $d_impr_pct,
				'flag'       => $flag,
			);
			$all[] = $row;
			if ( 'decaying' === $flag ) {
				$dec[] = $row;
			} elseif ( 'rising' === $flag ) {
				$rise[] = $row;
			}
		}
		usort(
			$dec,
			static function ( $a, $b ) {
				$pa = ( null !== $a['pc'] && $a['pc'] > 0 ) ? ( $a['c'] - $a['pc'] ) / $a['pc'] : 0;
				$pb = ( null !== $b['pc'] && $b['pc'] > 0 ) ? ( $b['c'] - $b['pc'] ) / $b['pc'] : 0;
				return $pa <=> $pb;
			}
		);
		usort(
			$rise,
			static function ( $a, $b ) {
				$pa = ( null !== $a['pc'] && $a['pc'] > 0 ) ? ( $a['c'] - $a['pc'] ) / $a['pc'] : 0;
				$pb = ( null !== $b['pc'] && $b['pc'] > 0 ) ? ( $b['c'] - $b['pc'] ) / $b['pc'] : 0;
				return $pb <=> $pa;
			}
		);
		$cap = self::PAGE_TREND_CAP;
		return array(
			'pages'    => $all,
			'decaying' => array_slice( $dec, 0, $cap ),
			'rising'   => array_slice( $rise, 0, $cap ),
		);
	}

	/**
	 * Queries where 2+ own pages each hold a meaningful share of impressions.
	 *
	 * @param array $page_query Rows with q, page, i, p, optional c.
	 * @return array<int,array>
	 */
	public static function cannibalisation( $page_query ) {
		$page_query = is_array( $page_query ) ? $page_query : array();
		$by_q       = array();
		foreach ( $page_query as $r ) {
			if ( ! is_array( $r ) || empty( $r['q'] ) || empty( $r['page'] ) ) {
				continue;
			}
			$q = (string) $r['q'];
			$by_q[ $q ][] = array(
				'page' => (string) $r['page'],
				'impr' => isset( $r['i'] ) ? (int) $r['i'] : 0,
				'pos'  => isset( $r['p'] ) ? (float) $r['p'] : 0.0,
				'c'    => isset( $r['c'] ) ? (int) $r['c'] : 0,
			);
		}
		$out = array();
		foreach ( $by_q as $q => $pages ) {
			$total = 0;
			foreach ( $pages as $pg ) {
				$total += $pg['impr'];
			}
			if ( $total < 1 ) {
				continue;
			}
			$strong = array();
			foreach ( $pages as $pg ) {
				$share = $pg['impr'] / $total;
				if ( $share >= self::CANNIBAL_MIN_SHARE ) {
					$pg['share'] = round( $share, 4 );
					$strong[]    = $pg;
				}
			}
			if ( count( $strong ) < 2 ) {
				continue;
			}
			usort(
				$strong,
				static function ( $a, $b ) {
					if ( $a['pos'] !== $b['pos'] ) {
						return $a['pos'] <=> $b['pos'];
					}
					return $b['c'] <=> $a['c'];
				}
			);
			$out[] = array(
				'q'                   => $q,
				'pages'               => $strong,
				'recommended_primary' => $strong[0]['page'],
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return count( $b['pages'] ) <=> count( $a['pages'] );
			}
		);
		return array_slice( $out, 0, self::CANNIBAL_CAP );
	}

	/**
	 * Tracking checklist items (codes + severity). No English sentences.
	 *
	 * @param array $ctx Keys: gsc_clicks, ga4_organic_sessions, not_set_landing_share,
	 *                   direct_share, outcome_events, sessions, spam_hosts_count, truncated (bool).
	 * @return array<int,array{code:string,severity:string}>
	 */
	public static function tracking_checks( $ctx ) {
		$ctx   = is_array( $ctx ) ? $ctx : array();
		$checks = array();
		if ( ! empty( $ctx['truncated'] ) ) {
			$checks[] = array( 'code' => 'landing_truncated', 'severity' => 'warn' );
		}
		$clicks   = isset( $ctx['gsc_clicks'] ) ? $ctx['gsc_clicks'] : null;
		$sessions = isset( $ctx['ga4_organic_sessions'] ) ? $ctx['ga4_organic_sessions'] : null;
		if ( null !== $clicks && null !== $sessions && (int) $sessions > 0 && (int) $clicks > 0 ) {
			$ratio = (float) $clicks / (float) $sessions;
			if ( $ratio < 0.5 || $ratio > 1.5 ) {
				$checks[] = array( 'code' => 'click_session_ratio', 'severity' => 'warn' );
			} else {
				$checks[] = array( 'code' => 'click_session_ok', 'severity' => 'ok' );
			}
		}
		$ns = isset( $ctx['not_set_landing_share'] ) ? (float) $ctx['not_set_landing_share'] : null;
		if ( null !== $ns && $ns >= 0.25 ) {
			$checks[] = array( 'code' => 'not_set_landing', 'severity' => 'warn' );
		}
		$direct = isset( $ctx['direct_share'] ) ? (float) $ctx['direct_share'] : null;
		if ( null !== $direct && $direct >= 0.5 ) {
			$checks[] = array( 'code' => 'direct_heavy', 'severity' => 'warn' );
		}
		$outcomes = isset( $ctx['outcome_events'] ) ? $ctx['outcome_events'] : null;
		$sess_all = isset( $ctx['sessions'] ) ? (int) $ctx['sessions'] : 0;
		if ( null !== $outcomes && 0 === (int) $outcomes && $sess_all > 0 ) {
			$checks[] = array( 'code' => 'zero_outcomes', 'severity' => 'bad' );
		} elseif ( null !== $outcomes && (int) $outcomes > 0 ) {
			$checks[] = array( 'code' => 'outcomes_ok', 'severity' => 'ok' );
		}
		$spam = isset( $ctx['spam_hosts_count'] ) ? (int) $ctx['spam_hosts_count'] : 0;
		if ( $spam > 0 ) {
			$checks[] = array( 'code' => 'referral_spam', 'severity' => 'warn' );
		}
		return $checks;
	}

	/**
	 * Compare 28d before vs after a Done date for one page's daily series.
	 *
	 * @param array  $task       Keys: at (Y-m-d or datetime), page.
	 * @param array  $page_daily Rows with d, page, c, i, p (or filtered to one page).
	 * @param string $as_of      Optional "today" Y-m-d for tests (default gmdate).
	 * @return array{verdict:string,before:?array,after:?array,page:string}
	 */
	public static function task_impact( $task, $page_daily, $as_of = null ) {
		$task = is_array( $task ) ? $task : array();
		$page = isset( $task['page'] ) ? (string) $task['page'] : '';
		$at   = isset( $task['at'] ) ? substr( (string) $task['at'], 0, 10 ) : '';
		$empty = array(
			'verdict' => 'too_early',
			'before'  => null,
			'after'   => null,
			'page'    => $page,
		);
		if ( '' === $page || '' === $at || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $at ) ) {
			return $empty;
		}
		$as_of = $as_of ? substr( (string) $as_of, 0, 10 ) : gmdate( 'Y-m-d' );
		$day   = self::DAY_SECONDS;
		$start_after = gmdate( 'Y-m-d', strtotime( $at . ' UTC' ) + self::TASK_IMPACT_LAG_DAYS * $day );
		$end_after   = gmdate( 'Y-m-d', strtotime( $start_after . ' UTC' ) + ( self::TASK_IMPACT_WINDOW - 1 ) * $day );
		$end_before  = gmdate( 'Y-m-d', strtotime( $at . ' UTC' ) - $day );
		$start_before = gmdate( 'Y-m-d', strtotime( $end_before . ' UTC' ) - ( self::TASK_IMPACT_WINDOW - 1 ) * $day );

		$days_since_start = (int) floor( ( strtotime( $as_of . ' UTC' ) - strtotime( $start_after . ' UTC' ) ) / $day );
		if ( $days_since_start < self::TASK_IMPACT_MIN_POST_DAYS ) {
			return $empty;
		}
		if ( $end_after > $as_of ) {
			$end_after = $as_of;
		}

		$before = self::sum_daily_window( $page_daily, $page, $start_before, $end_before );
		$after  = self::sum_daily_window( $page_daily, $page, $start_after, $end_after );
		if ( null === $before || null === $after ) {
			return array(
				'verdict' => 'too_early',
				'before'  => $before,
				'after'   => $after,
				'page'    => $page,
			);
		}
		$bc = $before['c'];
		$ac = $after['c'];
		$dir = self::dir( $ac, $bc, 0.05 );
		$verdict = 'flat';
		if ( 'up' === $dir ) {
			$verdict = 'improved';
		} elseif ( 'down' === $dir ) {
			$verdict = 'worse';
		}
		return array(
			'verdict' => $verdict,
			'before'  => $before,
			'after'   => $after,
			'page'    => $page,
		);
	}

	/**
	 * Normalize a DataForSEO-like SERP payload into top other domains.
	 *
	 * @param mixed  $raw      Decoded API rows or {items:[...]} / list of {domain|url, rank|rank_group}.
	 * @param string $own_host This site's host (www stripped).
	 * @return array<int,array{domain:string,rank:int,query?:string}>
	 */
	public static function serp_rows( $raw, $own_host ) {
		$own = strtolower( preg_replace( '/^www\./', '', (string) $own_host ) );
		$rows = array();
		if ( is_array( $raw ) ) {
			if ( isset( $raw['items'] ) && is_array( $raw['items'] ) ) {
				$rows = $raw['items'];
			} elseif ( isset( $raw['rows'] ) && is_array( $raw['rows'] ) ) {
				$rows = $raw['rows'];
			} else {
				$rows = $raw;
			}
		}
		$by_domain = array();
		foreach ( $rows as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$domain = '';
			if ( ! empty( $item['domain'] ) ) {
				$domain = (string) $item['domain'];
			} elseif ( ! empty( $item['url'] ) ) {
				$parts = parse_url( (string) $item['url'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure Insights, no WP.
				$domain = ( is_array( $parts ) && ! empty( $parts['host'] ) ) ? (string) $parts['host'] : '';
			}
			$domain = strtolower( preg_replace( '/^www\./', '', $domain ) );
			if ( '' === $domain || ( $own && $domain === $own ) ) {
				continue;
			}
			$rank = 999;
			if ( isset( $item['rank_group'] ) ) {
				$rank = (int) $item['rank_group'];
			} elseif ( isset( $item['rank'] ) ) {
				$rank = (int) $item['rank'];
			} elseif ( isset( $item['position'] ) ) {
				$rank = (int) $item['position'];
			}
			if ( ! isset( $by_domain[ $domain ] ) || $rank < $by_domain[ $domain ]['rank'] ) {
				$row = array(
					'domain' => $domain,
					'rank'   => $rank,
				);
				if ( ! empty( $item['query'] ) ) {
					$row['query'] = (string) $item['query'];
				}
				$by_domain[ $domain ] = $row;
			}
		}
		$list = array_values( $by_domain );
		usort(
			$list,
			static function ( $a, $b ) {
				return $a['rank'] <=> $b['rank'];
			}
		);
		return array_slice( $list, 0, 5 );
	}

	/**
	 * Filter GA4 source rows to known AI hosts.
	 *
	 * @param array $sources Rows with source / sessionSource / host keys and metric counts.
	 * @return array
	 */
	public static function filter_ai_sources( $sources ) {
		$sources = is_array( $sources ) ? $sources : array();
		$hosts   = self::ai_source_hosts();
		$out     = array();
		foreach ( $sources as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$src = '';
			foreach ( array( 'source', 'sessionSource', 'host', 's' ) as $k ) {
				if ( ! empty( $r[ $k ] ) ) {
					$src = strtolower( (string) $r[ $k ] );
					break;
				}
			}
			if ( '' === $src ) {
				continue;
			}
			foreach ( $hosts as $h ) {
				if ( false !== strpos( $src, $h ) ) {
					$out[] = $r;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Direction vs prior. Flat when relative change within $tol (default 5%).
	 *
	 * @param int|float      $cur
	 * @param int|float|null $prv
	 * @param float          $tol
	 * @return string up|flat|down|unknown
	 */
	public static function dir( $cur, $prv, $tol = 0.05 ) {
		if ( null === $prv ) {
			return 'unknown';
		}
		$cur = (float) $cur;
		$prv = (float) $prv;
		if ( 0.0 === $prv ) {
			if ( $cur > 0 ) {
				return 'up';
			}
			if ( $cur < 0 ) {
				return 'down';
			}
			return 'flat';
		}
		$rel = ( $cur - $prv ) / abs( $prv );
		if ( $rel > $tol ) {
			return 'up';
		}
		if ( $rel < -$tol ) {
			return 'down';
		}
		return 'flat';
	}

	/**
	 * @param array|null $cur
	 * @param array|null $prv
	 * @return array
	 */
	private static function change_row( $cur, $prv ) {
		$r = array(
			'q'   => '',
			'cls' => '',
			'c'   => 0,
			'i'   => 0,
			'p'   => 0.0,
			'pc'  => null,
			'pi'  => null,
			'pp'  => null,
			'dc'  => 0,
			'di'  => 0,
			'dp'  => null,
		);
		if ( is_array( $cur ) ) {
			$r['q']   = isset( $cur['q'] ) ? (string) $cur['q'] : '';
			$r['cls'] = isset( $cur['cls'] ) ? (string) $cur['cls'] : '';
			$r['c']   = isset( $cur['c'] ) ? (int) $cur['c'] : 0;
			$r['i']   = isset( $cur['i'] ) ? (int) $cur['i'] : 0;
			$r['p']   = isset( $cur['p'] ) ? (float) $cur['p'] : 0.0;
		}
		if ( is_array( $prv ) ) {
			if ( '' === $r['q'] && isset( $prv['q'] ) ) {
				$r['q'] = (string) $prv['q'];
			}
			if ( '' === $r['cls'] && isset( $prv['cls'] ) ) {
				$r['cls'] = (string) $prv['cls'];
			}
			$r['pc'] = isset( $prv['c'] ) ? (int) $prv['c'] : 0;
			$r['pi'] = isset( $prv['i'] ) ? (int) $prv['i'] : 0;
			$r['pp'] = isset( $prv['p'] ) ? (float) $prv['p'] : 0.0;
		}
		$r['dc'] = $r['c'] - ( null !== $r['pc'] ? $r['pc'] : 0 );
		$r['di'] = $r['i'] - ( null !== $r['pi'] ? $r['pi'] : 0 );
		if ( null !== $r['pp'] ) {
			$r['dp'] = round( $r['p'] - $r['pp'], 1 );
		}
		return $r;
	}

	/**
	 * @param array  $daily
	 * @param string $page
	 * @param string $start Y-m-d
	 * @param string $end   Y-m-d
	 * @return array{c:int,i:int,p:float,days:int}|null
	 */
	private static function sum_daily_window( $daily, $page, $start, $end ) {
		$daily = is_array( $daily ) ? $daily : array();
		$c     = 0;
		$i     = 0;
		$pw    = 0.0;
		$days  = 0;
		$page_key = self::norm_path( $page );
		foreach ( $daily as $r ) {
			if ( ! is_array( $r ) || empty( $r['d'] ) ) {
				continue;
			}
			$d = substr( (string) $r['d'], 0, 10 );
			if ( $d < $start || $d > $end ) {
				continue;
			}
			if ( isset( $r['page'] ) && self::norm_path( (string) $r['page'] ) !== $page_key ) {
				continue;
			}
			$rc = isset( $r['c'] ) ? (int) $r['c'] : 0;
			$ri = isset( $r['i'] ) ? (int) $r['i'] : 0;
			$rp = isset( $r['p'] ) ? (float) $r['p'] : 0.0;
			$c += $rc;
			$i += $ri;
			$pw += $rp * max( 1, $ri );
			$days++;
		}
		if ( $days < 1 ) {
			return null;
		}
		return array(
			'c'    => $c,
			'i'    => $i,
			'p'    => $i > 0 ? round( $pw / $i, 1 ) : 0.0,
			'days' => $days,
		);
	}

	/**
	 * @param string $path
	 * @return string
	 */
	private static function norm_path( $path ) {
		$path = '/' . ltrim( str_replace( '\\', '/', (string) $path ), '/' );
		return rtrim( $path, '/\\' );
	}
}
