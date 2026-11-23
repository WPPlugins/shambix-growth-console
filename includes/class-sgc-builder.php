<?php
/** Builds the dashboard DATA object from the raw pulls (port of generate_dashboard.py). */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Builder {
	private $rx = array();
	private $page2hub = array();
	/** @var bool Product money paths (shop or Woo catalog): Woo URLs count as service even when unmapped. */
	private $is_shop = false;
	/** @var bool True shop with cart: purchase KPIs. False for services, content and catalog-mode. */
	private $is_purchase = false;
	/** @var bool Blog / editorial: topics are the money hubs; goals are reach, engagement and signups. */
	private $is_content = false;

	private static function iso_week( $ds ) {
		return ( new DateTimeImmutable( $ds ) )->format( 'o-\WW' );
	}

	/**
	 * Normalize GA4 isoYearIsoWeek (202438 / 2024W38) to Builder week key (2024-W38).
	 *
	 * @param mixed $raw
	 * @return string Empty when unrecognised.
	 */
	private static function ga4_week_key( $raw ) {
		$s = strtoupper( preg_replace( '/\s+/', '', (string) $raw ) );
		if ( preg_match( '/^(\d{4})-?W(\d{1,2})$/', $s, $m ) ) {
			return $m[1] . '-W' . str_pad( $m[2], 2, '0', STR_PAD_LEFT );
		}
		if ( preg_match( '/^(\d{4})(\d{2})$/', $s, $m ) ) {
			return $m[1] . '-W' . $m[2];
		}
		return '';
	}

	/** Monday (Y-m-d) of the ISO week that contains $ds. */
	private static function iso_week_monday( $ds ) {
		$d   = new DateTimeImmutable( (string) $ds );
		$dow = (int) $d->format( 'N' ); // 1=Mon … 7=Sun
		return $d->modify( '-' . ( $dow - 1 ) . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Prior-window CIP fields for dashboard arrows. Missing row → null (not 0).
	 *
	 * @param array|null $prev Slim GSC row with c/i/p, or null.
	 * @return array{pi: ?int, pc: ?int, pp: ?float}
	 */
	/**
	 * Internal site path key from a GA path edge dimension, or '' for entry/external/(not set).
	 *
	 * @param mixed $dim pageReferrer or pagePath.
	 * @return string path_key or empty.
	 */
	private static function edge_path_key( $dim ) {
		if ( ! class_exists( 'SHAMGRCO_Insights' ) ) {
			return '';
		}
		$n = SHAMGRCO_Insights::path_norm( $dim );
		if ( '' === $n || SHAMGRCO_Insights::path_is_entry_marker( $n ) || 0 === strpos( $n, 'ext:' ) ) {
			return '';
		}
		return SHAMGRCO_Collector::path_key( $n );
	}

	/**
	 * Drop edges that touch dead (unknown, non-hub, non-GSC-page) paths before path_graph / proximity.
	 *
	 * @param array                $edges       Raw path_edges rows.
	 * @param array<string,true>   $dead_lookup path_key => true.
	 * @return array
	 */
	private static function filter_edges_dead( $edges, $dead_lookup ) {
		if ( ! $dead_lookup || ! is_array( $edges ) ) {
			return is_array( $edges ) ? $edges : array();
		}
		$out = array();
		foreach ( $edges as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$to = self::edge_path_key( isset( $r[1] ) ? $r[1] : '' );
			if ( $to && isset( $dead_lookup[ $to ] ) ) {
				continue;
			}
			$from = self::edge_path_key( isset( $r[0] ) ? $r[0] : '' );
			if ( $from && isset( $dead_lookup[ $from ] ) ) {
				continue;
			}
			$out[] = $r;
		}
		return $out;
	}

	private static function prior_row( $prev ) {
		if ( ! is_array( $prev ) ) {
			return array( 'pi' => null, 'pc' => null, 'pp' => null );
		}
		return array(
			'pi' => array_key_exists( 'i', $prev ) ? (int) $prev['i'] : null,
			'pc' => array_key_exists( 'c', $prev ) ? (int) $prev['c'] : null,
			'pp' => array_key_exists( 'p', $prev ) ? (float) $prev['p'] : null,
		);
	}

	/**
	 * Flatten serp_watch cache into dashboard rows (query, own_rank, domains).
	 *
	 * @return array<int,array{query:string,own_rank:?int,domains:array}>
	 */
	private static function serp_for_dashboard() {
		$watch = SHAMGRCO_Store::get( 'serp_watch', array() );
		if ( ! is_array( $watch ) || empty( $watch['rows'] ) || ! is_array( $watch['rows'] ) ) {
			return array();
		}
		$out = array();
		foreach ( $watch['rows'] as $r ) {
			if ( ! is_array( $r ) || empty( $r['query'] ) ) {
				continue;
			}
			$out[] = array(
				'query'    => (string) $r['query'],
				'own_rank' => array_key_exists( 'own_rank', $r ) ? $r['own_rank'] : null,
				'domains'  => isset( $r['domains'] ) && is_array( $r['domains'] ) ? array_values( $r['domains'] ) : array(),
			);
		}
		return $out;
	}

	public function qclass( $q ) {
		if ( preg_match( $this->rx['brand'], $q ) ) {
			return 'brand';
		}
		if ( preg_match( $this->rx['hobby'], $q ) ) {
			return 'hobby';
		}
		// Blog / editorial: every non-brand, non-off-topic query is on-topic discovery (no buyer regex needed).
		if ( $this->is_content || preg_match( $this->rx['buyer'], $q ) ) {
			return 'buyer';
		}
		return 'other';
	}

	/**
	 * Woo / shop money URL heuristic (product categories, PDPs, shop base).
	 * Common localized bases (EN/IT/DE/FR/ES/NL). Prefer hub paths as SoT when mapped.
	 *
	 * @param string $pk path_key-normalized path
	 * @return bool
	 */
	public static function is_shop_money_path( $pk ) {
		$pk = (string) $pk;
		if ( '' === $pk || '/' === $pk ) {
			return false;
		}
		foreach ( array(
			'/product-category/',
			'/categoria-prodotto/',
			'/produkt-kategorie/',
			'/categorie-produit/',
			'/categoria-producto/',
			'/productcategorie/',
		) as $seg ) {
			if ( false !== strpos( $pk, $seg ) ) {
				return true;
			}
		}
		foreach ( array( '/product/', '/prodotto/', '/produkt/', '/produit/', '/producto/' ) as $prefix ) {
			if ( 0 === strpos( $pk, $prefix ) ) {
				return true;
			}
		}
		foreach ( array( '/shop/', '/negozio/', '/boutique/', '/tienda/', '/winkel/' ) as $base ) {
			if ( $pk === $base || 0 === strpos( $pk, $base ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hub key for a page path (path_key exact, then longest non-root prefix).
	 *
	 * @param string $page
	 * @return string Empty when unmapped.
	 */
	public function hub_for( $page ) {
		$pk = SHAMGRCO_Collector::path_key( $page );
		if ( isset( $this->page2hub[ $pk ] ) ) {
			return $this->page2hub[ $pk ];
		}
		$best     = '';
		$best_len = 0;
		foreach ( $this->page2hub as $hub_path => $hub_key ) {
			if ( '/' === $hub_path ) {
				continue;
			}
			$len = strlen( $hub_path );
			if ( $len <= $best_len ) {
				continue;
			}
			if ( 0 === strpos( $pk, $hub_path ) ) {
				$best     = $hub_key;
				$best_len = $len;
			}
		}
		return $best;
	}

	public function pclass( $p ) {
		$hub = $this->hub_for( $p );
		if ( $hub ) {
			return 'home' !== $hub ? 'service' : 'home';
		}
		$pk = SHAMGRCO_Collector::path_key( $p );
		// Any /{lang}/blog|category/ (2-letter prefix) or unprefixed /blog|/category/.
		if ( preg_match( '~^/(?:[a-z]{2}/)?(?:category|blog)/~', $pk ) ) {
			return 'archive';
		}
		if ( $this->is_shop && self::is_shop_money_path( $pk ) ) {
			return 'service';
		}
		return 'blog';
	}

	private static function num( $x ) {
		return is_numeric( $x ) ? (float) $x : 0.0;
	}

	/**
	 * Site-level GA4 purchaseRevenue total from a totals report (no dimensions → one metric cell).
	 *
	 * @param array|null $rows
	 * @return float|null
	 */
	private static function ga4_revenue_total( $rows ) {
		if ( ! is_array( $rows ) || ! $rows ) {
			return null;
		}
		$row = reset( $rows );
		if ( ! is_array( $row ) ) {
			return null;
		}
		// No dims: [purchaseRevenue]. With date dim: last cell is metric.
		$idx = count( $row ) - 1;
		if ( $idx < 0 || ! isset( $row[ $idx ] ) ) {
			return null;
		}
		return round( self::num( $row[ $idx ] ), 2 );
	}

	/**
	 * Count matching GA4 events from rows [eventName, eventCount, ...].
	 * Pass $present=true when the report key exists (empty list = 0).
	 * Exact event-name match (Settings outcomes / seeds).
	 *
	 * @param array $rows
	 * @param bool  $present
	 * @param array $needles Exact event names.
	 * @return array{n:int|null,has:bool}
	 */
	private static function events_count( $rows, $present, $needles ) {
		if ( ! $present ) {
			return array( 'n' => null, 'has' => false );
		}
		$n = 0;
		foreach ( (array) $rows as $r ) {
			if ( ! is_array( $r ) || empty( $r[0] ) ) {
				continue;
			}
			if ( self::event_name_matches( $r[0], $needles ) ) {
				$n += (int) self::num( isset( $r[1] ) ? $r[1] : 0 );
			}
		}
		return array( 'n' => $n, 'has' => true );
	}

	/**
	 * Exact event name membership (Plan_Util sanitize + in_list).
	 *
	 * @param string $name
	 * @param array  $needles
	 * @return bool
	 */
	private static function event_name_matches( $name, $needles ) {
		if ( class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			return SHAMGRCO_Plan_Util::ga4_event_name_in_list( $name, $needles );
		}
		$n = strtolower( (string) $name );
		foreach ( (array) $needles as $x ) {
			if ( $n === strtolower( (string) $x ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lowercase eventName => total count from GA rows [eventName, eventCount, ...].
	 *
	 * @param array $rows
	 * @return array<string,int>
	 */
	private static function ga_event_count_map( $rows ) {
		$map = array();
		foreach ( (array) $rows as $r ) {
			if ( ! is_array( $r ) || empty( $r[0] ) ) {
				continue;
			}
			// Match Plan_Util::sanitize_kpi_event_names charset so exclusion filters align.
			$name = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $r[0] ) );
			if ( '' === $name ) {
				continue;
			}
			$map[ $name ] = ( isset( $map[ $name ] ) ? (int) $map[ $name ] : 0 ) + (int) self::num( isset( $r[1] ) ? $r[1] : 0 );
		}
		return $map;
	}

	/**
	 * Lead/purchase GA4 rows with page + date for KPI exclusion detail matching.
	 *
	 * @param array $rows     Raw GA rows.
	 * @param array $needles  Outcome event needles.
	 * @return array<int,array<int,mixed>>
	 */
	private static function filter_lead_event_detail( $rows, $needles ) {
		$out = array();
		foreach ( (array) $rows as $r ) {
			if ( ! is_array( $r ) || count( $r ) < 4 ) {
				continue;
			}
			if ( ! self::event_name_matches( isset( $r[0] ) ? $r[0] : '', $needles ) ) {
				continue;
			}
			$out[] = $r;
		}
		return $out;
	}

	/**
	 * Paths that need WP live status (AI digest + dead-path checks).
	 * Intentionally NOT every GSC URL: resolving tens of thousands OOMs shared hosts.
	 *
	 * @param array|null               $D         kpi_data (loaded if null).
	 * @param array|null               $AUD       site_audit (loaded if null).
	 * @param array<string,bool>|null  $gsc_keys  path_key → true for GSC pages (built if null).
	 * @param array<string,string>|null $page2hub hub map for skip (optional).
	 * @return string[]
	 */
	public static function collect_status_paths( $D = null, $AUD = null, $gsc_keys = null, $page2hub = null ) {
		if ( ! is_array( $D ) ) {
			$D = SHAMGRCO_Store::get( 'kpi_data', array() );
		}
		if ( ! is_array( $AUD ) ) {
			$AUD = SHAMGRCO_Store::get( 'site_audit', array() );
		}
		$set = array( '/' => true );

		$HUBS = isset( $D['hubs'] ) && is_array( $D['hubs'] ) ? $D['hubs'] : array();
		if ( ! is_array( $page2hub ) ) {
			$page2hub = array();
		}
		foreach ( $HUBS as $hid => $h ) {
			if ( ! is_array( $h ) || ! class_exists( 'SHAMGRCO_Profiles' ) ) {
				continue;
			}
			foreach ( SHAMGRCO_Profiles::hub_paths( $h, true ) as $u ) {
				if ( ! $u ) {
					continue;
				}
				$pk = SHAMGRCO_Collector::path_key( $u );
				$set[ $pk ] = true;
				// Same skip set Jobs + inline build use for dead-path candidates.
				if ( ! isset( $page2hub[ $pk ] ) ) {
					$page2hub[ $pk ] = (string) $hid;
				}
			}
		}

		foreach ( isset( $AUD['pages'] ) ? $AUD['pages'] : array() as $x ) {
			if ( ! empty( $x['page'] ) ) {
				$set[ SHAMGRCO_Collector::path_key( $x['page'] ) ] = true;
			}
		}

		if ( ! is_array( $gsc_keys ) ) {
			$gsc_keys = array();
			$ranked   = array();
			foreach ( isset( $D['gsc_pages_l90'] ) ? $D['gsc_pages_l90'] : array() as $r ) {
				if ( ! is_array( $r ) || empty( $r['page'] ) ) {
					continue;
				}
				$pk = SHAMGRCO_Collector::path_key( $r['page'] );
				$gsc_keys[ $pk ] = true;
				$ranked[]        = array( $pk, isset( $r['i'] ) ? (int) $r['i'] : 0 );
			}
			usort(
				$ranked,
				static function ( $a, $b ) {
					return $b[1] <=> $a[1];
				}
			);
			foreach ( array_slice( $ranked, 0, 400 ) as $row ) {
				$set[ $row[0] ] = true;
			}
		} else {
			// Caller usually passes page_idx already sorted by impressions.
			$n = 0;
			foreach ( $gsc_keys as $pk => $_ ) {
				$set[ (string) $pk ] = true;
				if ( ++$n >= 400 ) {
					break;
				}
			}
		}

		$ga = isset( $D['ga4'] ) && is_array( $D['ga4'] ) ? $D['ga4'] : array();
		$path_edges_raw = ( empty( $ga['path_edges_l28_error'] ) && ! empty( $ga['path_edges_l28'] ) && is_array( $ga['path_edges_l28'] ) )
			? $ga['path_edges_l28']
			: array();
		foreach ( $path_edges_raw as $er ) {
			if ( ! is_array( $er ) ) {
				continue;
			}
			foreach ( array( 0, 1 ) as $i ) {
				$pk = self::edge_path_key( isset( $er[ $i ] ) ? $er[ $i ] : '' );
				if ( ! $pk || '/' === $pk ) {
					continue;
				}
				// Dead-path candidates: not a known GSC page and not a hub URL.
				if ( isset( $gsc_keys[ $pk ] ) || isset( $page2hub[ $pk ] ) ) {
					continue;
				}
				$set[ $pk ] = true;
			}
		}

		foreach ( isset( $ga['landing'] ) && is_array( $ga['landing'] ) ? array_slice( $ga['landing'], 0, 40 ) : array() as $row ) {
			if ( is_array( $row ) && ! empty( $row[0] ) ) {
				$set[ SHAMGRCO_Collector::path_key( explode( '?', (string) $row[0] )[0] ) ] = true;
			}
		}

		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$ai = SHAMGRCO_Profiles::get_ai_report();
			if ( is_array( $ai ) && ! empty( $ai['plan'] ) && is_array( $ai['plan'] ) ) {
				foreach ( $ai['plan'] as $task ) {
					if ( is_array( $task ) && ! empty( $task['page'] ) ) {
						$set[ SHAMGRCO_Collector::path_key( $task['page'] ) ] = true;
					}
				}
			}
		}

		return array_keys( $set );
	}

	/**
	 * @param array|null $path_status_pre Precomputed path_status from chunked job step (null = resolve inline).
	 * @return array|WP_Error
	 */
	public function build( $path_status_pre = null ) {
		$D = SHAMGRCO_Store::get( 'kpi_data' );
		if ( ! $D || empty( $D['gsc_daily'] ) ) {
			return new WP_Error( 'shamgrco_nodata', 'No Search Console data yet: run a refresh first.' );
		}
		$KW  = SHAMGRCO_Store::get( 'kw_research', array() );
		$AUD = SHAMGRCO_Store::get( 'site_audit', array() );
		foreach ( array( 'brand', 'hobby', 'buyer' ) as $k ) {
			$this->rx[ $k ] = SHAMGRCO_Settings::rx( $k );
		}
		$site_kind        = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::site_kind() : 'services';
		$catalog_mode     = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::catalog_mode() : false;
		$this->is_shop    = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::is_product_site() : ( 'shop' === $site_kind );
		$this->is_purchase = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::is_purchase_site() : ( 'shop' === $site_kind );
		$this->is_content  = 'content' === $site_kind;
		$HUBS = $D['hubs'];
		foreach ( $HUBS as $k => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			foreach ( SHAMGRCO_Profiles::hub_paths( $h, true ) as $u ) {
				$this->page2hub[ SHAMGRCO_Collector::path_key( $u ) ] = $k;
			}
		}
		// Blog / editorial: posts filed under a topic hub (Collector::topic_paths) belong to that hub. Empty for other kinds.
		$topic_by_hub = array();
		foreach ( isset( $D['topic_paths'] ) && is_array( $D['topic_paths'] ) ? $D['topic_paths'] : array() as $tpk => $thub ) {
			$this->page2hub[ $tpk ]   = $thub;
			$topic_by_hub[ $thub ][]  = $tpk;
		}
		$today = SHAMGRCO_Collector::today();

		/* ---------------- time series (finalized GSC days only; skip incomplete / partial trailing buckets) */
		$daily = is_array( $D['gsc_daily'] ) ? $D['gsc_daily'] : array();
		// Cap at range ends (d(3) at pull) so older pulls that used dataState=all cannot dip charts.
		$final_end = null;
		if ( ! empty( $D['ranges']['last90'][1] ) ) {
			$final_end = (string) $D['ranges']['last90'][1];
		} elseif ( ! empty( $D['ranges']['last28'][1] ) ) {
			$final_end = (string) $D['ranges']['last28'][1];
		}
		if ( $final_end ) {
			$daily = array_values(
				array_filter(
					$daily,
					static function ( $r ) use ( $final_end ) {
						return is_array( $r ) && isset( $r['d'] ) && (string) $r['d'] <= $final_end;
					}
				)
			);
		}
		$wk = array();
		foreach ( $daily as $r ) {
			$k = self::iso_week( $r['d'] );
			if ( ! isset( $wk[ $k ] ) ) {
				$wk[ $k ] = array( 'w' => $k, 'start' => self::iso_week_monday( $r['d'] ), 'c' => 0, 'i' => 0, 'pw' => 0.0 );
			}
			$wk[ $k ]['c']  += $r['c'];
			$wk[ $k ]['i']  += $r['i'];
			$wk[ $k ]['pw'] += $r['p'] * $r['i'];
		}
		$weekly = array();
		foreach ( $wk as $v ) {
			$weekly[] = array( 'w' => $v['w'], 'start' => $v['start'], 'c' => $v['c'], 'i' => $v['i'], 'p' => $v['i'] ? round( $v['pw'] / $v['i'], 1 ) : null );
		}
		// Drop in-progress calendar weeks (fewer days → misleading chart dip).
		while ( $weekly ) {
			$last = $weekly[ count( $weekly ) - 1 ];
			$days_open = (int) $today->diff( new DateTimeImmutable( $last['start'], wp_timezone() ) )->days;
			if ( $days_open < 7 ) {
				array_pop( $weekly );
				continue;
			}
			break;
		}
		$monthly = array();
		foreach ( $daily as $r ) {
			$m = substr( $r['d'], 0, 7 );
			if ( ! isset( $monthly[ $m ] ) ) {
				$monthly[ $m ] = array( 'm' => $m, 'c' => 0, 'i' => 0 );
			}
			$monthly[ $m ]['c'] += $r['c'];
			$monthly[ $m ]['i'] += $r['i'];
		}
		$EVENTS = array();
		foreach ( SHAMGRCO_Settings::dated_lines( 'milestones' ) as $e ) {
			$EVENTS[] = array( 'd' => $e[0], 'label' => $e[1] );
		}
		usort( $EVENTS, function ( $a, $b ) { return strcmp( $a['d'], $b['d'] ); } );

		$svc_daily = isset( $D['gsc_svc_daily'] ) && is_array( $D['gsc_svc_daily'] ) ? $D['gsc_svc_daily'] : array();
		if ( $final_end ) {
			$svc_daily = array_values(
				array_filter(
					$svc_daily,
					static function ( $r ) use ( $final_end ) {
						return is_array( $r ) && isset( $r['d'] ) && (string) $r['d'] <= $final_end;
					}
				)
			);
		}
		$hub_week   = array();
		$weeks_axis = array();
		foreach ( $svc_daily as $r ) {
			$w = self::iso_week( $r['d'] );
			$hub_key = $this->hub_for( $r['page'] );
			$h = $hub_key ? $hub_key : '?';
			$hub_week[ $h ][ $w ] = ( isset( $hub_week[ $h ][ $w ] ) ? $hub_week[ $h ][ $w ] : 0 ) + $r['i'];
			$weeks_axis[ $w ] = true;
		}
		$weeks_axis = array_keys( $weeks_axis );
		sort( $weeks_axis );
		// Keep hub chart weeks aligned with complete weekly buckets only.
		$complete_weeks = array();
		foreach ( $weekly as $wr ) {
			if ( ! empty( $wr['w'] ) ) {
				$complete_weeks[ $wr['w'] ] = true;
			}
		}
		if ( $complete_weeks ) {
			$weeks_axis = array_values(
				array_filter(
					$weeks_axis,
					static function ( $w ) use ( $complete_weeks ) {
						return isset( $complete_weeks[ $w ] );
					}
				)
			);
		}
		$hub_series = array();
		foreach ( $HUBS as $h => $_ ) {
			$hub_series[ $h ] = array_map( function ( $w ) use ( $hub_week, $h ) { return isset( $hub_week[ $h ][ $w ] ) ? $hub_week[ $h ][ $w ] : 0; }, $weeks_axis );
		}
		$last_day = $daily ? $daily[ count( $daily ) - 1 ]['d'] : $D['generated'];
		$CHANGE   = SHAMGRCO_Settings::get( 'change_date' );
		if ( ! $CHANGE ) {
			$CHANGE = $EVENTS ? $EVENTS[ count( $EVENTS ) - 1 ]['d'] : $D['ranges']['last28'][0];
		}
		$avg_daily = function ( $rows, $a, $b ) use ( $daily ) {
			$days = array();
			foreach ( $daily as $r ) {
				if ( $r['d'] >= $a && $r['d'] <= $b ) {
					$days[ $r['d'] ] = 1;
				}
			}
			$n = max( 1, count( $days ) );
			$s = 0;
			foreach ( $rows as $r ) {
				if ( $r['d'] >= $a && $r['d'] <= $b ) {
					$s += $r['i'];
				}
			}
			return $s / $n;
		};
		$pre_a      = ( new DateTimeImmutable( $CHANGE ) )->modify( '-28 days' )->format( 'Y-m-d' );
		$change_cmp = array(
			'change'    => $CHANGE,
			'pre'       => round( $avg_daily( $svc_daily, $pre_a, $CHANGE ), 1 ),
			'post'      => round( $avg_daily( $svc_daily, $CHANGE, $last_day ), 1 ),
			'post_days' => max( 0, (int) round( ( strtotime( $last_day ) - strtotime( $CHANGE ) ) / DAY_IN_SECONDS ) ),
			'last_day'  => $last_day,
		);

		/* ---------------- queries */
		$enrich = function ( $rows ) {
			return array_map( function ( $r ) { $r['cls'] = $this->qclass( $r['q'] ); return $r; }, (array) $rows );
		};
		$Q90  = $enrich( isset( $D['gsc_queries_l90'] ) ? $D['gsc_queries_l90'] : array() );
		$Q28  = $enrich( isset( $D['gsc_queries_l28'] ) ? $D['gsc_queries_l28'] : array() );
		$QP28 = $enrich( isset( $D['gsc_queries_p28'] ) ? $D['gsc_queries_p28'] : array() );
		$QP90 = $enrich( isset( $D['gsc_queries_p90'] ) ? $D['gsc_queries_p90'] : array() );
		$sum_by = function ( $rows ) {
			$o = array();
			foreach ( array( 'buyer', 'other', 'hobby', 'brand' ) as $c ) {
				$o[ $c ] = array( 'c' => 0, 'i' => 0 );
			}
			foreach ( $rows as $r ) {
				$o[ $r['cls'] ]['c'] += $r['c'];
				$o[ $r['cls'] ]['i'] += $r['i'];
			}
			return $o;
		};
		$mix90  = $sum_by( $Q90 );
		$mix28  = $sum_by( $Q28 );
		$mixp28 = $sum_by( $QP28 );
		$pmap28 = array();
		foreach ( $QP28 as $r ) {
			$pmap28[ $r['q'] ] = $r;
		}
		$pmap90 = array();
		foreach ( $QP90 as $r ) {
			$pmap90[ $r['q'] ] = $r;
		}
		// Full segments for UI; blob movers = gainers only (digest movers_28d unchanged).
		$query_changes = class_exists( 'SHAMGRCO_Insights' )
			? SHAMGRCO_Insights::query_changes( $Q28, $QP28 )
			: array(
				'new'     => array(),
				'lost'    => array(),
				'gainers' => array(),
				'losers'  => array(),
			);
		$movers = isset( $query_changes['gainers'] ) ? $query_changes['gainers'] : array();
		$PQ        = isset( $D['gsc_page_query_l90'] ) ? $D['gsc_page_query_l90'] : array();
		$best_page = array();
		$pq_by_page = array();
		foreach ( $PQ as $r ) {
			if ( ! isset( $best_page[ $r['q'] ] ) || $r['i'] > $best_page[ $r['q'] ]['i'] ) {
				$best_page[ $r['q'] ] = $r;
			}
			$pq_by_page[ SHAMGRCO_Collector::path_key( $r['page'] ) ][] = $r;
		}
		$hub_pq_prior = array();
		foreach ( isset( $D['gsc_hub_page_query_p90'] ) ? $D['gsc_hub_page_query_p90'] : array() as $r ) {
			$hub_pq_prior[ SHAMGRCO_Collector::path_key( $r['page'] ) . "\0" . $r['q'] ] = $r;
		}
		$striking = array();
		foreach ( $Q90 as $r ) {
			// Floor ~15 impr (was 3): low-impr pos 4–30 noise should not drive "fast win" tasks.
			if ( 'buyer' !== $r['cls'] || $r['p'] < 3.5 || $r['p'] > 30 || $r['i'] < 15 ) {
				continue;
			}
			$bp         = isset( $best_page[ $r['q'] ] ) ? $best_page[ $r['q'] ] : array();
			$page       = isset( $bp['page'] ) ? $bp['page'] : '?';
			$page_key   = isset( $bp['page'] ) ? $bp['page'] : '';
			$pr         = self::prior_row( isset( $pmap90[ $r['q'] ] ) ? $pmap90[ $r['q'] ] : null );
			$striking[] = array(
				'q' => $r['q'], 'c' => $r['c'], 'i' => $r['i'], 'p' => $r['p'],
				'pi' => $pr['pi'], 'pc' => $pr['pc'], 'pp' => $pr['pp'],
				'page' => $page, 'pcls' => $this->pclass( $page_key ), 'hub' => $this->hub_for( $page_key ),
			);
		}
		usort( $striking, function ( $a, $b ) { return $b['i'] <=> $a['i']; } );
		$conversational = array();
		foreach ( $striking as $s ) {
			$n = count( preg_split( '/\s+/u', trim( $s['q'] ) ) );
			if ( $n >= 7 ) {
				$s['words']       = $n;
				$conversational[] = $s;
			}
		}

		/* ---------------- pages */
		$pages = array();
		$p90   = array();
		foreach ( isset( $D['gsc_pages_p90'] ) ? $D['gsc_pages_p90'] : array() as $r ) {
			$p90[ $r['page'] ] = $r;
		}
		foreach ( isset( $D['gsc_pages_l90'] ) ? $D['gsc_pages_l90'] : array() as $r ) {
			$pk  = SHAMGRCO_Collector::path_key( $r['page'] );
			$qs  = isset( $pq_by_page[ $pk ] ) ? $pq_by_page[ $pk ] : array();
			$top = '';
			$ti  = -1;
			foreach ( $qs as $x ) {
				if ( 'brand' !== $this->qclass( $x['q'] ) && $x['i'] > $ti ) {
					$ti  = $x['i'];
					$top = $x['q'];
				}
			}
			$pr      = self::prior_row( isset( $p90[ $r['page'] ] ) ? $p90[ $r['page'] ] : null );
			$pages[] = array(
				'page' => $r['page'], 'c' => $r['c'], 'i' => $r['i'], 'p' => $r['p'],
				'pi' => $pr['pi'], 'pc' => $pr['pc'], 'pp' => $pr['pp'],
				'cls' => $this->pclass( $r['page'] ), 'hub' => $this->hub_for( $r['page'] ), 'top' => $top,
				'hobby' => (bool) preg_match( $this->rx['hobby'], $r['page'] . ' ' . $top ),
			);
		}
		usort( $pages, function ( $a, $b ) { return $b['i'] <=> $a['i']; } );
		$page_idx = array();
		foreach ( $pages as $p ) {
			$page_idx[ SHAMGRCO_Collector::path_key( $p['page'] ) ] = $p;
		}

		/* ---------------- hubs */
		$insp = array();
		foreach ( isset( $D['url_inspection'] ) ? $D['url_inspection'] : array() as $x ) {
			$insp[ $x['page'] ] = $x;
		}
		$aud = array();
		foreach ( isset( $AUD['pages'] ) ? $AUD['pages'] : array() as $x ) {
			$aud[ $x['page'] ] = $x;
		}
		$hubs_out = array();
		foreach ( $HUBS as $k => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$side_urls = array();
			foreach ( SHAMGRCO_Profiles::hub_lang_codes( $h ) as $side ) {
				foreach ( (array) ( isset( $h[ $side ] ) ? $h[ $side ] : array() ) as $u ) {
					$side_urls[] = array( 'u' => $u, 'side' => $side );
				}
			}
			$urls  = array_column( $side_urls, 'u' );
			$extra = isset( $topic_by_hub[ $k ] ) ? $topic_by_hub[ $k ] : array();
			$i     = 0;
			$li    = 0;
			$c     = 0;
			foreach ( array_merge( $urls, $extra ) as $u ) {
				$uk = SHAMGRCO_Collector::path_key( $u );
				if ( isset( $page_idx[ $uk ] ) ) {
					$i += $page_idx[ $uk ]['i'];
					$c += $page_idx[ $uk ]['c'];
				}
			}
			foreach ( (array) ( isset( $h['legacy'] ) ? $h['legacy'] : array() ) as $u ) {
				$uk = SHAMGRCO_Collector::path_key( $u );
				if ( isset( $page_idx[ $uk ] ) ) {
					$li += $page_idx[ $uk ]['i'];
					$c  += $page_idx[ $uk ]['c'];
				}
			}
			$qs = array();
			foreach ( array_merge( $urls, $extra, (array) ( isset( $h['legacy'] ) ? $h['legacy'] : array() ) ) as $u ) {
				$uk = SHAMGRCO_Collector::path_key( $u );
				if ( isset( $pq_by_page[ $uk ] ) ) {
					$qs = array_merge( $qs, $pq_by_page[ $uk ] );
				}
			}
			$brand_i = 0;
			$nb      = array();
			foreach ( $qs as $x ) {
				if ( 'brand' === $this->qclass( $x['q'] ) ) {
					$brand_i += $x['i'];
				} else {
					$nb[] = $x;
				}
			}
			usort( $nb, function ( $a, $b ) { return $b['i'] <=> $a['i']; } );
			$u_out = array();
			foreach ( $side_urls as $row ) {
				$u    = $row['u'];
				$side = $row['side'];
				$uk   = SHAMGRCO_Collector::path_key( $u );
				$lc   = class_exists( 'SHAMGRCO_Wizard' )
					? SHAMGRCO_Wizard::path_lang_code( $u, $side )
					: ( is_string( $side ) && preg_match( '/^[a-z]{2}$/', $side ) ? $side : 'en' );
				$u_out[] = array(
					'page' => $u, 'lang' => strtoupper( $lc ),
					'i' => isset( $page_idx[ $uk ] ) ? $page_idx[ $uk ]['i'] : 0, 'c' => isset( $page_idx[ $uk ] ) ? $page_idx[ $uk ]['c'] : 0,
					'p' => isset( $page_idx[ $uk ] ) ? $page_idx[ $uk ]['p'] : null,
					'insp' => isset( $insp[ $u ] ) ? $insp[ $u ] : ( isset( $insp[ $uk ] ) ? $insp[ $uk ] : new stdClass() ),
					'audit' => isset( $aud[ $u ] ) ? $aud[ $u ] : ( isset( $aud[ $uk ] ) ? $aud[ $uk ] : new stdClass() ),
				);
			}
			$hubs_out[] = array(
				'key' => $k, 'label' => $h['label'], 'urls' => $u_out, 'i' => $i, 'legacy_i' => $li, 'c' => $c,
				'brand_i' => $brand_i, 'nonbrand_i' => array_sum( array_column( $nb, 'i' ) ),
				'nonbrand' => array_map(
					function ( $x ) use ( $hub_pq_prior ) {
						$hk = SHAMGRCO_Collector::path_key( $x['page'] ) . "\0" . $x['q'];
						$pr = self::prior_row( isset( $hub_pq_prior[ $hk ] ) ? $hub_pq_prior[ $hk ] : null );
						return array(
							'q' => $x['q'], 'i' => $x['i'], 'p' => $x['p'], 'page' => $x['page'],
							'pi' => $pr['pi'], 'pp' => $pr['pp'],
						);
					},
					array_slice( $nb, 0, 8 )
				),
				'series' => isset( $hub_series[ $k ] ) ? $hub_series[ $k ] : array(),
			);
		}

		/* ---------------- GA4 + data quality */
		$ga  = isset( $D['ga4'] ) ? $D['ga4'] : array();
		$src = array();
		foreach ( isset( $ga['sources'] ) ? $ga['sources'] : array() as $r ) {
			$row = array(
				'src' => $r[0],
				'med' => $r[1],
				's'   => (int) self::num( $r[2] ),
				'e'   => (int) self::num( $r[3] ),
				'dur' => (int) round( self::num( $r[4] ) ),
			);
			if ( array_key_exists( 5, $r ) ) {
				$row['k'] = (int) self::num( $r[5] );
			}
			$src[] = $row;
		}
		$tot_sess = max( 1, array_sum( array_column( $src, 's' ) ) );
		$spam     = array_values( array_filter( $src, function ( $s ) use ( $tot_sess ) { return 'referral' === $s['med'] && $s['s'] >= 30 && $s['s'] / $tot_sess > 0.2; } ) );
		$spam_s   = array_sum( array_column( $spam, 's' ) );
		$channels = array();
		foreach ( isset( $ga['channels'] ) ? $ga['channels'] : array() as $r ) {
			$ch = array( 'ch' => $r[0], 's' => (int) self::num( $r[1] ), 'e' => (int) self::num( $r[2] ), 'k' => (int) self::num( $r[3] ) );
			if ( 'Referral' === $ch['ch'] ) {
				$ch['spam'] = $spam_s;
			}
			$channels[] = $ch;
		}
		$events = array();
		foreach ( isset( $ga['events'] ) ? $ga['events'] : array() as $r ) {
			$events[] = array( 'ev' => $r[0], 'n' => (int) self::num( $r[1] ), 'k' => (int) self::num( $r[2] ) );
		}
		$is_shop     = $this->is_shop;
		$is_purchase = $this->is_purchase;
		// Active list already applies seed fallback minus suppressed (do not re-seed here).
		$out_needles   = class_exists( 'SHAMGRCO_Settings' )
			? SHAMGRCO_Settings::ga4_outcome_events_active()
			: ( class_exists( 'SHAMGRCO_Plan_Util' )
				? ( $is_purchase ? SHAMGRCO_Plan_Util::ga4_seed_purchases() : SHAMGRCO_Plan_Util::ga4_seed_leads() )
				: array() );
		$outcome_leads = class_exists( 'SHAMGRCO_Settings' )
			? SHAMGRCO_Settings::ga4_outcome_event_names( 'leads' )
			: array();
		$outcome_purch = class_exists( 'SHAMGRCO_Settings' )
			? SHAMGRCO_Settings::ga4_outcome_event_names( 'purchases' )
			: array();
		if ( ! $outcome_leads && class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			$outcome_leads = SHAMGRCO_Plan_Util::ga4_seed_leads();
		}
		if ( ! $outcome_purch && class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			$outcome_purch = SHAMGRCO_Plan_Util::ga4_seed_purchases();
		}
		$platform_events = class_exists( 'SHAMGRCO_Plan_Util' )
			? array_keys( SHAMGRCO_Plan_Util::ga4_platform_events() )
			: array();
		$leads_90 = 0;
		foreach ( $events as $e ) {
			if ( self::event_name_matches( $e['ev'], $out_needles ) ) {
				$leads_90 += $e['n'];
			}
		}
		$lead_90 = array_values( array_filter( isset( $ga['lead_events'] ) ? $ga['lead_events'] : array(), function ( $r ) use ( $out_needles ) {
			return self::event_name_matches( isset( $r[0] ) ? $r[0] : '', $out_needles );
		} ) );
		$landing  = array();
		foreach ( isset( $ga['landing'] ) ? $ga['landing'] : array() as $r ) {
			if ( 'Referral' === $r[1] && $spam ) {
				continue;
			}
			$landing[] = array( 'lp' => explode( '?', $r[0] )[0], 'ch' => $r[1], 's' => (int) self::num( $r[2] ), 'e' => (int) self::num( $r[3] ), 'k' => (int) self::num( $r[4] ) );
		}
		$landing   = array_slice( $landing, 0, 40 );
		$countries = array();
		foreach ( isset( $ga['countries'] ) ? $ga['countries'] : array() as $r ) {
			$countries[] = array( 'c' => $r[0], 's' => (int) self::num( $r[1] ), 'e' => (int) self::num( $r[2] ) );
		}
		$ga_errors = array();
		foreach ( $ga as $k => $v ) {
			if ( is_string( $v ) ) {
				$ga_errors[] = $k . ': ' . $v;
			}
		}

		/* ---------------- KPIs */
		$L28   = $D['ranges']['last28'];
		$PR28  = $D['ranges']['prev28'];
		$svc28 = 0;
		$svcp28 = 0;
		foreach ( $svc_daily as $r ) {
			$h = $this->hub_for( $r['page'] );
			if ( 'home' === $h ) {
				continue;
			}
			if ( $r['d'] >= $L28[0] && $r['d'] <= $L28[1] ) {
				$svc28 += $r['i'];
			}
			if ( $r['d'] >= $PR28[0] && $r['d'] <= $PR28[1] ) {
				$svcp28 += $r['i'];
			}
		}
		$has_ga  = ! empty( $src ) || ! empty( $ga['sources_l28'] );
		$out_l28 = self::events_count( isset( $ga['events_l28'] ) ? $ga['events_l28'] : array(), array_key_exists( 'events_l28', $ga ), $out_needles );
		$out_p28 = self::events_count( isset( $ga['events_p28'] ) ? $ga['events_p28'] : array(), array_key_exists( 'events_p28', $ga ), $out_needles );
		// Owner test exclusions (Profiles kpi_adjustments): subtract when date range overlaps each window.
		$kpi_adj_rows = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::get_kpi_adjustments() : array();
		$kpi_adj_kind = $is_purchase ? 'purchases' : 'leads';
		$sub_l28      = 0;
		$sub_p28      = 0;
		$sub_90       = 0;
		$sub_card     = 0;
		if ( $kpi_adj_rows && class_exists( 'SHAMGRCO_Profiles' ) ) {
			$map_l28    = self::ga_event_count_map( isset( $ga['events_l28'] ) ? $ga['events_l28'] : array() );
			$map_p28    = self::ga_event_count_map( isset( $ga['events_p28'] ) ? $ga['events_p28'] : array() );
			$map_90     = self::ga_event_count_map( isset( $ga['events'] ) ? $ga['events'] : array() );
			$detail_l28 = self::filter_lead_event_detail( isset( $ga['lead_events_l28'] ) ? $ga['lead_events_l28'] : array(), $out_needles );
			$detail_p28 = self::filter_lead_event_detail( isset( $ga['lead_events_p28'] ) ? $ga['lead_events_p28'] : array(), $out_needles );
			$detail_90  = self::filter_lead_event_detail( isset( $ga['lead_events'] ) ? $ga['lead_events'] : array(), $out_needles );
			$sub_l28    = SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $L28[0], $L28[1], $kpi_adj_rows, $map_l28, $detail_l28 );
			$sub_p28    = SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $PR28[0], $PR28[1], $kpi_adj_rows, $map_p28, $detail_p28 );
			$L90     = isset( $D['ranges']['last90'] ) && is_array( $D['ranges']['last90'] ) ? $D['ranges']['last90'] : null;
			if ( $L90 && isset( $L90[0], $L90[1] ) ) {
				$sub_90 = SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $L90[0], $L90[1], $kpi_adj_rows, $map_90, $detail_90 );
			}
			if ( $sub_90 > 0 ) {
				$leads_90 = max( 0, (int) $leads_90 - $sub_90 );
			}
		}
		if ( $out_l28['has'] ) {
			$kpi_leads_v = max( 0, (int) $out_l28['n'] - $sub_l28 );
			$sub_card    = $sub_l28;
		} elseif ( $has_ga ) {
			$kpi_leads_v = $leads_90; // already 90d-adjusted
			$sub_card    = $sub_90;
		} else {
			$kpi_leads_v = null;
		}
		$kpi_leads_prev = $out_p28['has'] ? max( 0, (int) $out_p28['n'] - $sub_p28 ) : null;
		$w16            = array_slice( $weekly, -16 );
		$week_keys      = array_values( array_filter( array_column( $w16, 'w' ) ) );
		// Weekly sparks for buyer / money-page KPIs (same complete-week axis as clicks/impr).
		$svc_wk = array();
		foreach ( $svc_daily as $r ) {
			// Match KPI: skip home hub; keep unmapped money URLs (empty hub key).
			if ( 'home' === $this->hub_for( $r['page'] ) ) {
				continue;
			}
			$wk = self::iso_week( $r['d'] );
			$svc_wk[ $wk ] = ( isset( $svc_wk[ $wk ] ) ? $svc_wk[ $wk ] : 0 ) + (int) $r['i'];
		}
		$svc_spark = array();
		if ( $week_keys && ( $svc_wk || $svc28 > 0 ) ) {
			foreach ( $week_keys as $wk ) {
				$svc_spark[] = isset( $svc_wk[ $wk ] ) ? (int) $svc_wk[ $wk ] : 0;
			}
		}
		$buyer_daily = isset( $D['gsc_buyer_daily'] ) && is_array( $D['gsc_buyer_daily'] ) ? $D['gsc_buyer_daily'] : array();
		if ( $final_end ) {
			$buyer_daily = array_values(
				array_filter(
					$buyer_daily,
					static function ( $r ) use ( $final_end ) {
						return is_array( $r ) && isset( $r['d'] ) && (string) $r['d'] <= $final_end;
					}
				)
			);
		}
		$buyer_wk = array();
		foreach ( $buyer_daily as $r ) {
			$wk = self::iso_week( $r['d'] );
			$buyer_wk[ $wk ] = ( isset( $buyer_wk[ $wk ] ) ? $buyer_wk[ $wk ] : 0 ) + (int) $r['i'];
		}
		$buyer_spark = array();
		if ( $week_keys && $buyer_wk ) {
			foreach ( $week_keys as $wk ) {
				$buyer_spark[] = isset( $buyer_wk[ $wk ] ) ? (int) $buyer_wk[ $wk ] : 0;
			}
		} elseif ( $week_keys && ! empty( $mix28['buyer']['i'] ) && ! empty( $D['gsc_last28']['impr'] ) ) {
			// No buyer-daily pull yet (or GSC filter failed): shape from site weekly impr × L28 buyer share.
			$share = min( 1.0, max( 0.0, (float) $mix28['buyer']['i'] / max( 1, (int) $D['gsc_last28']['impr'] ) ) );
			foreach ( $w16 as $wr ) {
				$buyer_spark[] = (int) round( ( isset( $wr['i'] ) ? (float) $wr['i'] : 0.0 ) * $share );
			}
		}
		// Organic search visits (GA4) for At a glance; unique vs GSC clicks/impr.
		$org_sess_l28 = null;
		$org_sess_p28 = null;
		if ( empty( $ga['organic_channel_l28_error'] ) && ! empty( $ga['organic_channel_l28'] ) && is_array( $ga['organic_channel_l28'] ) ) {
			$sess = 0;
			foreach ( $ga['organic_channel_l28'] as $row ) {
				$sess += isset( $row[1] ) ? (int) $row[1] : 0;
			}
			$org_sess_l28 = $sess;
		}
		if ( empty( $ga['organic_channel_p28_error'] ) && ! empty( $ga['organic_channel_p28'] ) && is_array( $ga['organic_channel_p28'] ) ) {
			$sess = 0;
			foreach ( $ga['organic_channel_p28'] as $row ) {
				$sess += isset( $row[1] ) ? (int) $row[1] : 0;
			}
			$org_sess_p28 = $sess;
		}
		$is_content = $this->is_content;
		$svc_label  = $is_content ? 'Topic page impressions' : ( $is_shop ? 'Product page impressions' : 'Service page impressions' );
		$out_label  = $is_purchase ? 'Purchases' : ( $is_content ? 'Signups & goals' : 'Tracked leads' );
		// Product chrome vs purchase KPIs can diverge (Woo catalog mode).
		$kpi_buyer_help = $is_content ? 'kpi_buyer_content' : ( $is_purchase ? 'kpi_buyer_shop' : ( $catalog_mode ? 'kpi_buyer_catalog' : 'kpi_buyer' ) );
		$kpi_svc_help   = $is_content ? 'kpi_svc_content' : ( $is_purchase ? 'kpi_svc_shop' : ( $catalog_mode ? 'kpi_svc_catalog' : ( $is_shop ? 'kpi_svc_shop' : 'kpi_svc' ) ) );
		$kpi_buyer      = array( 'id' => 'buyer', 'label' => $is_content ? 'Discovery impressions' : 'Buyer-intent impressions', 'v' => $mix28['buyer']['i'], 'prev' => $mixp28['buyer']['i'], 'good' => true, 'help' => $kpi_buyer_help );
		if ( count( $buyer_spark ) >= 2 ) {
			$kpi_buyer['spark'] = $buyer_spark;
		}
		$kpi_svc = array( 'id' => 'svc', 'label' => $svc_label, 'v' => $svc28, 'prev' => $svcp28, 'help' => $kpi_svc_help );
		if ( count( $svc_spark ) >= 2 ) {
			$kpi_svc['spark'] = $svc_spark;
		}
		$kpi_leads_card = array(
			'id'    => 'leads',
			'label' => $out_label,
			'v'     => $kpi_leads_v,
			'prev'  => $kpi_leads_prev,
			'alarm' => ! $is_content && null !== $kpi_leads_v && 0 === (int) $kpi_leads_v,
			'help'  => $is_purchase ? 'kpi_leads_shop' : ( $is_content ? 'kpi_leads_content' : 'kpi_leads' ),
		);
		if ( $sub_card > 0 ) {
			$kpi_leads_card['adj'] = (int) $sub_card;
		}
		$kpi_sessions = array(
			'id'    => 'sessions',
			'label' => 'Search visits',
			'v'     => $org_sess_l28,
			'prev'  => $org_sess_p28,
			'help'  => 'kpi_sessions',
		);
		$sess_wk = array();
		if ( empty( $ga['weekly_org_error'] ) && ! empty( $ga['weekly_org'] ) && is_array( $ga['weekly_org'] ) ) {
			foreach ( $ga['weekly_org'] as $row ) {
				if ( ! is_array( $row ) || empty( $row[0] ) ) {
					continue;
				}
				$wk = self::ga4_week_key( $row[0] );
				if ( '' === $wk ) {
					continue;
				}
				$sess_wk[ $wk ] = ( isset( $sess_wk[ $wk ] ) ? $sess_wk[ $wk ] : 0 ) + (int) ( isset( $row[1] ) ? $row[1] : 0 );
			}
		}
		$sessions_spark = array();
		if ( $week_keys && $sess_wk ) {
			foreach ( $week_keys as $wk ) {
				$sessions_spark[] = isset( $sess_wk[ $wk ] ) ? (int) $sess_wk[ $wk ] : 0;
			}
		} elseif ( $week_keys && null !== $org_sess_l28 && ! empty( $D['gsc_last28']['clicks'] ) ) {
			// No weekly_org yet (or Refresh pending): shape from GSC weekly clicks × L28 sessions/clicks.
			$share = min( 1.0, max( 0.0, (float) $org_sess_l28 / max( 1, (int) $D['gsc_last28']['clicks'] ) ) );
			foreach ( $w16 as $wr ) {
				$sessions_spark[] = (int) round( ( isset( $wr['c'] ) ? (float) $wr['c'] : 0.0 ) * $share );
			}
		}
		if ( count( $sessions_spark ) >= 2 ) {
			$kpi_sessions['spark'] = $sessions_spark;
		}
		$kpis = array(
			array( 'id' => 'clicks', 'label' => 'Organic clicks', 'v' => $D['gsc_last28']['clicks'], 'prev' => $D['gsc_prev28']['clicks'], 'spark' => array_column( $w16, 'c' ), 'help' => 'kpi_clicks' ),
			array( 'id' => 'impr', 'label' => 'Impressions', 'v' => $D['gsc_last28']['impr'], 'prev' => $D['gsc_prev28']['impr'], 'spark' => array_column( $w16, 'i' ), 'help' => 'kpi_impr' ),
			$kpi_sessions,
			$kpi_buyer,
			$kpi_svc,
			$kpi_leads_card,
		);
		$sales_out = null;
		if ( $this->is_purchase ) {
			$woo = ( isset( $D['woo'] ) && is_array( $D['woo'] ) ) ? $D['woo'] : null;
			$currency = ( $woo && ! empty( $woo['currency'] ) ) ? (string) $woo['currency'] : ( function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '' );
			$rev_l28 = self::ga4_revenue_total( isset( $ga['revenue_l28'] ) ? $ga['revenue_l28'] : null );
			$rev_p28 = self::ga4_revenue_total( isset( $ga['revenue_p28'] ) ? $ga['revenue_p28'] : null );
			$woo_net_l = ( $woo && isset( $woo['last28']['net'] ) ) ? (float) $woo['last28']['net'] : null;
			$woo_net_p = ( $woo && isset( $woo['prev28']['net'] ) ) ? (float) $woo['prev28']['net'] : null;
			$woo_ord_l = ( $woo && isset( $woo['last28']['orders'] ) ) ? (int) $woo['last28']['orders'] : null;
			$woo_ord_p = ( $woo && isset( $woo['prev28']['orders'] ) ) ? (int) $woo['prev28']['orders'] : null;
			$woo_aov_l = ( $woo && array_key_exists( 'aov', (array) ( isset( $woo['last28'] ) ? $woo['last28'] : array() ) ) )
				? $woo['last28']['aov']
				: ( class_exists( 'SHAMGRCO_Insights' ) && null !== $woo_ord_l ? SHAMGRCO_Insights::woo_aov( $woo_ord_l, $woo_net_l ) : null );
			$rev_v = null !== $woo_net_l ? $woo_net_l : $rev_l28;
			$rev_prev = null !== $woo_net_p ? $woo_net_p : $rev_p28;
			// Only pack Sales / revenue when Refresh collected woo or GA4 revenue (keep unseeded shop goldens stable).
			$has_sales_signal = ( null !== $woo ) || ( null !== $rev_l28 ) || ( null !== $rev_p28 );
			if ( $has_sales_signal ) {
				if ( null !== $rev_v || null !== $woo_ord_l ) {
					$kpis[] = array(
						'id'       => 'revenue',
						'label'    => 'Revenue',
						'v'        => $rev_v,
						'prev'     => $rev_prev,
						'help'     => 'kpi_revenue',
						'format'   => 'money',
						'currency' => $currency,
					);
					$kpis[] = array(
						'id'       => 'aov',
						'label'    => 'AOV',
						'v'        => $woo_aov_l,
						'prev'     => ( $woo && isset( $woo['prev28']['aov'] ) ) ? $woo['prev28']['aov'] : null,
						'help'     => 'kpi_aov',
						'format'   => 'money',
						'currency' => $currency,
					);
				}
				$sales_out = array(
					'currency'           => $currency,
					'source'             => $woo && isset( $woo['source'] ) ? (string) $woo['source'] : '',
					'error'              => $woo && isset( $woo['error'] ) ? $woo['error'] : null,
					'daily'              => $woo && isset( $woo['daily'] ) && is_array( $woo['daily'] ) ? array_slice( $woo['daily'], -90 ) : array(),
					'last28'             => $woo && isset( $woo['last28'] ) && is_array( $woo['last28'] ) ? $woo['last28'] : null,
					'prev28'             => $woo && isset( $woo['prev28'] ) && is_array( $woo['prev28'] ) ? $woo['prev28'] : null,
					'top_products_l28'   => $woo && isset( $woo['top_products_l28'] ) ? array_values( (array) $woo['top_products_l28'] ) : array(),
					'low_products_l28'   => $woo && isset( $woo['low_products_l28'] ) ? array_values( (array) $woo['low_products_l28'] ) : array(),
					'top_categories_l28' => $woo && isset( $woo['top_categories_l28'] ) ? array_values( (array) $woo['top_categories_l28'] ) : array(),
					'countries_l28'      => $woo && isset( $woo['countries_l28'] ) ? array_values( (array) $woo['countries_l28'] ) : array(),
					'ga4_revenue_l28'    => $rev_l28,
					'ga4_revenue_p28'    => $rev_p28,
					'orders_l28'         => $woo_ord_l,
					'orders_p28'         => $woo_ord_p,
				);
			}
		}

		/* ---------------- rule-based verdict (fallback when there is no Claude report) */
		$verdict = array();
		if ( $has_ga && 0 === $leads_90 && ! $lead_90 ) {
			if ( $is_content ) {
				$verdict[] = array( 'info', 'No goal events (newsletter signups, leads) seen in 90 days. If you track them, add the event names in Settings → GA4 goal events; otherwise ignore this.' );
			} elseif ( $is_purchase ) {
				$verdict[] = array( 'crit', 'Zero purchases: no configured GA4 purchase outcome events in 90 days (Settings → GA4 purchase events). Send a test purchase (or add-to-cart) to confirm tracking, then treat it as a traffic-quality problem.' );
			} elseif ( $catalog_mode ) {
				$verdict[] = array( 'crit', 'Zero leads: no configured GA4 lead outcome events in 90 days (Settings → GA4 lead events). This site is Woo catalog mode (no cart sales), so missing purchases are expected. Confirm lead/inquiry tracking with one test submission, then treat it as a traffic-quality problem.' );
			} else {
				$verdict[] = array( 'crit', 'Zero leads: no configured GA4 lead outcome events in 90 days (Settings → GA4 lead events). Send one test submission to confirm tracking works, then treat it as a traffic-quality problem.' );
			}
		}
		if ( $spam_s ) {
			$verdict[] = array( 'crit', $spam_s . ' of ' . $tot_sess . ' GA4 sessions (' . round( $spam_s / $tot_sess * 100 ) . '%) are referral spam from ' . implode( ', ', array_column( $spam, 'src' ) ) . '. Filter it out.' );
		}
		$mix_total   = max( 1, array_sum( array_column( $mix90, 'i' ) ) );
		$share_buyer = round( $mix90['buyer']['i'] / $mix_total * 100, 1 );
		if ( $is_content ) {
			$verdict[] = array( 'info', $share_buyer . '% of search impressions (90d) come from non-brand, on-topic discovery queries.' );
		} else {
			$verdict[] = array( $share_buyer < 25 ? 'warn' : 'info', 'Only ' . $share_buyer . '% of search impressions (90d) come from buyer-intent queries.' );
		}
		if ( $change_cmp['post_days'] < 21 && $change_cmp['post_days'] >= 0 ) {
			$verdict[] = array( 'info', 'The ' . $CHANGE . ' change has ' . $change_cmp['post_days'] . ' days of data. Ranking effects of structural changes need 4 to 8 weeks.' );
		}
		if ( $striking ) {
			$ex = $striking[0];
			foreach ( $striking as $s ) {
				$money = in_array( $s['pcls'], array( 'service', 'home' ), true );
				$clk   = (int) $s['c'] > 0;
				if ( $clk && $money ) {
					$ex = $s;
					break;
				}
				if ( $clk && ! ( (int) $ex['c'] > 0 ) ) {
					$ex = $s;
				} elseif ( $money && ! in_array( $ex['pcls'], array( 'service', 'home' ), true ) && ! ( (int) $ex['c'] > 0 ) ) {
					$ex = $s;
				}
			}
			$verdict[] = array( 'good', count( $striking ) . ( $is_content ? ' on-topic queries' : ' buyer queries' ) . ' already sit in positions 4 to 30. These are the fastest wins, e.g. "' . $ex['q'] . '" (pos ' . $ex['p'] . ' on ' . $ex['page'] . ').' );
		}
		if ( $svcp28 && $svc28 < $svcp28 * 0.8 ) {
			$money_label = $is_content ? 'Topic-page' : ( $is_shop ? 'Product-page' : 'Service-page' );
			$verdict[]   = array( 'warn', $money_label . ' impressions fell from ' . $svcp28 . ' to ' . $svc28 . ' (28d vs prior 28d).' );
		}
		$verdict = array_map( function ( $v ) { return array( 'sev' => $v[0], 'msg' => $v[1] ); }, $verdict );
		$verdict_rules = array_values( $verdict );

		/* ---------------- keyword research */
		$kws = array();
		foreach ( isset( $KW['keywords'] ) ? $KW['keywords'] : array() as $r ) {
			if ( ( isset( $r['opportunity'] ) ? $r['opportunity'] : 0 ) < 4 && empty( $r['gsc_pos'] ) ) {
				continue;
			}
			$kws[] = array(
				'kw' => $r['kw'], 'lang' => $r['lang'], 'hub' => $r['hub'], 'intent' => $r['intent'], 'opp' => $r['opportunity'], 'sug' => round( $r['score'], 2 ),
				'tr' => isset( $r['trend_rel'] ) ? $r['trend_rel'] : null,
				'td' => class_exists( 'SHAMGRCO_Trends' ) ? SHAMGRCO_Trends::normalize_dir( isset( $r['trend_dir'] ) ? $r['trend_dir'] : null ) : ( isset( $r['trend_dir'] ) ? $r['trend_dir'] : null ),
				'pos' => isset( $r['gsc_pos'] ) ? $r['gsc_pos'] : null,
				'gi'  => isset( $r['gsc_impr'] ) ? (int) $r['gsc_impr'] : 0,
				'gc'  => isset( $r['gsc_clicks'] ) ? (int) $r['gsc_clicks'] : 0,
				'src' => isset( $r['src'] ) ? $r['src'] : '',
			);
		}
		usort( $kws, function ( $a, $b ) { return $b['opp'] <=> $a['opp']; } );
		$kws = array_slice( $kws, 0, 900 );

		/* ---------------- plan + AI */
		$ai   = SHAMGRCO_Profiles::get_ai_report();
		$plan = SHAMGRCO_Profiles::get_plan();
		$changelog = SHAMGRCO_Profiles::shipped_entries();
		$done_map  = SHAMGRCO_Profiles::get_plan_done();
		$plan_by_id = array();
		foreach ( (array) $plan as $trow ) {
			if ( is_array( $trow ) && ! empty( $trow['id'] ) ) {
				$plan_by_id[ (string) $trow['id'] ] = $trow;
			}
		}
		$impact_by_id = array();
		if ( class_exists( 'SHAMGRCO_Insights' ) && is_array( $done_map ) ) {
			foreach ( $done_map as $did => $tick ) {
				if ( ! is_array( $tick ) || empty( $tick['at'] ) ) {
					continue;
				}
				$page = '';
				if ( ! empty( $tick['page'] ) ) {
					$page = (string) $tick['page'];
				} elseif ( isset( $plan_by_id[ (string) $did ]['page'] ) ) {
					$page = (string) $plan_by_id[ (string) $did ]['page'];
				}
				if ( '' === trim( $page ) ) {
					continue;
				}
				$imp = SHAMGRCO_Insights::task_impact(
					array(
						'at'   => $tick['at'],
						'page' => $page,
					),
					$svc_daily
				);
				$impact_by_id[ (string) $did ] = $imp;
				$label = isset( $plan_by_id[ (string) $did ]['task'] ) ? (string) $plan_by_id[ (string) $did ]['task'] : '';
				if ( '' === $label && ! empty( $tick['task'] ) ) {
					$label = (string) $tick['task'];
				}
				if ( '' === $label ) {
					$label = 'Done';
				}
				if ( function_exists( 'mb_substr' ) ) {
					$label = mb_substr( $label, 0, 48 );
				} else {
					$label = substr( $label, 0, 48 );
				}
				$EVENTS[] = array(
					'd'     => substr( (string) $tick['at'], 0, 10 ),
					'label' => $label,
				);
			}
			usort(
				$EVENTS,
				static function ( $a, $b ) {
					return strcmp( $a['d'], $b['d'] );
				}
			);
		}
		// Done GSC impact lives on done_impact (do not overwrite plan severity impact: Critical/High/…).
		foreach ( (array) $plan as $pi => $trow ) {
			if ( ! is_array( $trow ) || empty( $trow['id'] ) ) {
				continue;
			}
			$tid = (string) $trow['id'];
			if ( isset( $impact_by_id[ $tid ] ) ) {
				$plan[ $pi ]['done_impact'] = $impact_by_id[ $tid ];
			}
		}
		foreach ( (array) $changelog as $ci => $crow ) {
			if ( ! is_array( $crow ) || empty( $crow['id'] ) ) {
				continue;
			}
			$tid = (string) $crow['id'];
			if ( isset( $impact_by_id[ $tid ] ) ) {
				$changelog[ $ci ]['done_impact'] = $impact_by_id[ $tid ];
			}
		}
		$verdict_src = 'Rule-based checks on this data pull';
		if ( is_array( $ai ) && ! empty( $ai['verdict'] ) ) {
			$verdict     = $ai['verdict'];
			$verdict_src = 'AI (' . $ai['model'] . ') · ' . $ai['generated'];
			if ( ! empty( $ai['incomplete'] ) ) {
				$verdict_src .= ' · incomplete';
			}
		}

		/* ---------------- WP live status (AI digest + dead paths). Prefer precomputed batches from Jobs::step_build. */
		$path_edges_raw = ( empty( $ga['path_edges_l28_error'] ) && ! empty( $ga['path_edges_l28'] ) && is_array( $ga['path_edges_l28'] ) )
			? $ga['path_edges_l28']
			: array();
		// Empty array = missing/corrupt precompute → resolve inline (same as null).
		if ( is_array( $path_status_pre ) && $path_status_pre ) {
			$path_status = $path_status_pre;
			if ( ! isset( $path_status['/'] ) ) {
				$path_status['/'] = 'live';
			}
		} else {
			$path_keys   = self::collect_status_paths( $D, $AUD, $page_idx, $this->page2hub );
			$path_status = SHAMGRCO_Collector::path_status_map( $path_keys );
		}

		/* Dead GA paths: unknown status, not home, not a hub URL, not a GSC page (resolved posts/terms are live via resolve_path_object). */
		$dead_sess = array();
		foreach ( $path_edges_raw as $er ) {
			if ( ! is_array( $er ) ) {
				continue;
			}
			$sess = isset( $er[2] ) ? (int) $er[2] : 0;
			if ( $sess < 1 ) {
				continue;
			}
			foreach ( array( self::edge_path_key( isset( $er[1] ) ? $er[1] : '' ), self::edge_path_key( isset( $er[0] ) ? $er[0] : '' ) ) as $pk ) {
				if ( ! $pk || '/' === $pk || isset( $this->page2hub[ $pk ] ) || isset( $page_idx[ $pk ] ) ) {
					continue;
				}
				if ( ! isset( $path_status[ $pk ] ) || 'unknown' !== $path_status[ $pk ] ) {
					continue;
				}
				$dead_sess[ $pk ] = ( isset( $dead_sess[ $pk ] ) ? $dead_sess[ $pk ] : 0 ) + $sess;
			}
		}
		arsort( $dead_sess );
		$dead_lookup = array();
		foreach ( $dead_sess as $pk => $_s ) {
			$dead_lookup[ $pk ] = true;
		}
		$dead_paths = array();
		$di         = 0;
		foreach ( $dead_sess as $pk => $s ) {
			if ( $di >= 40 ) {
				break;
			}
			$dead_paths[] = array( 'page' => $pk, 'sessions' => (int) $s );
			$di++;
		}

		$lang_inv = class_exists( 'SHAMGRCO_Wizard' )
			? SHAMGRCO_Wizard::languages_inventory()
			: array(
				'primary'      => 'en',
				'codes'        => array( 'en' ),
				'multilingual' => false,
			);

		$country_p90 = array();
		foreach ( isset( $D['gsc_country_p90'] ) ? $D['gsc_country_p90'] : array() as $r ) {
			$country_p90[ $r['country'] ] = $r;
		}
		$gsc_countries = array();
		foreach ( array_slice( isset( $D['gsc_country_l90'] ) ? $D['gsc_country_l90'] : array(), 0, 12 ) as $r ) {
			$pr              = self::prior_row( isset( $country_p90[ $r['country'] ] ) ? $country_p90[ $r['country'] ] : null );
			$gsc_countries[] = array(
				'country' => $r['country'], 'c' => $r['c'], 'i' => $r['i'], 'p' => $r['p'],
				'pi' => $pr['pi'], 'pc' => $pr['pc'], 'pp' => $pr['pp'],
			);
		}

		/* ---------------- Insights (pure math) */
		$ctr_gaps = class_exists( 'SHAMGRCO_Insights' ) ? SHAMGRCO_Insights::ctr_gaps( $Q90 ) : array();
		// Attach best page when known.
		foreach ( $ctr_gaps as &$cg ) {
			if ( empty( $cg['page'] ) && isset( $best_page[ $cg['q'] ]['page'] ) ) {
				$cg['page'] = $best_page[ $cg['q'] ]['page'];
			}
		}
		unset( $cg );
		$page_trends = class_exists( 'SHAMGRCO_Insights' ) ? SHAMGRCO_Insights::page_trends( $pages ) : array(
			'pages'    => array(),
			'decaying' => array(),
			'rising'   => array(),
		);
		$cannibal = class_exists( 'SHAMGRCO_Insights' ) ? SHAMGRCO_Insights::cannibalisation( $PQ ) : array();

		// Sitewide funnel: GSC impr/clicks + organic sessions + name-only adjusted organic outcomes. Shown on Funnels tab only (Overview At a glance already covers the same KPI numbers).
		$funnel_cur = array(
			'impressions' => isset( $D['gsc_last28']['impr'] ) ? (int) $D['gsc_last28']['impr'] : null,
			'clicks'      => isset( $D['gsc_last28']['clicks'] ) ? (int) $D['gsc_last28']['clicks'] : null,
			'sessions'    => $org_sess_l28,
			'outcomes'    => null,
		);
		$funnel_prv = array(
			'impressions' => isset( $D['gsc_prev28']['impr'] ) ? (int) $D['gsc_prev28']['impr'] : null,
			'clicks'      => isset( $D['gsc_prev28']['clicks'] ) ? (int) $D['gsc_prev28']['clicks'] : null,
			'sessions'    => $org_sess_p28,
			'outcomes'    => null,
		);
		$org_out_l28 = self::events_count( isset( $ga['organic_events_l28'] ) ? $ga['organic_events_l28'] : array(), array_key_exists( 'organic_events_l28', $ga ), $out_needles );
		$org_out_p28 = self::events_count( isset( $ga['organic_events_p28'] ) ? $ga['organic_events_p28'] : array(), array_key_exists( 'organic_events_p28', $ga ), $out_needles );
		$org_sub_l28 = 0;
		$org_sub_p28 = 0;
		if ( $kpi_adj_rows && class_exists( 'SHAMGRCO_Profiles' ) ) {
			$name_only = array_values(
				array_filter(
					$kpi_adj_rows,
					static function ( $r ) {
						return is_array( $r ) && empty( $r['pages'] );
					}
				)
			);
			if ( $name_only ) {
				$map_org_l = self::ga_event_count_map( isset( $ga['organic_events_l28'] ) ? $ga['organic_events_l28'] : array() );
				$map_org_p = self::ga_event_count_map( isset( $ga['organic_events_p28'] ) ? $ga['organic_events_p28'] : array() );
				$org_sub_l28 = SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $L28[0], $L28[1], $name_only, $map_org_l, null );
				$org_sub_p28 = SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $PR28[0], $PR28[1], $name_only, $map_org_p, null );
			}
		}
		if ( $org_out_l28['has'] ) {
			$funnel_cur['outcomes'] = max( 0, (int) $org_out_l28['n'] - $org_sub_l28 );
		}
		if ( $org_out_p28['has'] ) {
			$funnel_prv['outcomes'] = max( 0, (int) $org_out_p28['n'] - $org_sub_p28 );
		}
		$funnel = class_exists( 'SHAMGRCO_Insights' )
			? SHAMGRCO_Insights::funnel_steps( $funnel_cur, $funnel_prv )
			: array( 'steps' => array(), 'note' => null );

		// Per-hub mini-funnel: L28/P28 impr+clicks from gsc_svc_daily; organic landing visits; page contacts from lead_events.
		$land_l28 = array();
		$land_p28 = array();
		if ( empty( $ga['organic_landing_l28_error'] ) && ! empty( $ga['organic_landing_l28'] ) && is_array( $ga['organic_landing_l28'] ) ) {
			foreach ( $ga['organic_landing_l28'] as $lr ) {
				if ( ! is_array( $lr ) || empty( $lr[0] ) ) {
					continue;
				}
				$pk = SHAMGRCO_Collector::path_key( (string) $lr[0] );
				$land_l28[ $pk ] = ( isset( $land_l28[ $pk ] ) ? $land_l28[ $pk ] : 0 ) + (int) ( isset( $lr[1] ) ? $lr[1] : 0 );
			}
		}
		if ( empty( $ga['organic_landing_p28_error'] ) && ! empty( $ga['organic_landing_p28'] ) && is_array( $ga['organic_landing_p28'] ) ) {
			foreach ( $ga['organic_landing_p28'] as $lr ) {
				if ( ! is_array( $lr ) || empty( $lr[0] ) ) {
					continue;
				}
				$pk = SHAMGRCO_Collector::path_key( (string) $lr[0] );
				$land_p28[ $pk ] = ( isset( $land_p28[ $pk ] ) ? $land_p28[ $pk ] : 0 ) + (int) ( isset( $lr[1] ) ? $lr[1] : 0 );
			}
		}
		$contact_l28 = array();
		$contact_p28 = array();
		$hub_leads_l = self::filter_lead_event_detail( isset( $ga['lead_events_l28'] ) ? $ga['lead_events_l28'] : array(), $out_needles );
		$hub_leads_p = self::filter_lead_event_detail( isset( $ga['lead_events_p28'] ) ? $ga['lead_events_p28'] : array(), $out_needles );
		foreach ( $hub_leads_l as $er ) {
			if ( ! is_array( $er ) || empty( $er[1] ) ) {
				continue;
			}
			$pk = SHAMGRCO_Collector::path_key( (string) $er[1] );
			$contact_l28[ $pk ] = ( isset( $contact_l28[ $pk ] ) ? $contact_l28[ $pk ] : 0 ) + (int) ( isset( $er[3] ) ? $er[3] : 0 );
		}
		foreach ( $hub_leads_p as $er ) {
			if ( ! is_array( $er ) || empty( $er[1] ) ) {
				continue;
			}
			$pk = SHAMGRCO_Collector::path_key( (string) $er[1] );
			$contact_p28[ $pk ] = ( isset( $contact_p28[ $pk ] ) ? $contact_p28[ $pk ] : 0 ) + (int) ( isset( $er[3] ) ? $er[3] : 0 );
		}
		foreach ( $hubs_out as &$hub_row ) {
			$path_set = array();
			foreach ( isset( $hub_row['urls'] ) ? $hub_row['urls'] : array() as $urow ) {
				if ( ! empty( $urow['page'] ) ) {
					$path_set[ SHAMGRCO_Collector::path_key( (string) $urow['page'] ) ] = true;
				}
			}
			foreach ( isset( $topic_by_hub[ $hub_row['key'] ] ) ? $topic_by_hub[ $hub_row['key'] ] : array() as $tpk ) {
				$path_set[ $tpk ] = true;
			}
			if ( ! $path_set ) {
				continue;
			}
			$hs = 0;
			$hsp = 0;
			$ho = 0;
			$hop = 0;
			foreach ( array_keys( $path_set ) as $spk ) {
				$hs  += isset( $land_l28[ $spk ] ) ? (int) $land_l28[ $spk ] : 0;
				$hsp += isset( $land_p28[ $spk ] ) ? (int) $land_p28[ $spk ] : 0;
				$ho  += isset( $contact_l28[ $spk ] ) ? (int) $contact_l28[ $spk ] : 0;
				$hop += isset( $contact_p28[ $spk ] ) ? (int) $contact_p28[ $spk ] : 0;
			}
			// Page-scoped KPI test exclusions on hub URLs (same engine as sitewide lead cards).
			if ( $kpi_adj_rows && class_exists( 'SHAMGRCO_Profiles' ) && ( $ho > 0 || $hop > 0 ) ) {
				$hub_detail_l = array_values(
					array_filter(
						$hub_leads_l,
						static function ( $er ) use ( $path_set ) {
							if ( ! is_array( $er ) || empty( $er[1] ) ) {
								return false;
							}
							return ! empty( $path_set[ SHAMGRCO_Collector::path_key( (string) $er[1] ) ] );
						}
					)
				);
				$hub_detail_p = array_values(
					array_filter(
						$hub_leads_p,
						static function ( $er ) use ( $path_set ) {
							if ( ! is_array( $er ) || empty( $er[1] ) ) {
								return false;
							}
							return ! empty( $path_set[ SHAMGRCO_Collector::path_key( (string) $er[1] ) ] );
						}
					)
				);
				$map_hub_l = array();
				$map_hub_p = array();
				foreach ( $hub_detail_l as $er ) {
					$n = isset( $er[0] ) ? (string) $er[0] : '';
					if ( '' === $n ) {
						continue;
					}
					$map_hub_l[ $n ] = ( isset( $map_hub_l[ $n ] ) ? $map_hub_l[ $n ] : 0 ) + (int) ( isset( $er[3] ) ? $er[3] : 0 );
				}
				foreach ( $hub_detail_p as $er ) {
					$n = isset( $er[0] ) ? (string) $er[0] : '';
					if ( '' === $n ) {
						continue;
					}
					$map_hub_p[ $n ] = ( isset( $map_hub_p[ $n ] ) ? $map_hub_p[ $n ] : 0 ) + (int) ( isset( $er[3] ) ? $er[3] : 0 );
				}
				$ho  = max( 0, $ho - (int) SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $L28[0], $L28[1], $kpi_adj_rows, $map_hub_l, $hub_detail_l ) );
				$hop = max( 0, $hop - (int) SHAMGRCO_Profiles::kpi_adjustment_subtract( $kpi_adj_kind, $PR28[0], $PR28[1], $kpi_adj_rows, $map_hub_p, $hub_detail_p ) );
			}
			// Hub card already shows impr/clicks; mini-funnel only adds search visits + page outcomes.
			$h_cur = array(
				'sessions' => $land_l28 ? $hs : null,
				'outcomes' => $contact_l28 ? $ho : null,
			);
			$h_prv = array(
				'sessions' => $land_p28 ? $hsp : null,
				'outcomes' => $contact_p28 ? $hop : null,
			);
			$hub_row['funnel'] = class_exists( 'SHAMGRCO_Insights' )
				? SHAMGRCO_Insights::funnel_steps( $h_cur, $h_prv )
				: array( 'steps' => array(), 'note' => null );
		}
		unset( $hub_row );

		$pack_ai_ga_rows = function ( $raw ) {
			$out = array();
			foreach ( is_array( $raw ) ? $raw : array() as $r ) {
				if ( ! is_array( $r ) ) {
					continue;
				}
				$row = array(
					'source'   => isset( $r[0] ) ? $r[0] : '',
					'medium'   => isset( $r[1] ) ? $r[1] : '',
					'sessions' => isset( $r[2] ) ? (int) self::num( $r[2] ) : 0,
					'engaged'  => isset( $r[3] ) ? (int) self::num( $r[3] ) : 0,
				);
				if ( array_key_exists( 5, $r ) ) {
					$row['key_events'] = (int) self::num( $r[5] );
				}
				$out[] = $row;
			}
			return $out;
		};
		$ai_l28_raw = array();
		$ai_p28_raw = array();
		if ( ! empty( $ga['sources_l28'] ) && is_array( $ga['sources_l28'] ) ) {
			$ai_l28_raw = $pack_ai_ga_rows( $ga['sources_l28'] );
			$ai_p28_raw = $pack_ai_ga_rows( isset( $ga['sources_p28'] ) ? $ga['sources_p28'] : array() );
		}
		$ai_l28_f = class_exists( 'SHAMGRCO_Insights' )
			? SHAMGRCO_Insights::filter_ai_sources( $ai_l28_raw )
			: array();
		$ai_p28_f = class_exists( 'SHAMGRCO_Insights' )
			? SHAMGRCO_Insights::filter_ai_sources( $ai_p28_raw )
			: array();
		// Sources tab hosts ($src, ~90d) can include AI hosts that fell out of the L28 top-N cut.
		// Supplement missing hosts only (no double-count when the same source is already in L28).
		if ( class_exists( 'SHAMGRCO_Insights' ) && ! empty( $src ) ) {
			$seen_ai = array();
			foreach ( $ai_l28_f as $arow ) {
				$sk = SHAMGRCO_Insights::ai_row_source_key( $arow );
				if ( '' !== $sk ) {
					$seen_ai[ $sk ] = true;
				}
			}
			foreach ( $src as $srow ) {
				if ( ! is_array( $srow ) ) {
					continue;
				}
				$row = array(
					'source'   => isset( $srow['src'] ) ? $srow['src'] : '',
					'medium'   => isset( $srow['med'] ) ? $srow['med'] : '',
					'sessions' => isset( $srow['s'] ) ? (int) $srow['s'] : 0,
					'engaged'  => isset( $srow['e'] ) ? (int) $srow['e'] : 0,
				);
				if ( isset( $srow['k'] ) ) {
					$row['key_events'] = (int) $srow['k'];
				}
				if ( ! SHAMGRCO_Insights::is_ai_referral( $row['source'], $row['medium'] ) ) {
					continue;
				}
				$sk = SHAMGRCO_Insights::ai_row_source_key( $row );
				if ( '' === $sk || isset( $seen_ai[ $sk ] ) ) {
					continue;
				}
				$seen_ai[ $sk ] = true;
				$ai_l28_f[]     = $row;
			}
		} elseif ( empty( $ai_l28_f ) && ! empty( $src ) ) {
			foreach ( $src as $srow ) {
				if ( ! is_array( $srow ) ) {
					continue;
				}
				$row = array(
					'source'   => isset( $srow['src'] ) ? $srow['src'] : '',
					'medium'   => isset( $srow['med'] ) ? $srow['med'] : '',
					'sessions' => isset( $srow['s'] ) ? (int) $srow['s'] : 0,
					'engaged'  => isset( $srow['e'] ) ? (int) $srow['e'] : 0,
				);
				if ( isset( $srow['k'] ) ) {
					$row['key_events'] = (int) $srow['k'];
				}
				$ai_l28_f[] = $row;
			}
			if ( class_exists( 'SHAMGRCO_Insights' ) ) {
				$ai_l28_f = SHAMGRCO_Insights::filter_ai_sources( $ai_l28_f );
			}
		}
		$ai_roll = class_exists( 'SHAMGRCO_Insights' )
			? SHAMGRCO_Insights::ai_traffic_rollup( $ai_l28_f, $ai_p28_f )
			: array( 'totals' => array( 'sessions' => 0, 'engaged' => 0, 'key_events' => 0, 'prior_sessions' => null ), 'sources' => array() );
		$ai_sources = isset( $ai_roll['sources'] ) ? $ai_roll['sources'] : array();
		$ai_totals  = isset( $ai_roll['totals'] ) ? $ai_roll['totals'] : array();

		$peer_sites = array();
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$peer_model = SHAMGRCO_Profiles::read_model();
			$peer_sites = SHAMGRCO_Profiles::sanitize_peer_sites(
				( is_array( $peer_model ) && isset( $peer_model['peer_sites'] ) ) ? $peer_model['peer_sites'] : array()
			);
		}
		$serp_rows = self::serp_for_dashboard();

		// Shares for tracking_checks: raw landing (pre-slice) + channel Direct (no new GA pulls).
		$not_set_landing_share = null;
		$land_raw              = isset( $ga['landing'] ) && is_array( $ga['landing'] ) ? $ga['landing'] : array();
		if ( $land_raw ) {
			$land_sess = 0;
			$ns_sess   = 0;
			foreach ( $land_raw as $lr ) {
				$s = (int) self::num( isset( $lr[2] ) ? $lr[2] : 0 );
				$land_sess += $s;
				$lp = isset( $lr[0] ) ? strtolower( trim( (string) $lr[0] ) ) : '';
				if ( '' === $lp || '(not set)' === $lp || '(notset)' === str_replace( ' ', '', $lp ) ) {
					$ns_sess += $s;
				}
			}
			if ( $land_sess > 0 ) {
				$not_set_landing_share = $ns_sess / $land_sess;
			}
		}
		$direct_share = null;
		$ch_sess_tot  = 0;
		$direct_sess  = 0;
		foreach ( $channels as $ch_row ) {
			$cs = isset( $ch_row['s'] ) ? (int) $ch_row['s'] : 0;
			$ch_sess_tot += $cs;
			if ( isset( $ch_row['ch'] ) && 'Direct' === $ch_row['ch'] ) {
				$direct_sess += $cs;
			}
		}
		if ( $ch_sess_tot > 0 ) {
			$direct_share = $direct_sess / $ch_sess_tot;
		}

		$tracking_ctx = array(
			'gsc_clicks'            => isset( $funnel_cur['clicks'] ) ? $funnel_cur['clicks'] : null,
			'ga4_organic_sessions'  => $funnel_cur['sessions'],
			'outcome_events'        => $funnel_cur['outcomes'],
			'sessions'              => $funnel_cur['sessions'],
			'spam_hosts_count'      => is_array( $spam ) ? count( $spam ) : 0,
			'truncated'              => ! empty( $ga['organic_landing_l28_truncated'] ),
			'not_set_landing_share' => $not_set_landing_share,
			'direct_share'          => $direct_share,
			'soft_outcomes'         => $this->is_content,
		);
		if ( $this->is_purchase ) {
			$woo_blob = ( isset( $D['woo'] ) && is_array( $D['woo'] ) ) ? $D['woo'] : array();
			if ( isset( $woo_blob['last28']['orders'] ) ) {
				$tracking_ctx['woo_orders_l28'] = (int) $woo_blob['last28']['orders'];
			}
			if ( ! empty( $out_l28['has'] ) && null !== $out_l28['n'] ) {
				$tracking_ctx['ga4_purchase_events_l28'] = (int) $out_l28['n'];
			}
		}
		$tracking_checks = class_exists( 'SHAMGRCO_Insights' )
			? SHAMGRCO_Insights::tracking_checks( $tracking_ctx )
			: array();

		$path_edges_error = ! empty( $ga['path_edges_l28_error'] ) ? (string) $ga['path_edges_l28_error'] : '';
		$path_graph       = array(
			'entries'   => array(),
			'hops'      => array(),
			'next_hops' => array(),
			'abandon'   => array(),
			'top_entry' => '',
		);
		$conversion_proximity = array();
		$proximity_mode       = 'none';
		$path_edges_clean     = self::filter_edges_dead( $path_edges_raw, $dead_lookup );
		if ( class_exists( 'SHAMGRCO_Insights' ) && empty( $path_edges_error ) && $path_edges_clean ) {
			// Wider caps feed the Funnels path-flow (Sankey) chart; the AI digest re-caps hops to 10.
			$path_graph = SHAMGRCO_Insights::path_graph( $path_edges_clean, array( 'entry_cap' => 15, 'hop_cap' => 80 ) );
			// page2hub already includes home + money hub URLs (contact paths usually live on the home hub).
			$targets              = array_keys( $this->page2hub );
			$conversion_proximity = SHAMGRCO_Insights::conversion_proximity( $path_edges_clean, $targets );
			if ( $conversion_proximity ) {
				$proximity_mode = 'paths';
			}
		}
		if ( ! $conversion_proximity && class_exists( 'SHAMGRCO_Insights' ) ) {
			$excl = array_keys( $this->page2hub );
			// Same site_kind / catalog_mode needles as KPIs and hub funnels (Collector keeps leads∪purchases).
			$conversion_proximity = SHAMGRCO_Insights::conversion_pages_from_events(
				self::filter_lead_event_detail( isset( $ga['lead_events_l28'] ) ? $ga['lead_events_l28'] : array(), $out_needles ),
				array( 'exclude_paths' => $excl, 'cap' => 20 )
			);
			if ( $conversion_proximity && $dead_lookup ) {
				$conversion_proximity = array_values(
					array_filter(
						$conversion_proximity,
						static function ( $row ) use ( $dead_lookup ) {
							$pk = SHAMGRCO_Collector::path_key( isset( $row['page'] ) ? $row['page'] : '' );
							return $pk && ! isset( $dead_lookup[ $pk ] );
						}
					)
				);
			}
			if ( $conversion_proximity ) {
				$proximity_mode = 'events';
			}
		}

		if ( $dead_lookup && $landing ) {
			$landing = array_values(
				array_filter(
					$landing,
					static function ( $row ) use ( $dead_lookup ) {
						$pk = SHAMGRCO_Collector::path_key( isset( $row['lp'] ) ? $row['lp'] : '' );
						return ! $pk || ! isset( $dead_lookup[ $pk ] );
					}
				)
			);
		}

		$out = array(
			'generated' => $D['generated'], 'built' => $today->format( 'Y-m-d H:i' ), 'ranges' => $D['ranges'], 'last_day' => $last_day,
			'site' => isset( $D['site'] ) ? $D['site'] : SHAMGRCO_Settings::get( 'gsc_site' ), 'ga4_property' => isset( $D['ga4_property'] ) ? $D['ga4_property'] : SHAMGRCO_Settings::get( 'ga4_property' ),
			'site_kind' => $site_kind,
			'catalog_mode' => (bool) $catalog_mode,
			'languages' => array(
				'primary'      => isset( $lang_inv['primary'] ) ? $lang_inv['primary'] : 'en',
				'codes'        => isset( $lang_inv['codes'] ) ? array_values( (array) $lang_inv['codes'] ) : array( 'en' ),
				'multilingual' => ! empty( $lang_inv['multilingual'] ),
			),
			'kpis' => $kpis,
			'kpi_adjustments' => $kpi_adj_rows,
			'verdict' => $verdict, 'verdict_src' => $verdict_src, 'verdict_rules' => $verdict_rules,
			'weekly' => $weekly, 'monthly' => array_values( $monthly ), 'events' => $EVENTS, 'mix90' => $mix90, 'mix28' => $mix28, 'change' => $change_cmp,
			'weeks_axis' => $weeks_axis, 'topics_truncated' => ! empty( $D['topic_truncated'] ) || ! empty( $D['gsc_svc_truncated'] ), 'hubs' => $hubs_out, 'striking' => array_slice( $striking, 0, 120 ), 'conversational' => array_slice( $conversational, 0, 40 ),
			'movers' => array_slice( $movers, 0, 40 ),
			'query_changes' => array(
				'new'     => array_slice( isset( $query_changes['new'] ) ? $query_changes['new'] : array(), 0, 40 ),
				'lost'    => array_slice( isset( $query_changes['lost'] ) ? $query_changes['lost'] : array(), 0, 40 ),
				'gainers' => array_slice( isset( $query_changes['gainers'] ) ? $query_changes['gainers'] : array(), 0, 40 ),
				'losers'  => array_slice( isset( $query_changes['losers'] ) ? $query_changes['losers'] : array(), 0, 40 ),
			),
			'ctr_gaps' => array_slice( $ctr_gaps, 0, 40 ),
			'decaying_pages' => isset( $page_trends['decaying'] ) ? $page_trends['decaying'] : array(),
			'rising_pages' => isset( $page_trends['rising'] ) ? $page_trends['rising'] : array(),
			'cannibalisation' => array_slice( $cannibal, 0, 40 ),
			'funnel' => $funnel,
			'path_graph' => $path_graph,
			'conversion_proximity' => $conversion_proximity,
			'proximity_mode' => $proximity_mode,
			'path_edges_error' => $path_edges_error,
			'dead_paths' => isset( $dead_paths ) ? $dead_paths : array(),
			'tracking_checks' => $tracking_checks,
			'ai_sources' => array_slice( $ai_sources, 0, 15 ),
			'ai_totals' => $ai_totals,
			'peer_sites' => $peer_sites,
			'serp' => $serp_rows,
			'pages' => array_slice( $pages, 0, 200 ), 'channels' => $channels, 'sources' => array_slice( $src, 0, 25 ),
			'spam' => $spam, 'events_ga' => $events, 'leads_90' => $lead_90, 'landing' => $landing, 'countries' => array_slice( $countries, 0, 15 ),
			'outcome_events' => array(
				'leads'     => $outcome_leads,
				'purchases' => $outcome_purch,
				'active'    => $out_needles,
			),
			'ga4_platform_events' => $platform_events,
			'gsc_countries' => $gsc_countries,
			'devices' => isset( $D['gsc_device_l90'] ) ? $D['gsc_device_l90'] : array(),
			'kw' => $kws, 'kw_meta' => array(
				'generated'         => isset( $KW['generated'] ) ? $KW['generated'] : null,
				'trends_generated'  => SHAMGRCO_Collector::kw_trends_date( $KW ),
				'trends_configured' => class_exists( 'SHAMGRCO_Trends' ) && SHAMGRCO_Trends::configured(),
				'show_trends'       => ( class_exists( 'SHAMGRCO_Trends' ) && SHAMGRCO_Trends::configured() ) || (bool) SHAMGRCO_Collector::kw_trends_date( $KW ),
				'method'            => isset( $KW['method'] ) ? $KW['method'] : null,
				'hubs'              => isset( $KW['hubs'] ) ? $KW['hubs'] : new stdClass(),
			),
			// Profile geo body (no delimiters) for Keywords “local” filter; empty = hide checkbox.
			'regex_geo' => trim( (string) SHAMGRCO_Settings::get( 'regex_geo' ) ),
			'audit' => isset( $AUD['pages'] ) ? $AUD['pages'] : array(), 'plan' => array_values( (array) $plan ), 'changelog' => $changelog,
			'sitemaps' => isset( $D['sitemaps'] ) ? $D['sitemaps'] : array(), 'ga_errors' => $ga_errors,
			'path_status' => $path_status,
			'ai' => is_array( $ai ) ? $ai : null,
			'stats' => array( 'leads_90' => $leads_90, 'spam_s' => $spam_s, 'tot_sess' => $tot_sess, 'share_buyer' => $share_buyer, 'svc28' => $svc28, 'svcp28' => $svcp28 ),
		);
		if ( $this->is_purchase && null !== $sales_out ) {
			$out['sales'] = $sales_out;
		}
		return $out;
	}
}
