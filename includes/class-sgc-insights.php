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
	 * Known AI referral host / path fragments (match against session source).
	 * Keep broad enough for subdomains (strpos) without matching plain google.com organic.
	 *
	 * @return string[]
	 */
	public static function ai_source_hosts() {
		return array(
			// OpenAI / ChatGPT
			'chatgpt.com',
			'chat.openai.com',
			'chat-gpt.org',
			'openai.com',
			// Anthropic
			'claude.ai',
			'anthropic.com',
			// Google Gemini (not plain google.com / AI Overviews)
			'gemini.google.com',
			'bard.google.com',
			'aistudio.google.com',
			'notebooklm.google.com',
			'gemini-api.google.com',
			'palm-ai.google.com',
			// Microsoft Copilot / Edge
			'copilot.microsoft.com',
			'copilot.com',
			'bing.com/chat',
			'sydney.bing.com',
			'edgeservices.bing.com',
			'edgeservices.net',
			'edgeservices',
			'edgepilot',
			'duckduckgo.com/chat',
			// Perplexity + peers
			'perplexity.ai',
			'perplexity.com',
			'www.perplexity.ai',
			'you.com',
			'phind.com',
			'poe.com',
			'meta.ai',
			// GA4 AI Assistant channel names (DeepSeek / Grok)
			'deepseek.com',
			'chat.deepseek.com',
			'grok.com',
			'grok.x.ai',
			'x.ai',
			// Other common assistants / AI writing tools seen as referrers
			'mistral.ai',
			'chat.mistral.ai',
			'character.ai',
			'huggingface.co',
			'chat.brave.com',
			'andi.search',
			'kagi.com',
			'duck.ai',
			'chat.lmsys.org',
			'quillbot.com',
			'blackbox.ai',
			'copy.ai',
			'jasper.ai',
			'writesonic.com',
			'iask.ai',
			'cohere.ai',
			'cohere.com',
			'exa.ai',
			'nimble.ai',
			'inflection.ai',
			'chatglm.cn',
			'baichuan-ai.com',
			'zhipu.ai',
			'xiaoice.com',
		);
	}

	/**
	 * True when a GA source/medium row is AI-assistant traffic.
	 *
	 * @param string $src    Lowercased session source.
	 * @param string $medium Lowercased session medium.
	 * @return bool
	 */
	public static function is_ai_referral( $src, $medium = '' ) {
		$src    = strtolower( trim( (string) $src ) );
		$medium = strtolower( trim( (string) $medium ) );
		if ( '' === $src && '' === $medium ) {
			return false;
		}
		// GA4 default channel (May 2026+): medium ai-assistant.
		if ( false !== strpos( $medium, 'ai-assistant' ) || false !== strpos( $medium, 'ai_assistant' ) ) {
			return true;
		}
		if ( '' === $src ) {
			return false;
		}
		foreach ( self::ai_source_hosts() as $h ) {
			if ( false !== strpos( $src, $h ) ) {
				return true;
			}
		}
		return false;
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

	/** Relative gap (Woo orders vs GA4 purchase events) that triggers a tracking warn. */
	const WOO_GA4_ORDERS_MISMATCH = 0.25;

	/**
	 * Tracking checklist items (codes + severity). No English sentences.
	 *
	 * @param array $ctx Keys: gsc_clicks, ga4_organic_sessions, not_set_landing_share,
	 *                   direct_share, outcome_events, sessions, spam_hosts_count, truncated (bool).
	 *                   soft_outcomes (bool: blog / editorial, zero goals is a warning not an error).
	 *                   woo_orders_l28, ga4_purchase_events_l28 (ints; purchase sites only).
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
			$checks[] = array( 'code' => 'zero_outcomes', 'severity' => ! empty( $ctx['soft_outcomes'] ) ? 'warn' : 'bad' );
		} elseif ( null !== $outcomes && (int) $outcomes > 0 ) {
			$checks[] = array( 'code' => 'outcomes_ok', 'severity' => 'ok' );
		}
		$spam = isset( $ctx['spam_hosts_count'] ) ? (int) $ctx['spam_hosts_count'] : 0;
		if ( $spam > 0 ) {
			$checks[] = array( 'code' => 'referral_spam', 'severity' => 'warn' );
		}
		if ( array_key_exists( 'woo_orders_l28', $ctx ) && array_key_exists( 'ga4_purchase_events_l28', $ctx ) ) {
			$gap = self::woo_ga4_orders_gap(
				isset( $ctx['woo_orders_l28'] ) ? $ctx['woo_orders_l28'] : null,
				isset( $ctx['ga4_purchase_events_l28'] ) ? $ctx['ga4_purchase_events_l28'] : null
			);
			if ( null !== $gap && $gap >= self::WOO_GA4_ORDERS_MISMATCH ) {
				$checks[] = array( 'code' => 'woo_ga4_orders_mismatch', 'severity' => 'warn' );
			}
		}
		return $checks;
	}

	/**
	 * Average order value from order count and net revenue.
	 *
	 * @param int|float $orders
	 * @param int|float $net
	 * @return float|null Null when no orders.
	 */
	public static function woo_aov( $orders, $net ) {
		$orders = (int) $orders;
		if ( $orders < 1 ) {
			return null;
		}
		return round( (float) $net / $orders, 2 );
	}

	/**
	 * Sum daily woo rows into a period totals blob (orders, net, gross, refunds, items, aov).
	 *
	 * @param array  $daily Rows with d, orders, net (and optional gross, refunds, items).
	 * @param string $start Y-m-d inclusive.
	 * @param string $end   Y-m-d inclusive.
	 * @return array{orders:int,net:float,gross:float,refunds:float,items:int,aov:?float}
	 */
	public static function woo_window_totals( $daily, $start, $end ) {
		$daily = is_array( $daily ) ? $daily : array();
		$start = substr( (string) $start, 0, 10 );
		$end   = substr( (string) $end, 0, 10 );
		$orders = 0;
		$net    = 0.0;
		$gross  = 0.0;
		$refunds = 0.0;
		$items  = 0;
		foreach ( $daily as $r ) {
			if ( ! is_array( $r ) || empty( $r['d'] ) ) {
				continue;
			}
			$d = substr( (string) $r['d'], 0, 10 );
			if ( $d < $start || $d > $end ) {
				continue;
			}
			$orders  += isset( $r['orders'] ) ? (int) $r['orders'] : 0;
			$net     += isset( $r['net'] ) ? (float) $r['net'] : 0.0;
			$gross   += isset( $r['gross'] ) ? (float) $r['gross'] : 0.0;
			$refunds += isset( $r['refunds'] ) ? (float) $r['refunds'] : 0.0;
			$items   += isset( $r['items'] ) ? (int) $r['items'] : 0;
		}
		return array(
			'orders'  => $orders,
			'net'     => round( $net, 2 ),
			'gross'   => round( $gross, 2 ),
			'refunds' => round( $refunds, 2 ),
			'items'   => $items,
			'aov'     => self::woo_aov( $orders, $net ),
		);
	}

	/**
	 * Rank product/category rows by a numeric key; cap length. Strips PII-ish keys.
	 *
	 * @param array  $rows
	 * @param string $sort_key e.g. qty|net
	 * @param bool   $desc     True = top sellers; false = low sellers.
	 * @param int    $cap
	 * @return array
	 */
	public static function woo_rank_list( $rows, $sort_key = 'qty', $desc = true, $cap = 10 ) {
		$rows = is_array( $rows ) ? $rows : array();
		$sort_key = (string) $sort_key;
		$cap      = max( 1, (int) $cap );
		$out      = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$clean = self::woo_scrub_row( $r );
			if ( empty( $clean ) ) {
				continue;
			}
			$out[] = $clean;
		}
		usort(
			$out,
			static function ( $a, $b ) use ( $sort_key, $desc ) {
				$av = isset( $a[ $sort_key ] ) ? (float) $a[ $sort_key ] : 0.0;
				$bv = isset( $b[ $sort_key ] ) ? (float) $b[ $sort_key ] : 0.0;
				if ( $av === $bv ) {
					$an = isset( $a['net'] ) ? (float) $a['net'] : 0.0;
					$bn = isset( $b['net'] ) ? (float) $b['net'] : 0.0;
					return $desc ? ( $bn <=> $an ) : ( $an <=> $bn );
				}
				return $desc ? ( $bv <=> $av ) : ( $av <=> $bv );
			}
		);
		return array_slice( $out, 0, $cap );
	}

	/**
	 * Cap shipping-country rollup (code, orders, net). No PII.
	 *
	 * @param array $rows
	 * @param int   $cap
	 * @return array
	 */
	public static function woo_countries_cap( $rows, $cap = 10 ) {
		$rows = is_array( $rows ) ? $rows : array();
		$cap  = max( 1, (int) $cap );
		$out  = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$code = isset( $r['country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $r['country'] ) ) : '';
			if ( strlen( $code ) < 2 ) {
				$code = isset( $r['code'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $r['code'] ) ) : '';
			}
			if ( strlen( $code ) < 2 || strlen( $code ) > 3 ) {
				continue;
			}
			$out[] = array(
				'country' => substr( $code, 0, 3 ),
				'orders'  => isset( $r['orders'] ) ? (int) $r['orders'] : 0,
				'net'     => isset( $r['net'] ) ? round( (float) $r['net'], 2 ) : 0.0,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				if ( $a['orders'] !== $b['orders'] ) {
					return $b['orders'] <=> $a['orders'];
				}
				return $b['net'] <=> $a['net'];
			}
		);
		return array_slice( $out, 0, $cap );
	}

	/**
	 * Relative gap between Woo paid orders and GA4 purchase event counts.
	 * Null when either side missing or both zero (nothing to compare).
	 *
	 * @param int|null $woo_orders
	 * @param int|null $ga4_purchases
	 * @return float|null 0..1+ relative gap vs the larger side.
	 */
	public static function woo_ga4_orders_gap( $woo_orders, $ga4_purchases ) {
		if ( null === $woo_orders || null === $ga4_purchases ) {
			return null;
		}
		$w = (int) $woo_orders;
		$g = (int) $ga4_purchases;
		if ( $w < 0 || $g < 0 ) {
			return null;
		}
		$max = max( $w, $g );
		if ( $max < 1 ) {
			return null;
		}
		return abs( $w - $g ) / (float) $max;
	}

	/**
	 * Keep only safe merchandising fields (no email/phone/address/name of customers).
	 *
	 * @param array $r
	 * @return array
	 */
	public static function woo_scrub_row( $r ) {
		$r = is_array( $r ) ? $r : array();
		$deny = array(
			'email', 'billing_email', 'customer_email', 'phone', 'billing_phone',
			'address', 'billing_address', 'shipping_address', 'first_name', 'last_name',
			'billing_first_name', 'billing_last_name', 'customer_id', 'customer_ip', 'ip',
		);
		foreach ( $deny as $k ) {
			unset( $r[ $k ] );
		}
		$out = array();
		foreach ( array( 'id', 'product_id', 'category_id', 'name', 'title', 'path', 'qty', 'quantity', 'net', 'orders', 'items', 'country', 'code' ) as $k ) {
			if ( array_key_exists( $k, $r ) ) {
				$out[ $k ] = $r[ $k ];
			}
		}
		if ( isset( $out['quantity'] ) && ! isset( $out['qty'] ) ) {
			$out['qty'] = (int) $out['quantity'];
			unset( $out['quantity'] );
		}
		if ( isset( $out['title'] ) && ! isset( $out['name'] ) ) {
			$out['name'] = (string) $out['title'];
			unset( $out['title'] );
		}
		if ( isset( $out['product_id'] ) && ! isset( $out['id'] ) ) {
			$out['id'] = (int) $out['product_id'];
		}
		if ( isset( $out['id'] ) ) {
			$out['id'] = (int) $out['id'];
		}
		if ( isset( $out['qty'] ) ) {
			$out['qty'] = (int) $out['qty'];
		}
		if ( isset( $out['net'] ) ) {
			$out['net'] = round( (float) $out['net'], 2 );
		}
		if ( isset( $out['name'] ) ) {
			$out['name'] = substr( (string) $out['name'], 0, 200 );
		}
		if ( isset( $out['path'] ) ) {
			$out['path'] = substr( (string) $out['path'], 0, 300 );
		}
		return $out;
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
		$out     = array();
		foreach ( $sources as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$src = '';
			// Match ai_row_source_key (never treat metric key `s` as a host).
			foreach ( array( 'source', 'sessionSource', 'host', 'src' ) as $k ) {
				if ( ! empty( $r[ $k ] ) && ! is_numeric( $r[ $k ] ) ) {
					$src = strtolower( (string) $r[ $k ] );
					break;
				}
			}
			$medium = '';
			foreach ( array( 'medium', 'sessionMedium', 'med' ) as $mk ) {
				if ( ! empty( $r[ $mk ] ) && ! is_numeric( $r[ $mk ] ) ) {
					$medium = strtolower( (string) $r[ $mk ] );
					break;
				}
			}
			if ( self::is_ai_referral( $src, $medium ) ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/**
	 * Roll up filtered AI source rows for L28 vs P28 (sessions / engaged / key events + prior).
	 * Expects associative rows already passed through filter_ai_sources (keys preserved).
	 *
	 * @param array $l28_rows Current window rows.
	 * @param array $p28_rows Prior window rows.
	 * @return array{totals:array,sources:array}
	 */
	public static function ai_traffic_rollup( $l28_rows, $p28_rows ) {
		$l28_rows = is_array( $l28_rows ) ? $l28_rows : array();
		$p28_rows = is_array( $p28_rows ) ? $p28_rows : array();
		$prior    = array();
		foreach ( $p28_rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$k = self::ai_row_source_key( $r );
			if ( '' === $k ) {
				continue;
			}
			$prior[ $k ] = $r;
		}
		$sources = array();
		$tot_s   = 0;
		$tot_e   = 0;
		$tot_k   = 0;
		$tot_ps  = 0;
		$has_prv = false;
		foreach ( $l28_rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$k = self::ai_row_source_key( $r );
			if ( '' === $k ) {
				continue;
			}
			$sess = isset( $r['sessions'] ) ? (int) $r['sessions'] : ( isset( $r['s'] ) && is_numeric( $r['s'] ) ? (int) $r['s'] : 0 );
			$eng  = isset( $r['engaged'] ) ? (int) $r['engaged'] : ( isset( $r['e'] ) ? (int) $r['e'] : 0 );
			$ke   = isset( $r['key_events'] ) ? (int) $r['key_events'] : ( isset( $r['k'] ) ? (int) $r['k'] : 0 );
			$prv  = null;
			if ( isset( $prior[ $k ] ) ) {
				$pr    = $prior[ $k ];
				$prv   = isset( $pr['sessions'] ) ? (int) $pr['sessions'] : ( isset( $pr['s'] ) && is_numeric( $pr['s'] ) ? (int) $pr['s'] : 0 );
				$has_prv = true;
				$tot_ps += $prv;
			}
			$name = '';
			foreach ( array( 'source', 'sessionSource', 'host', 'src' ) as $hk ) {
				if ( ! empty( $r[ $hk ] ) && ! is_numeric( $r[ $hk ] ) ) {
					$name = (string) $r[ $hk ];
					break;
				}
			}
			$sources[] = array(
				'source'     => $name,
				'medium'     => isset( $r['medium'] ) ? (string) $r['medium'] : ( isset( $r['med'] ) ? (string) $r['med'] : '' ),
				'sessions'   => $sess,
				'engaged'    => $eng,
				'key_events' => $ke,
				'prior'      => $prv,
			);
			$tot_s += $sess;
			$tot_e += $eng;
			$tot_k += $ke;
		}
		usort(
			$sources,
			function ( $a, $b ) {
				return (int) $b['sessions'] - (int) $a['sessions'];
			}
		);
		return array(
			'totals'  => array(
				'sessions'       => $tot_s,
				'engaged'        => $tot_e,
				'key_events'     => $tot_k,
				'prior_sessions' => $has_prv ? $tot_ps : null,
			),
			'sources' => $sources,
		);
	}

	/**
	 * Lowercase host key for AI rollup matching.
	 *
	 * @param array $r Row.
	 * @return string
	 */
	/**
	 * Stable source key for AI row dedupe / rollup.
	 *
	 * @param array $r Source row.
	 * @return string Lowercased host/source or empty.
	 */
	public static function ai_row_source_key( $r ) {
		if ( ! is_array( $r ) ) {
			return '';
		}
		foreach ( array( 'source', 'sessionSource', 'host', 'src' ) as $k ) {
			if ( ! empty( $r[ $k ] ) && ! is_numeric( $r[ $k ] ) ) {
				return strtolower( (string) $r[ $k ] );
			}
		}
		return '';
	}

	/**
	 * Build entry / next-hop / abandon lists from GA4 pageReferrer×pagePath rows.
	 * Raw row: [ referrer, pagePath, sessions, engaged?, keyEvents? ].
	 *
	 * @param array $edges GA rows.
	 * @param array $opts  Optional caps: entry_cap, hop_cap, abandon_cap.
	 * @return array{entries:array,hops:array,next_hops:array,abandon:array,top_entry:string}
	 */
	public static function path_graph( $edges, $opts = array() ) {
		$edges       = is_array( $edges ) ? $edges : array();
		$opts        = is_array( $opts ) ? $opts : array();
		$entry_cap   = isset( $opts['entry_cap'] ) ? max( 1, (int) $opts['entry_cap'] ) : 10;
		$hop_cap     = isset( $opts['hop_cap'] ) ? max( 1, (int) $opts['hop_cap'] ) : 15;
		$abandon_cap = isset( $opts['abandon_cap'] ) ? max( 1, (int) $opts['abandon_cap'] ) : 10;

		$entries_sess = array();
		$out_sess     = array();
		$in_sess      = array();
		$hops_agg     = array();

		foreach ( $edges as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$ref  = self::path_norm( isset( $r[0] ) ? $r[0] : '' );
			$path = self::path_norm( isset( $r[1] ) ? $r[1] : '' );
			$sess = isset( $r[2] ) ? (int) $r[2] : 0;
			if ( $sess < 1 || '' === $path || self::path_is_entry_marker( $path ) ) {
				continue;
			}
			if ( self::path_is_entry_referrer( $ref ) ) {
				$entries_sess[ $path ] = ( isset( $entries_sess[ $path ] ) ? $entries_sess[ $path ] : 0 ) + $sess;
				$in_sess[ $path ]      = ( isset( $in_sess[ $path ] ) ? $in_sess[ $path ] : 0 ) + $sess;
				continue;
			}
			if ( 0 === strpos( $ref, 'ext:' ) ) {
				$entries_sess[ $path ] = ( isset( $entries_sess[ $path ] ) ? $entries_sess[ $path ] : 0 ) + $sess;
				$in_sess[ $path ]      = ( isset( $in_sess[ $path ] ) ? $in_sess[ $path ] : 0 ) + $sess;
				continue;
			}
			$hk = $ref . "\0" . $path;
			if ( ! isset( $hops_agg[ $hk ] ) ) {
				$hops_agg[ $hk ] = array( 'from' => $ref, 'to' => $path, 'sessions' => 0 );
			}
			$hops_agg[ $hk ]['sessions'] += $sess;
			$out_sess[ $ref ]             = ( isset( $out_sess[ $ref ] ) ? $out_sess[ $ref ] : 0 ) + $sess;
			$in_sess[ $path ]             = ( isset( $in_sess[ $path ] ) ? $in_sess[ $path ] : 0 ) + $sess;
		}

		arsort( $entries_sess );
		$entries = array();
		$i       = 0;
		foreach ( $entries_sess as $p => $s ) {
			if ( $i >= $entry_cap ) {
				break;
			}
			$entries[] = array( 'page' => $p, 'sessions' => (int) $s );
			$i++;
		}

		$hops = array_values( $hops_agg );
		usort(
			$hops,
			function ( $a, $b ) {
				return (int) $b['sessions'] - (int) $a['sessions'];
			}
		);
		$hops = array_slice( $hops, 0, $hop_cap );

		$top_entry = isset( $entries[0]['page'] ) ? $entries[0]['page'] : '';
		$next_hops = array();
		if ( $top_entry ) {
			foreach ( $hops_agg as $h ) {
				if ( $h['from'] === $top_entry ) {
					$next_hops[] = $h;
				}
			}
			usort(
				$next_hops,
				function ( $a, $b ) {
					return (int) $b['sessions'] - (int) $a['sessions'];
				}
			);
			$next_hops = array_slice( $next_hops, 0, min( 8, $hop_cap ) );
		}

		$abandon = array();
		foreach ( $in_sess as $p => $ins ) {
			$outs = isset( $out_sess[ $p ] ) ? (int) $out_sess[ $p ] : 0;
			if ( $ins < 5 ) {
				continue;
			}
			$ratio = $outs / max( 1, $ins );
			if ( $ratio > 0.35 ) {
				continue;
			}
			$abandon[] = array(
				'page'     => $p,
				'sessions' => (int) $ins,
				'out'      => $outs,
				'ratio'    => round( $ratio, 3 ),
			);
		}
		usort(
			$abandon,
			function ( $a, $b ) {
				return (int) $b['sessions'] - (int) $a['sessions'];
			}
		);
		$abandon = array_slice( $abandon, 0, $abandon_cap );

		return array(
			'entries'   => $entries,
			'hops'      => $hops,
			'next_hops' => $next_hops,
			'abandon'   => $abandon,
			'top_entry' => $top_entry,
		);
	}

	/**
	 * Pages with strongest flow toward target money/contact paths.
	 *
	 * @param array $edges   Raw path edge rows.
	 * @param array $targets Path list (normalized ok).
	 * @param array $opts    Cap.
	 * @return array<int,array{page:string,sessions:int,to_target:int}>
	 */
	public static function conversion_proximity( $edges, $targets, $opts = array() ) {
		$edges   = is_array( $edges ) ? $edges : array();
		$targets = is_array( $targets ) ? $targets : array();
		$opts    = is_array( $opts ) ? $opts : array();
		$cap     = isset( $opts['cap'] ) ? max( 1, (int) $opts['cap'] ) : 20;
		$tset    = array();
		foreach ( $targets as $t ) {
			$n = self::path_norm( $t );
			if ( '' !== $n && ! self::path_is_entry_marker( $n ) && 0 !== strpos( $n, 'ext:' ) ) {
				$tset[ $n ] = 1;
			}
		}
		if ( ! $tset ) {
			return array();
		}
		$score = array();
		foreach ( $edges as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$ref  = self::path_norm( isset( $r[0] ) ? $r[0] : '' );
			$path = self::path_norm( isset( $r[1] ) ? $r[1] : '' );
			$sess = isset( $r[2] ) ? (int) $r[2] : 0;
			if ( $sess < 1 || self::path_is_entry_referrer( $ref ) || 0 === strpos( $ref, 'ext:' ) ) {
				continue;
			}
			if ( ! isset( $tset[ $path ] ) ) {
				continue;
			}
			if ( isset( $tset[ $ref ] ) ) {
				continue;
			}
			if ( ! isset( $score[ $ref ] ) ) {
				$score[ $ref ] = array( 'page' => $ref, 'sessions' => 0, 'to_target' => 0 );
			}
			$score[ $ref ]['sessions']  += $sess;
			$score[ $ref ]['to_target'] += $sess;
		}
		$list = array_values( $score );
		usort(
			$list,
			function ( $a, $b ) {
				return (int) $b['to_target'] - (int) $a['to_target'];
			}
		);
		return array_slice( $list, 0, $cap );
	}

	/**
	 * Fallback proximity: pages that fire outcome events (no path edges needed).
	 *
	 * @param array $lead_rows [ eventName, pagePath, date?, count ].
	 * @param array $opts      Cap + optional exclude_paths path set.
	 * @return array<int,array{page:string,sessions:int,to_target:int}>
	 */
	public static function conversion_pages_from_events( $lead_rows, $opts = array() ) {
		$lead_rows = is_array( $lead_rows ) ? $lead_rows : array();
		$opts      = is_array( $opts ) ? $opts : array();
		$cap       = isset( $opts['cap'] ) ? max( 1, (int) $opts['cap'] ) : 20;
		$exclude   = array();
		// Key must not be bare "exclude" (Plugin Check VIP PostNotIn false positive on call sites).
		$skip_list = array();
		if ( ! empty( $opts['exclude_paths'] ) && is_array( $opts['exclude_paths'] ) ) {
			$skip_list = $opts['exclude_paths'];
		} elseif ( ! empty( $opts['exclude'] ) && is_array( $opts['exclude'] ) ) {
			$skip_list = $opts['exclude'];
		}
		foreach ( $skip_list as $p ) {
			$n = self::path_norm( $p );
			if ( '' !== $n ) {
				$exclude[ $n ] = 1;
			}
		}
		$agg = array();
		foreach ( $lead_rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$path = self::path_norm( isset( $r[1] ) ? $r[1] : '' );
			// Prefer [ev, path, date, count]; legacy [ev, path, count].
			if ( isset( $r[3] ) ) {
				$n = (int) $r[3];
			} elseif ( isset( $r[2] ) && preg_match( '/^\d{8}$|^\d{4}-\d{2}-\d{2}$/', (string) $r[2] ) ) {
				continue;
			} else {
				$n = isset( $r[2] ) ? (int) $r[2] : 0;
			}
			if ( $n < 1 || '' === $path || isset( $exclude[ $path ] ) ) {
				continue;
			}
			if ( ! isset( $agg[ $path ] ) ) {
				$agg[ $path ] = array( 'page' => $path, 'sessions' => 0, 'to_target' => 0 );
			}
			$agg[ $path ]['sessions']  += $n;
			$agg[ $path ]['to_target'] += $n;
		}
		$list = array_values( $agg );
		usort(
			$list,
			function ( $a, $b ) {
				return (int) $b['to_target'] - (int) $a['to_target'];
			}
		);
		return array_slice( $list, 0, $cap );
	}

	/**
	 * Normalize a referrer or page path for graph math (pure; no WP).
	 *
	 * @param mixed $p Raw dimension.
	 * @return string
	 */
	public static function path_norm( $p ) {
		$p = strtolower( trim( (string) $p ) );
		if ( '' === $p ) {
			return '';
		}
		if ( self::path_is_entry_marker( $p ) ) {
			return '(not set)';
		}
		$p = explode( '?', $p, 2 )[0];
		if ( preg_match( '#^https?://[^/]+(/.*)?$#', $p, $m ) ) {
			$path = isset( $m[1] ) && '' !== $m[1] ? $m[1] : '/';
			return $path;
		}
		if ( 0 === strpos( $p, '/' ) ) {
			return $p;
		}
		return 'ext:' . $p;
	}

	/**
	 * @param string $ref Normalized referrer.
	 * @return bool
	 */
	public static function path_is_entry_referrer( $ref ) {
		$ref = (string) $ref;
		return '' === $ref || self::path_is_entry_marker( $ref );
	}

	/**
	 * @param string $p Normalized value.
	 * @return bool
	 */
	public static function path_is_entry_marker( $p ) {
		$p = strtolower( trim( (string) $p ) );
		return '' === $p || '(not set)' === $p || '(entrance)' === $p || '(direct)' === $p;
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
