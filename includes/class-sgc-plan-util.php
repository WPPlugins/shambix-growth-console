<?php
/**
 * Pure plan / Done-Ignore helpers (no options or store I/O). Safe to unit-test offline.
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Plan_Util {

	/**
	 * Clamp freeform area to the Action plan category enum (Content…Other).
	 * Tiny alias map for known legacy labels; unknown → Other.
	 *
	 * @param string $area
	 * @return string
	 */
	public static function normalize_plan_area( $area ) {
		$raw = trim( (string) $area );
		if ( '' === $raw ) {
			return 'Other';
		}
		$allowed = array( 'Content', 'Technical', 'Conversion', 'Tracking', 'Off-site', 'Local', 'Other' );
		if ( in_array( $raw, $allowed, true ) ) {
			return $raw;
		}
		$key = strtolower( preg_replace( '/\s+/', ' ', $raw ) );
		$aliases = array(
			'off-page'        => 'Off-site',
			'offpage'         => 'Off-site',
			'off page'        => 'Off-site',
			'off site'        => 'Off-site',
			'on-page'         => 'Content',
			'onpage'          => 'Content',
			'on page'         => 'Content',
			'internal links'  => 'Content',
			'internal link'   => 'Content',
			'measure'         => 'Tracking',
		);
		if ( isset( $aliases[ $key ] ) ) {
			return $aliases[ $key ];
		}
		return 'Other';
	}

	/**
	 * Task copy that looks like a referral-spam / unwanted-referrals fix.
	 *
	 * @param string $text
	 * @return bool
	 */
	public static function looks_like_referral_spam_task( $text ) {
		$t = strtolower( trim( (string) $text ) );
		if ( '' === $t ) {
			return false;
		}
		return (bool) preg_match(
			'/referral\s*spam|spam\s*referr|unwanted\s*referr|referr.*(?:spam|filter|block|exclud)|(?:spam|filter|block|exclud).*referr|bot\s*(?:referr|traffic).*referr|referr.*bot/i',
			$t
		);
	}

	/**
	 * Looser spam-ish keywords (any language-ish Latin tokens) for host stamping when Store spam is present.
	 *
	 * @param string $text
	 * @return bool
	 */
	public static function looks_spam_ish_task( $text ) {
		$t = strtolower( trim( (string) $text ) );
		if ( '' === $t ) {
			return false;
		}
		if ( self::looks_like_referral_spam_task( $t ) ) {
			return true;
		}
		return (bool) preg_match( '/\b(?:spam|referr|referral|referer|referrer|bot)\b/i', $t );
	}

	/**
	 * Sanitize host/source strings for spam_hosts stamps.
	 *
	 * @param mixed $raw
	 * @return array<int,string>
	 */
	public static function sanitize_spam_hosts( $raw ) {
		$parts = array();
		if ( is_string( $raw ) ) {
			$parts = preg_split( '/[\s,;]+/', $raw );
		} elseif ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( $parts as $p ) {
			$host = strtolower( trim( (string) $p ) );
			$host = preg_replace( '#^https?://#', '', $host );
			$host = preg_replace( '#/.*$#', '', $host );
			$host = preg_replace( '/[^a-z0-9.\-_]/', '', $host );
			$host = trim( $host, '.-_' );
			if ( '' === $host || isset( $seen[ $host ] ) || strlen( $host ) > 191 ) {
				continue;
			}
			if ( ! preg_match( '/[a-z0-9]/', $host ) ) {
				continue;
			}
			$seen[ $host ] = true;
			$out[]         = $host;
			if ( count( $out ) >= 40 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Hosts to stamp: current spam[].src plus domain-like tokens from task text.
	 *
	 * @param string $task_text
	 * @param array  $spam_rows Dashboard spam rows.
	 * @return array<int,string>
	 */
	public static function collect_spam_hosts_for_stamp( $task_text, $spam_rows = array() ) {
		$hosts = array();
		foreach ( (array) $spam_rows as $s ) {
			if ( is_array( $s ) && ! empty( $s['src'] ) ) {
				$hosts[] = (string) $s['src'];
			} elseif ( is_string( $s ) && '' !== $s ) {
				$hosts[] = $s;
			}
		}
		$text = (string) $task_text;
		if ( '' !== $text && preg_match_all( '/\b([a-z0-9](?:[a-z0-9\-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?)+)\b/i', $text, $m ) ) {
			foreach ( $m[1] as $h ) {
				$hosts[] = $h;
			}
		}
		return self::sanitize_spam_hosts( $hosts );
	}

	/**
	 * Union of spam_hosts from done/ignored map rows.
	 *
	 * @param array $done
	 * @param array $ignored
	 * @return array<int,string>
	 */
	public static function stamped_spam_hosts( $done, $ignored ) {
		$hosts = array();
		foreach ( array( $done, $ignored ) as $map ) {
			foreach ( (array) $map as $row ) {
				if ( ! is_array( $row ) || empty( $row['spam_hosts'] ) ) {
					continue;
				}
				foreach ( self::sanitize_spam_hosts( $row['spam_hosts'] ) as $h ) {
					$hosts[] = $h;
				}
			}
		}
		return self::sanitize_spam_hosts( $hosts );
	}

	/**
	 * True when the user marked a referral-spam task Done or Ignored (historical GA rows may remain).
	 *
	 * @param array $done
	 * @param array $ignored
	 * @param array $plan
	 * @return bool
	 */
	public static function referral_spam_acknowledged( $done, $ignored, $plan = array() ) {
		if ( self::stamped_spam_hosts( $done, $ignored ) ) {
			return true;
		}
		foreach ( self::done_list( $done, $plan ) as $row ) {
			if ( self::looks_like_referral_spam_task( isset( $row['task'] ) ? $row['task'] : '' ) ) {
				return true;
			}
		}
		foreach ( self::ignored_list( $ignored, $plan ) as $row ) {
			if ( self::looks_like_referral_spam_task( isset( $row['task'] ) ? $row['task'] : '' ) ) {
				return true;
			}
		}
		foreach ( self::merge_user_status( $plan, $done, $ignored ) as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			$st = isset( $t['status'] ) ? (string) $t['status'] : '';
			if ( ( 'done' === $st || 'ignored' === $st ) && self::looks_like_referral_spam_task( isset( $t['task'] ) ? $t['task'] : '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * True when a verdict/finding message is about referral spam / unwanted referrals.
	 *
	 * @param string $msg
	 * @return bool
	 */
	public static function is_referral_spam_verdict_msg( $msg ) {
		return (bool) preg_match( '/referral\s*spam|unwanted\s*referr|bot traffic|spam from /i', (string) $msg );
	}

	/**
	 * Drop referral-spam findings from a verdict list (rules or AI).
	 *
	 * @param array $rows
	 * @return array
	 */
	public static function filter_spam_verdicts( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$rows,
				function ( $v ) {
					$msg = is_array( $v ) && isset( $v['msg'] ) ? (string) $v['msg'] : ( is_string( $v ) ? $v : '' );
					return ! self::is_referral_spam_verdict_msg( $msg );
				}
			)
		);
	}

	/**
	 * In-memory: hide referral-spam pollution when the user already handled it (Done or Ignore).
	 * Does not change stored JSON; call on read (iframe + digest). Idempotent.
	 *
	 * @param array $d       dashboard payload (by ref)
	 * @param array $done    plan_done map
	 * @param array $ignored plan_ignored map
	 * @param array $plan    action plan rows (optional; improves task-text matching)
	 * @return bool whether spam was suppressed
	 */
	public static function apply_referral_spam_ack( &$d, $done = array(), $ignored = array(), $plan = array() ) {
		if ( ! is_array( $d ) ) {
			return false;
		}
		if ( ! $plan && isset( $d['plan'] ) && is_array( $d['plan'] ) ) {
			$plan = $d['plan'];
		}
		if ( ! self::referral_spam_acknowledged( $done, $ignored, $plan ) ) {
			unset( $d['spam_acknowledged'] );
			return false;
		}
		$text_ack = false;
		foreach ( array_merge( self::done_list( $done, $plan ), self::ignored_list( $ignored, $plan ) ) as $row ) {
			if ( self::looks_like_referral_spam_task( isset( $row['task'] ) ? $row['task'] : '' ) ) {
				$text_ack = true;
				break;
			}
		}
		if ( ! $text_ack ) {
			foreach ( self::merge_user_status( $plan, $done, $ignored ) as $t ) {
				if ( ! is_array( $t ) ) {
					continue;
				}
				$st = isset( $t['status'] ) ? (string) $t['status'] : '';
				if ( ( 'done' === $st || 'ignored' === $st ) && self::looks_like_referral_spam_task( isset( $t['task'] ) ? $t['task'] : '' ) ) {
					$text_ack = true;
					break;
				}
			}
		}
		$stamped = self::stamped_spam_hosts( $done, $ignored );
		$clear   = array();
		if ( $text_ack ) {
			foreach ( isset( $d['spam'] ) ? (array) $d['spam'] : array() as $s ) {
				if ( is_array( $s ) && ! empty( $s['src'] ) ) {
					$clear[ (string) $s['src'] ] = true;
				}
			}
		}
		foreach ( $stamped as $h ) {
			$clear[ $h ] = true;
		}
		if ( $text_ack || ! $stamped ) {
			$d['spam'] = array();
			if ( isset( $d['stats'] ) && is_array( $d['stats'] ) ) {
				$d['stats']['spam_s'] = 0;
			}
		} else {
			$d['spam'] = array_values(
				array_filter(
					isset( $d['spam'] ) ? (array) $d['spam'] : array(),
					function ( $s ) use ( $clear ) {
						return empty( $s['src'] ) || empty( $clear[ (string) $s['src'] ] );
					}
				)
			);
			if ( isset( $d['stats'] ) && is_array( $d['stats'] ) ) {
				$sum = 0;
				foreach ( $d['spam'] as $s ) {
					$sum += isset( $s['s'] ) ? (int) $s['s'] : 0;
				}
				$d['stats']['spam_s'] = $sum;
			}
		}
		$d['spam_acknowledged'] = true;
		if ( $clear && ! empty( $d['sources'] ) && is_array( $d['sources'] ) ) {
			$d['sources'] = array_values(
				array_filter(
					$d['sources'],
					function ( $s ) use ( $clear ) {
						return empty( $s['src'] ) || empty( $clear[ (string) $s['src'] ] );
					}
				)
			);
		}
		if ( ( $text_ack || $stamped ) && ! empty( $d['channels'] ) && is_array( $d['channels'] ) ) {
			foreach ( $d['channels'] as &$ch ) {
				if ( ! is_array( $ch ) ) {
					continue;
				}
				$sp = isset( $ch['spam'] ) ? (int) $ch['spam'] : 0;
				if ( $sp > 0 && isset( $ch['s'] ) ) {
					$ch['s'] = max( 0, (int) $ch['s'] - $sp );
				}
				unset( $ch['spam'] );
			}
			unset( $ch );
		}
		if ( ! empty( $d['verdict_rules'] ) && is_array( $d['verdict_rules'] ) ) {
			$d['verdict_rules'] = self::filter_spam_verdicts( $d['verdict_rules'] );
		}
		if ( ! empty( $d['verdict'] ) && is_array( $d['verdict'] ) ) {
			$d['verdict'] = self::filter_spam_verdicts( $d['verdict'] );
		}
		if ( ! empty( $d['ai']['verdict'] ) && is_array( $d['ai']['verdict'] ) ) {
			$d['ai']['verdict'] = self::filter_spam_verdicts( $d['ai']['verdict'] );
		}
		return true;
	}

	/** Whether a plan_done value counts as Done. */
	public static function tick_on( $v ) {
		if ( is_array( $v ) ) {
			return ! empty( $v['at'] ) || ! empty( $v );
		}
		return (bool) $v;
	}

	/** Whether a plan_ignored value counts as ignored. */
	public static function ignore_on( $v ) {
		if ( is_array( $v ) ) {
			return ! empty( $v['at'] ) || isset( $v['reason'] ) || ! empty( $v['task'] ) || ! empty( $v );
		}
		if ( is_string( $v ) ) {
			return '' !== $v;
		}
		return true === $v || 1 === $v || '1' === $v;
	}

	/**
	 * Normalize a done map for storage: {at[, task][, note][, spam_hosts]} kept; legacy true kept as true; false/empty omitted.
	 *
	 * @param array $done
	 * @return array
	 */
	public static function normalize_done_map( $done ) {
		$out = array();
		foreach ( (array) $done as $k => $v ) {
			$k = (string) $k;
			if ( is_array( $v ) && ! empty( $v['at'] ) ) {
				$row = array( 'at' => (string) $v['at'] );
				if ( ! empty( $v['task'] ) && is_scalar( $v['task'] ) ) {
					$row['task'] = (string) $v['task'];
				}
				if ( ! empty( $v['note'] ) && is_scalar( $v['note'] ) ) {
					$row['note'] = trim( (string) $v['note'] );
				}
				if ( ! empty( $v['spam_hosts'] ) ) {
					$hosts = self::sanitize_spam_hosts( $v['spam_hosts'] );
					if ( $hosts ) {
						$row['spam_hosts'] = $hosts;
					}
				}
				$out[ $k ] = $row;
			} elseif ( true === $v || 1 === $v || '1' === $v ) {
				$out[ $k ] = true;
			}
		}
		return $out;
	}

	/**
	 * Force plan row status from user maps (ignore wins over done).
	 *
	 * @param array $plan
	 * @param array $done
	 * @param array $ignored
	 * @return array
	 */
	public static function merge_user_status( $plan, $done, $ignored ) {
		$out = array();
		foreach ( (array) $plan as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			$id = isset( $t['id'] ) ? (string) $t['id'] : '';
			if ( $id && self::ignore_on( isset( $ignored[ $id ] ) ? $ignored[ $id ] : null ) ) {
				$ign               = $ignored[ $id ];
				$t['status']       = 'ignored';
				$t['ignore_reason'] = is_array( $ign ) && isset( $ign['reason'] ) ? (string) $ign['reason'] : ( is_string( $ign ) ? $ign : '' );
			} elseif ( $id && self::tick_on( isset( $done[ $id ] ) ? $done[ $id ] : null ) ) {
				$t['status'] = 'done';
				unset( $t['ignore_reason'] );
			}
			$out[] = $t;
		}
		return $out;
	}

	/**
	 * In-memory plan for UI: merge statuses + orphan rows for map ids not on Claude's plan.
	 *
	 * @param array $plan
	 * @param array $done
	 * @param array $ignored
	 * @return array
	 */
	public static function plan_with_user_state( $plan, $done, $ignored ) {
		$merged = self::merge_user_status( $plan, $done, $ignored );
		$seen   = array();
		foreach ( $merged as $t ) {
			if ( ! empty( $t['id'] ) ) {
				$seen[ (string) $t['id'] ] = 1;
			}
		}
		foreach ( (array) $ignored as $id => $ign ) {
			$id = (string) $id;
			if ( ! $id || isset( $seen[ $id ] ) || ! self::ignore_on( $ign ) ) {
				continue;
			}
			$task = is_array( $ign ) && ! empty( $ign['task'] ) ? (string) $ign['task'] : '';
			if ( '' === $task ) {
				continue;
			}
			$merged[] = array(
				'id'            => $id,
				'phase'         => 'This week',
				'area'          => '',
				'task'          => $task,
				'impact'        => 'Medium',
				'status'        => 'ignored',
				'ignore_reason' => is_array( $ign ) && isset( $ign['reason'] ) ? (string) $ign['reason'] : '',
			);
			$seen[ $id ] = 1;
		}
		foreach ( (array) $done as $id => $tick ) {
			$id = (string) $id;
			if ( ! $id || isset( $seen[ $id ] ) || ! self::tick_on( $tick ) ) {
				continue;
			}
			if ( self::ignore_on( isset( $ignored[ $id ] ) ? $ignored[ $id ] : null ) ) {
				continue;
			}
			$task = is_array( $tick ) && ! empty( $tick['task'] ) ? (string) $tick['task'] : '';
			if ( '' === $task ) {
				continue;
			}
			$merged[] = array(
				'id'     => $id,
				'phase'  => 'This week',
				'area'   => '',
				'task'   => $task,
				'impact' => 'Medium',
				'status' => 'done',
			);
			$seen[ $id ] = 1;
		}
		return $merged;
	}

	/**
	 * Map-first ignored list for Claude digest (includes orphans not on current plan).
	 *
	 * @param array $ignored
	 * @param array $plan
	 * @return array[]
	 */
	public static function ignored_list( $ignored, $plan = array() ) {
		$by_id = array();
		foreach ( (array) $plan as $t ) {
			if ( is_array( $t ) && ! empty( $t['id'] ) ) {
				$by_id[ (string) $t['id'] ] = $t;
			}
		}
		$out = array();
		foreach ( (array) $ignored as $id => $ign ) {
			$id = (string) $id;
			if ( ! $id || ! self::ignore_on( $ign ) ) {
				continue;
			}
			$task = '';
			if ( is_array( $ign ) && ! empty( $ign['task'] ) ) {
				$task = (string) $ign['task'];
			} elseif ( isset( $by_id[ $id ]['task'] ) ) {
				$task = (string) $by_id[ $id ]['task'];
			}
			$row = array(
				'id'     => $id,
				'task'   => $task,
				'reason' => is_array( $ign ) && isset( $ign['reason'] ) ? (string) $ign['reason'] : ( is_string( $ign ) ? $ign : '' ),
				'at'     => is_array( $ign ) && isset( $ign['at'] ) ? $ign['at'] : null,
			);
			if ( is_array( $ign ) && ! empty( $ign['spam_hosts'] ) ) {
				$hosts = self::sanitize_spam_hosts( $ign['spam_hosts'] );
				if ( $hosts ) {
					$row['spam_hosts'] = $hosts;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Map-first done list for Claude digest (includes orphans not on current plan).
	 *
	 * @param array $done
	 * @param array $plan
	 * @return array[]
	 */
	public static function done_list( $done, $plan = array() ) {
		$by_id = array();
		foreach ( (array) $plan as $t ) {
			if ( is_array( $t ) && ! empty( $t['id'] ) ) {
				$by_id[ (string) $t['id'] ] = $t;
			}
		}
		$out = array();
		foreach ( (array) $done as $id => $tick ) {
			$id = (string) $id;
			if ( ! $id || ! self::tick_on( $tick ) ) {
				continue;
			}
			$task = '';
			if ( is_array( $tick ) && ! empty( $tick['task'] ) ) {
				$task = (string) $tick['task'];
			} elseif ( isset( $by_id[ $id ]['task'] ) ) {
				$task = (string) $by_id[ $id ]['task'];
			}
			$row = array(
				'id'   => $id,
				'task' => $task,
				'note' => is_array( $tick ) && isset( $tick['note'] ) ? (string) $tick['note'] : '',
				'at'   => is_array( $tick ) && isset( $tick['at'] ) ? $tick['at'] : null,
			);
			if ( is_array( $tick ) && ! empty( $tick['spam_hosts'] ) ) {
				$hosts = self::sanitize_spam_hosts( $tick['spam_hosts'] );
				if ( $hosts ) {
					$row['spam_hosts'] = $hosts;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Overview Shipped rows from plan + Done map + ignores (includes done-map orphans with task).
	 *
	 * @param array  $plan
	 * @param array  $done
	 * @param array  $ignored
	 * @param string $today Y-m-d fallback for legacy bool / status-only done
	 * @return array[] [ ['d'=>…,'t'=>…], … ] newest first
	 */
	public static function shipped_rows( $plan, $done, $ignored, $today ) {
		$out  = array();
		$seen = array();
		foreach ( (array) $plan as $t ) {
			$id = isset( $t['id'] ) ? (string) $t['id'] : '';
			if ( ! $id || self::ignore_on( isset( $ignored[ $id ] ) ? $ignored[ $id ] : null ) ) {
				continue;
			}
			$tick    = isset( $done[ $id ] ) ? $done[ $id ] : null;
			$is_done = self::tick_on( $tick ) || ( isset( $t['status'] ) && 'done' === $t['status'] );
			if ( ! $is_done ) {
				continue;
			}
			$at = $today;
			if ( is_array( $tick ) && ! empty( $tick['at'] ) ) {
				$at = (string) $tick['at'];
			}
			$text = isset( $t['task'] ) ? trim( (string) $t['task'] ) : '';
			if ( '' === $text && is_array( $tick ) && ! empty( $tick['task'] ) ) {
				$text = trim( (string) $tick['task'] );
			}
			if ( '' === $text ) {
				continue;
			}
			$row = array(
				'd'  => $at,
				't'  => $text,
				'id' => $id,
			);
			if ( ! empty( $t['page'] ) ) {
				$row['page'] = (string) $t['page'];
			}
			$out[]       = $row;
			$seen[ $id ] = 1;
		}
		foreach ( (array) $done as $id => $tick ) {
			$id = (string) $id;
			if ( ! $id || isset( $seen[ $id ] ) || ! self::tick_on( $tick ) ) {
				continue;
			}
			if ( self::ignore_on( isset( $ignored[ $id ] ) ? $ignored[ $id ] : null ) ) {
				continue;
			}
			$task = is_array( $tick ) && ! empty( $tick['task'] ) ? trim( (string) $tick['task'] ) : '';
			if ( '' === $task ) {
				continue;
			}
			$at = $today;
			if ( is_array( $tick ) && ! empty( $tick['at'] ) ) {
				$at = (string) $tick['at'];
			}
			$row = array(
				'd'  => $at,
				't'  => $task,
				'id' => $id,
			);
			if ( is_array( $tick ) && ! empty( $tick['page'] ) ) {
				$row['page'] = (string) $tick['page'];
			}
			$out[]       = $row;
			$seen[ $id ] = 1;
		}
		usort(
			$out,
			function ( $a, $b ) {
				$c = strcmp( $b['d'], $a['d'] );
				return 0 !== $c ? $c : strcmp( $a['id'], $b['id'] );
			}
		);
		// Keep id (and optional page/impact) for Done impact chips — do not strip to {d,t} only.
		return array_values( $out );
	}

	/**
	 * Profile id rules (mirrors SHAMGRCO_Profiles::sanitize_id without needing the class).
	 * Callers that have WordPress should prefer sanitize_key first.
	 */
	public static function sanitize_profile_id( $id ) {
		$id = strtolower( (string) $id );
		$id = preg_replace( '/[^a-z0-9_\-]/', '', $id );
		if ( '' === $id || false !== strpos( $id, '..' ) ) {
			return '';
		}
		return $id;
	}

	/**
	 * Sanitize owner KPI test-exclusion rows (leads/purchases). Pure; no I/O.
	 *
	 * @param mixed $rows
	 * @return array<int,array{id:string,kind:string,from:string,to:string,count:int,reason:string,at:string,events:array<int,string>}>
	 */
	public static function sanitize_kpi_adjustments( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		$seen = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$kind = isset( $r['kind'] ) ? strtolower( trim( (string) $r['kind'] ) ) : '';
			if ( ! in_array( $kind, array( 'leads', 'purchases' ), true ) ) {
				continue;
			}
			$from = self::sanitize_ymd( isset( $r['from'] ) ? $r['from'] : '' );
			$to   = self::sanitize_ymd( isset( $r['to'] ) ? $r['to'] : '' );
			if ( ! $from || ! $to ) {
				continue;
			}
			if ( $from > $to ) {
				$tmp  = $from;
				$from = $to;
				$to   = $tmp;
			}
			$count = isset( $r['count'] ) ? (int) $r['count'] : 0;
			if ( $count < 1 ) {
				continue;
			}
			if ( $count > 100000 ) {
				$count = 100000;
			}
			$reason = isset( $r['reason'] ) ? trim( (string) $r['reason'] ) : '';
			$reason = preg_replace( '/\s+/u', ' ', $reason );
			if ( function_exists( 'sanitize_text_field' ) ) {
				$reason = sanitize_text_field( $reason );
			}
			if ( strlen( $reason ) > 200 ) {
				$reason = substr( $reason, 0, 200 );
			}
			$events = self::sanitize_kpi_event_names( isset( $r['events'] ) ? $r['events'] : array() );
			$pages  = self::sanitize_kpi_pages( isset( $r['pages'] ) ? $r['pages'] : array() );
			$ev_fp  = $events ? implode( ',', $events ) : '';
			$pg_fp  = $pages ? implode( ',', $pages ) : '';
			$id     = isset( $r['id'] ) ? strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $r['id'] ) ) : '';
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = substr( md5( $kind . '|' . $from . '|' . $to . '|' . $count . '|' . $reason . '|' . $ev_fp . '|' . $pg_fp ), 0, 12 );
			}
			$seen[ $id ] = true;
			$at = isset( $r['at'] ) ? trim( (string) $r['at'] ) : '';
			if ( '' === $at ) {
				$at = gmdate( 'Y-m-d H:i:s' );
			} elseif ( function_exists( 'sanitize_text_field' ) ) {
				$at = sanitize_text_field( $at );
			}
			$out[] = array(
				'id'     => $id,
				'kind'   => $kind,
				'from'   => $from,
				'to'     => $to,
				'count'  => $count,
				'reason' => $reason,
				'at'     => $at,
				'events' => $events,
				'pages'  => $pages,
			);
			if ( count( $out ) >= 50 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Normalize event name list from array or comma-separated string.
	 *
	 * @param mixed $raw
	 * @param int   $max Max names (KPI exclusions default 20; Settings outcomes use 50).
	 * @return array<int,string>
	 */
	public static function sanitize_event_name_list( $raw, $max = 20 ) {
		$max   = max( 1, (int) $max );
		$parts = array();
		if ( is_string( $raw ) ) {
			$parts = preg_split( '/\s*,\s*/', $raw );
		} elseif ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( $parts as $p ) {
			$name = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $p ) );
			if ( '' === $name || isset( $seen[ $name ] ) ) {
				continue;
			}
			if ( strlen( $name ) > 64 ) {
				$name = substr( $name, 0, 64 );
			}
			$seen[ $name ] = true;
			$out[]         = $name;
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * KPI exclusion event names (cap 20).
	 *
	 * @param mixed $raw
	 * @return array<int,string>
	 */
	public static function sanitize_kpi_event_names( $raw ) {
		return self::sanitize_event_name_list( $raw, 20 );
	}

	/**
	 * Sanitize publish_report.funnel_read (summary + per-step status/note).
	 * Steps keys limited to clicks|sessions|outcomes; status good|watch|fix|early.
	 *
	 * @param mixed $raw
	 * @return array{summary:string,steps:object}|null
	 */
	public static function sanitize_funnel_read( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$clean = static function ( $s ) {
			$s = trim( (string) $s );
			if ( function_exists( 'sanitize_textarea_field' ) ) {
				return sanitize_textarea_field( $s );
			}
			return $s;
		};
		$fr_steps  = array();
		$fr_status = array( 'good', 'watch', 'fix', 'early' );
		if ( isset( $raw['steps'] ) && is_array( $raw['steps'] ) ) {
			foreach ( array( 'clicks', 'sessions', 'outcomes' ) as $sk ) {
				if ( empty( $raw['steps'][ $sk ] ) || ! is_array( $raw['steps'][ $sk ] ) ) {
					continue;
				}
				$st   = $raw['steps'][ $sk ];
				$note = ( isset( $st['note'] ) && is_scalar( $st['note'] ) ) ? $clean( $st['note'] ) : '';
				$stat = ( isset( $st['status'] ) && in_array( $st['status'], $fr_status, true ) ) ? $st['status'] : '';
				if ( '' === $note && '' === $stat ) {
					continue;
				}
				$fr_steps[ $sk ] = array( 'status' => $stat, 'note' => $note );
			}
		}
		$fr_summary = ( isset( $raw['summary'] ) && is_scalar( $raw['summary'] ) ) ? $clean( $raw['summary'] ) : '';
		if ( '' === $fr_summary && ! $fr_steps ) {
			return null;
		}
		return array(
			'summary' => $fr_summary,
			'steps'   => (object) $fr_steps,
		);
	}

	/**
	 * Single GA4 event name sanitized (empty if invalid).
	 *
	 * @param string $name
	 * @return string
	 */
	public static function sanitize_ga4_event_name( $name ) {
		$list = self::sanitize_event_name_list( array( $name ), 1 );
		return isset( $list[0] ) ? $list[0] : '';
	}

	/**
	 * Exact membership after sanitize of $name.
	 *
	 * @param string   $name
	 * @param string[] $list
	 * @return bool
	 */
	public static function ga4_event_name_in_list( $name, $list ) {
		$n = self::sanitize_ga4_event_name( $name );
		if ( '' === $n ) {
			return false;
		}
		foreach ( (array) $list as $x ) {
			if ( $n === self::sanitize_ga4_event_name( $x ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * GA4 automatic / enhanced / recommended event names (Custom chip SoT).
	 * Site customs (mailto_click, submit_lead_form, …) are not listed.
	 *
	 * @return array<string,true> name => true
	 */
	public static function ga4_platform_events() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$names = array(
			'ad_impression', 'add_payment_info', 'add_shipping_info', 'add_to_cart', 'add_to_wishlist',
			'begin_checkout', 'click', 'close_convert_lead', 'close_unconvert_lead', 'earn_virtual_currency',
			'exception', 'file_download', 'first_open', 'first_visit', 'form_start', 'form_submit',
			'generate_lead', 'in_app_purchase', 'join_group', 'level_end', 'level_start', 'level_up',
			'login', 'page_view', 'post_score', 'purchase', 'qualify_lead', 'refund', 'remove_from_cart',
			'screen_view', 'scroll', 'search', 'select_content', 'select_item', 'select_promotion',
			'session_start', 'share', 'sign_up', 'spend_virtual_currency', 'tutorial_begin', 'tutorial_complete',
			'unlock_achievement', 'user_engagement', 'video_complete', 'video_progress', 'video_start',
			'view_cart', 'view_item', 'view_item_list', 'view_promotion', 'view_search_results',
			'ecommerce_purchase',
		);
		$map = array();
		foreach ( $names as $n ) {
			$map[ $n ] = true;
		}
		return $map;
	}

	/**
	 * Bootstrap lead outcome names (before/until first Refresh merge).
	 *
	 * @return string[]
	 */
	public static function ga4_seed_leads() {
		return array(
			'generate_lead',
			'form_submit',
			'qualify_lead',
			'submit_lead_form',
			'mailto_click',
			'wpforms_submit',
			'contact',
			'tel_click',
			'phone_click',
			'contact_link_click',
			'whatsapp_click',
		);
	}

	/**
	 * Bootstrap purchase outcome names (purchase / ecommerce_purchase / add_to_cart).
	 *
	 * @return string[]
	 */
	public static function ga4_seed_purchases() {
		return array( 'purchase', 'ecommerce_purchase', 'add_to_cart' );
	}

	/**
	 * Classify one seen GA4 event name into leads|purchases|null (ignore).
	 * Order: suppressed → purchase-like → platform drop → seed leads / custom.
	 *
	 * @param string   $name
	 * @param string[] $suppressed
	 * @return string|null 'leads'|'purchases'|null
	 */
	public static function classify_ga4_outcome_event( $name, $suppressed = array() ) {
		$n = self::sanitize_ga4_event_name( $name );
		if ( '' === $n ) {
			return null;
		}
		if ( self::ga4_event_name_in_list( $n, $suppressed ) ) {
			return null;
		}
		$seeds_p = self::ga4_seed_purchases();
		if ( self::ga4_event_name_in_list( $n, $seeds_p ) || preg_match( '/purchase|ecommerce|add_to_cart/', $n ) ) {
			return 'purchases';
		}
		$platform = self::ga4_platform_events();
		$seeds_l  = self::ga4_seed_leads();
		if ( isset( $platform[ $n ] ) && ! self::ga4_event_name_in_list( $n, $seeds_l ) ) {
			return null;
		}
		if ( self::ga4_event_name_in_list( $n, $seeds_l ) ) {
			return 'leads';
		}
		// Unknown custom events join the lead/goal list automatically only when the name itself reads
		// like a conversion (form submit, lead, email, phone, WhatsApp, signup, booking...). Interest
		// signals (CTA clicks, views, reads, shares) stay out; the owner can still add them in Settings.
		if ( ! isset( $platform[ $n ] ) && self::ga4_is_conversion_event_name( $n ) ) {
			return 'leads';
		}
		return null;
	}

	/**
	 * Whether a custom event name reads like a conversion (enquiry, signup, booking), not interest or navigation.
	 * Matches whole name segments, so 'newsletter_signup' and 'audit_request_submit' qualify while
	 * 'service_cta_click', 'read_article' and 'share_whatsapp' do not.
	 *
	 * @param string $n Sanitized event name.
	 * @return bool
	 */
	public static function ga4_is_conversion_event_name( $n ) {
		$n = (string) $n;
		if ( preg_match( '/(^|_)(view|views|read|scroll|open|impression|share|cta|nav|menu)(_|$)/', $n ) ) {
			return false;
		}
		return (bool) preg_match( '/(^|_)(lead|leads|submit|submission|mailto|email|whatsapp|tel|phone|call|enquiry|inquiry|quote|signup|subscribe|subscription|newsletter|register|registration|booking|appointment|reservation|demo|trial)(_|$)/', $n );
	}

	/**
	 * Owner edit of outcome lists: removed names → suppressed; re-added → un-suppress.
	 *
	 * @param string[]     $old_leads
	 * @param string[]     $old_purch
	 * @param mixed        $leads_raw New leads (string or array).
	 * @param mixed        $purch_raw New purchases.
	 * @param string[]     $old_supp
	 * @return array{leads:string[],purchases:string[],suppressed:string[]}
	 */
	public static function ga4_outcome_apply_list_edit( $old_leads, $old_purch, $leads_raw, $purch_raw, $old_supp = array() ) {
		$new_leads = self::sanitize_event_name_list( $leads_raw, 50 );
		$new_purch = self::sanitize_event_name_list( $purch_raw, 50 );
		$old_leads = self::sanitize_event_name_list( $old_leads, 50 );
		$old_purch = self::sanitize_event_name_list( $old_purch, 50 );
		$supp      = array_fill_keys( self::sanitize_event_name_list( $old_supp, 100 ), true );
		foreach ( array_diff( $old_leads, $new_leads ) as $gone ) {
			$supp[ $gone ] = true;
		}
		foreach ( array_diff( $old_purch, $new_purch ) as $gone ) {
			$supp[ $gone ] = true;
		}
		foreach ( array_merge( $new_leads, $new_purch ) as $keep ) {
			unset( $supp[ $keep ] );
		}
		return array(
			'leads'      => $new_leads,
			'purchases'  => $new_purch,
			'suppressed' => array_keys( $supp ),
		);
	}

	/**
	 * Whether a dated lead_events row should be kept (Collector keep-list).
	 *
	 * @param string   $name
	 * @param string[] $settings_leads
	 * @param string[] $settings_purchases
	 * @param string[] $suppressed
	 * @return bool
	 */
	public static function ga4_outcome_keep_event( $name, $settings_leads = array(), $settings_purchases = array(), $suppressed = array() ) {
		$n = self::sanitize_ga4_event_name( $name );
		if ( '' === $n ) {
			return false;
		}
		if ( $suppressed && self::ga4_event_name_in_list( $n, $suppressed ) ) {
			return false;
		}
		if ( self::ga4_event_name_in_list( $n, self::ga4_seed_leads() )
			|| self::ga4_event_name_in_list( $n, self::ga4_seed_purchases() )
			|| self::ga4_event_name_in_list( $n, $settings_leads )
			|| self::ga4_event_name_in_list( $n, $settings_purchases ) ) {
			return true;
		}
		$platform = self::ga4_platform_events();
		return ! isset( $platform[ $n ] );
	}

	/**
	 * Normalize page paths for KPI exclusions (comma-separated string or array).
	 *
	 * @param mixed $raw
	 * @return array<int,string>
	 */
	public static function sanitize_kpi_pages( $raw ) {
		$parts = array();
		if ( is_string( $raw ) ) {
			$parts = preg_split( '/\s*,\s*/', $raw );
		} elseif ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( $parts as $p ) {
			$p = trim( (string) $p );
			if ( '' === $p ) {
				continue;
			}
			if ( class_exists( 'SHAMGRCO_Collector' ) ) {
				$p = SHAMGRCO_Collector::path_key( $p );
			} else {
				$p = preg_replace( '~[?#].*$~', '', $p );
				if ( '' === $p || '/' === $p ) {
					$p = '/';
				} else {
					if ( '/' !== $p[0] ) {
						$p = '/' . $p;
					}
					if ( '/' !== substr( $p, -1 ) ) {
						$p .= '/';
					}
				}
			}
			if ( isset( $seen[ $p ] ) ) {
				continue;
			}
			if ( strlen( $p ) > 512 ) {
				$p = substr( $p, 0, 512 );
			}
			$seen[ $p ] = true;
			$out[]      = $p;
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * GA4 `date` dimension (YYYYMMDD) or Y-m-d → Y-m-d.
	 *
	 * @param mixed $raw
	 * @return string
	 */
	public static function sanitize_ga4_date( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '/^\d{8}$/', $raw ) ) {
			return sprintf( '%04d-%02d-%02d', (int) substr( $raw, 0, 4 ), (int) substr( $raw, 4, 2 ), (int) substr( $raw, 6, 2 ) );
		}
		return self::sanitize_ymd( $raw );
	}

	/**
	 * Sum GA4 lead-event detail rows matching exclusion filters within the KPI window.
	 *
	 * @param array<int,string> $events       Lowercase event names (empty = any).
	 * @param array<int,string> $pages        Normalized paths (empty = any).
	 * @param string            $adj_from     Y-m-d
	 * @param string            $adj_to       Y-m-d
	 * @param string            $w0           Y-m-d
	 * @param string            $w1           Y-m-d
	 * @param array             $detail_rows  [eventName, pagePath, date, eventCount]
	 * @return int
	 */
	public static function kpi_detail_match_sum( $events, $pages, $adj_from, $adj_to, $w0, $w1, $detail_rows ) {
		$d0 = max( $adj_from, $w0 );
		$d1 = min( $adj_to, $w1 );
		if ( $d0 > $d1 || ! is_array( $detail_rows ) ) {
			return 0;
		}
		$match = 0;
		foreach ( $detail_rows as $dr ) {
			if ( ! is_array( $dr ) || count( $dr ) < 4 ) {
				continue;
			}
			$name = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $dr[0] ) );
			if ( '' === $name ) {
				continue;
			}
			if ( $events && ! in_array( $name, $events, true ) ) {
				continue;
			}
			$path_raw = isset( $dr[1] ) ? $dr[1] : '';
			$path     = self::sanitize_kpi_pages( array( $path_raw ) );
			$path     = $path ? $path[0] : '';
			if ( $pages && ! in_array( $path, $pages, true ) ) {
				continue;
			}
			$ymd = self::sanitize_ga4_date( isset( $dr[2] ) ? $dr[2] : '' );
			if ( ! $ymd || $ymd < $d0 || $ymd > $d1 ) {
				continue;
			}
			$match += (int) ( isset( $dr[3] ) ? $dr[3] : 0 );
		}
		return $match;
	}

	/**
	 * Sum adjustment counts whose [from,to] intersects [w0,w1] for kind.
	 * When a row has events and $event_counts is provided, subtract min(count, matching_sum).
	 *
	 * @param string     $kind          leads|purchases
	 * @param string     $w0            Y-m-d
	 * @param string     $w1            Y-m-d
	 * @param array      $rows          Sanitized (or raw) adjustment rows.
	 * @param array|null $event_counts  Optional lowercase eventName => count for the window.
	 * @param array|null $event_detail_rows Optional [eventName, pagePath, date, eventCount] rows for the window.
	 * @return int
	 */
	public static function kpi_adjustment_subtract( $kind, $w0, $w1, $rows, $event_counts = null, $event_detail_rows = null ) {
		$kind = ( 'purchases' === $kind ) ? 'purchases' : 'leads';
		$w0   = self::sanitize_ymd( $w0 );
		$w1   = self::sanitize_ymd( $w1 );
		if ( ! $w0 || ! $w1 ) {
			return 0;
		}
		if ( $w0 > $w1 ) {
			$tmp = $w0;
			$w0  = $w1;
			$w1  = $tmp;
		}
		if ( ! is_array( $rows ) ) {
			return 0;
		}
		$sum = 0;
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$rk = isset( $r['kind'] ) ? (string) $r['kind'] : '';
			if ( $rk !== $kind ) {
				continue;
			}
			$from = self::sanitize_ymd( isset( $r['from'] ) ? $r['from'] : '' );
			$to   = self::sanitize_ymd( isset( $r['to'] ) ? $r['to'] : '' );
			$n    = isset( $r['count'] ) ? (int) $r['count'] : 0;
			if ( ! $from || ! $to || $n < 1 ) {
				continue;
			}
			if ( $from > $to ) {
				$tmp  = $from;
				$from = $to;
				$to   = $tmp;
			}
			if ( $from > $w1 || $to < $w0 ) {
				continue;
			}
			$events = isset( $r['events'] ) ? self::sanitize_kpi_event_names( $r['events'] ) : array();
			$pages  = isset( $r['pages'] ) ? self::sanitize_kpi_pages( $r['pages'] ) : array();
			if ( $pages && is_array( $event_detail_rows ) && $event_detail_rows ) {
				$match = self::kpi_detail_match_sum( $events, $pages, $from, $to, $w0, $w1, $event_detail_rows );
				$sum  += min( $n, $match );
			} elseif ( $pages ) {
				// No dated detail yet (pre-refresh / GA error): do not fail open to full count.
				if ( $events && is_array( $event_counts ) ) {
					$match = 0;
					foreach ( $events as $ev ) {
						if ( isset( $event_counts[ $ev ] ) ) {
							$match += (int) $event_counts[ $ev ];
						}
					}
					$sum += min( $n, $match );
				}
				// else: skip (0) until detail rows exist
			} elseif ( $events && is_array( $event_counts ) ) {
				$match = 0;
				foreach ( $events as $ev ) {
					if ( isset( $event_counts[ $ev ] ) ) {
						$match += (int) $event_counts[ $ev ];
					}
				}
				$sum += min( $n, $match );
			} else {
				$sum += $n;
			}
		}
		return $sum;
	}

	/**
	 * @param mixed $d
	 * @return string Y-m-d or ''
	 */
	private static function sanitize_ymd( $d ) {
		$d = trim( (string) $d );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			return '';
		}
		$y = (int) substr( $d, 0, 4 );
		$m = (int) substr( $d, 5, 2 );
		$day = (int) substr( $d, 8, 2 );
		if ( ! checkdate( $m, $day, $y ) ) {
			return '';
		}
		return sprintf( '%04d-%02d-%02d', $y, $m, $day );
	}

	/**
	 * Profiles form: show the WooCommerce catalog-mode checkbox only when it can matter.
	 * Never hide it from a site that sees it today (Woo active, catalog already on, or kind=shop).
	 *
	 * @param bool   $woo_active  WooCommerce is active now.
	 * @param bool   $catalog_on  Saved catalog_mode.
	 * @param string $site_kind   Saved site_kind.
	 * @return bool
	 */
	public static function show_catalog_mode_field( $woo_active, $catalog_on, $site_kind ) {
		if ( 'content' === $site_kind && ! $catalog_on ) {
			return false;
		}
		return (bool) $woo_active || (bool) $catalog_on || 'shop' === $site_kind;
	}
}
