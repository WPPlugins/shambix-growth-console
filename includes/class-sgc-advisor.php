<?php
/**
 * Claude as an SEO/lead-gen analyst with live tools (the WordPress-side equivalent of the analytics + GSC MCPs).
 * Runs one model turn per step so each HTTP request stays short on shared hosting.
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Advisor {

	/* ================================================================ prompt */
	/** Load includes/prompts/{slug}.md with placeholders; fallback + log on miss. */
	private static function load_prompt( $slug, $vars = array() ) {
		$path = SHAMGRCO_DIR . 'includes/prompts/' . preg_replace( '/[^a-z0-9_-]/', '', (string) $slug ) . '.md';
		$text = '';
		if ( is_readable( $path ) ) {
			$text = (string) file_get_contents( $path );
		}
		if ( '' === trim( $text ) ) {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				static $logged_miss = array();
				if ( empty( $logged_miss[ $slug ] ) ) {
					$logged_miss[ $slug ] = 1;
					SHAMGRCO_Log::add( 'claude', false, 'shamgrco_prompt_miss', 'prompt missing: ' . $slug, array( 'path' => $path ), 'using fallback' );
				}
			}
			$text = self::prompt_fallback( $slug );
		}
		foreach ( $vars as $k => $v ) {
			$text = str_replace( '{{' . $k . '}}', (string) $v, $text );
		}
		return trim( $text );
	}

	/**
	 * Shared ask_user tool schema (profile + analysis). Prefer options[] for button choices.
	 *
	 * @return array
	 */
	public static function ask_user_tool_def() {
		return array(
			'name'         => 'ask_user',
			'description'  => 'Ask the site owner ONE clarifying question only when inventory/tools leave a real ambiguity that would make the model or advice wrong. Do not ask for facts you can infer. Prefer short options the UI shows as buttons; the owner may still type a free-form answer. Pauses until they reply.',
			'input_schema' => array(
				'type'       => 'object',
				'properties' => array(
					'question' => array(
						'type'        => 'string',
						'description' => 'Clear question in the owner advice language. No jargon.',
					),
					'options'  => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => '2–5 short mutually exclusive choices for buttons (e.g. "Online shop", "Catalog only", "Mostly services"). Prefer this over hint.',
					),
					'hint'     => array(
						'type'        => 'string',
						'description' => 'Optional note under the question. Prefer options[] for choices; pipe-separated text is accepted only if options is omitted.',
					),
				),
				'required'   => array( 'question' ),
			),
		);
	}

	/**
	 * Normalize ask_user tool input for job UI + resume.
	 *
	 * @param array $in Tool input.
	 * @return array{question:string,options:string[],note:string,display:string}
	 */
	public static function normalize_ask_user_input( $in ) {
		$in       = is_array( $in ) ? $in : array();
		$question = trim( (string) ( isset( $in['question'] ) ? $in['question'] : '' ) );
		$note     = trim( (string) ( isset( $in['hint'] ) ? $in['hint'] : '' ) );
		$options  = array();
		if ( ! empty( $in['options'] ) && is_array( $in['options'] ) ) {
			foreach ( $in['options'] as $opt ) {
				$opt = trim( (string) $opt );
				if ( '' !== $opt && ! in_array( $opt, $options, true ) ) {
					$options[] = $opt;
				}
				if ( count( $options ) >= 6 ) {
					break;
				}
			}
		}
		// Legacy: hint "a|b|c" → options when options empty.
		if ( ! $options && $note && false !== strpos( $note, '|' ) && false === strpos( $note, ' ' ) ) {
			foreach ( explode( '|', $note ) as $part ) {
				$part = trim( $part );
				if ( '' !== $part ) {
					$options[] = $part;
				}
			}
			$note = '';
		} elseif ( ! $options && $note && preg_match( '/^[\w\s\/+-]+(\s*\|\s*[\w\s\/+-]+){1,5}$/u', $note ) ) {
			foreach ( explode( '|', $note ) as $part ) {
				$part = trim( $part );
				if ( '' !== $part ) {
					$options[] = $part;
				}
			}
			$note = '';
		}
		$display = $question;
		if ( $note ) {
			$display .= "\n\n" . $note;
		}
		if ( $options ) {
			$display .= "\n\n" . implode( ' · ', $options );
		}
		return array(
			'question' => $question,
			'options'  => array_values( $options ),
			'note'     => $note,
			'display'  => $display,
		);
	}

	private static function prompt_fallback( $slug ) {
		$lang  = SHAMGRCO_Settings::get( 'advice_lang' );
		$today = SHAMGRCO_Collector::today()->format( 'l Y-m-d' );
		$kind    = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::site_kind() : 'services';
		$catalog = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::catalog_mode();
		if ( 'profile' === $slug ) {
			return "You are building or checking the Growth Console site-model.\nWrite user-facing questions in {$lang}.\nUse tools; ask_user only for real residual ambiguity (prefer options[] for button choices); call publish_model once when complete.\nInclude site_kind (services|shop|content) and catalog_mode (bool for Woo catalog-only; always false for content). Home hub + money hubs (services landings, Woo root cats, or blog categories) with paths/seeds for languages actually in use (trust inventory languages.primary/codes; do not assume English or invent bilingual EN+IT without WPML/Polylang). Infer regexes from the site (regex_defaults only as fallback); infer geo from home.geo_clues or ask once. Never invent secrets.\nOptional publish_model notes: short owner-facing change summary only (no plugin/prompt/schema pedagogy; stay relevant to the chosen site_kind).\nToday is {$today}.";
		}
		if ( 'dashboard' === $slug ) {
			$sc = self::site_scenario_text( $kind, $catalog );
			$oc = trim( (string) SHAMGRCO_Settings::get( 'owner_constraints' ) );
			$oc_line = $oc ? $oc : '(none in Profiles; still honour standing rules from ignored_tasks reasons and useful done_tasks notes)';
			return "You are a senior growth advisor for this WordPress site: an expert in technical SEO, content strategy, local SEO, conversion and revenue.\nSITE KIND (authoritative from the profile): {$kind}. catalog_mode=" . ( $catalog ? 'true' : 'false' ) . ".\n{$sc}\nBe honest and realistic, not flattering. Prefer buyer-intent visibility and real outcomes over vanity traffic.\nGround every claim in the data or in a tool result. Never invent numbers. Digest your_gsc_position / gsc_impr_90d / gsc_clicks_90d are sitewide (not page×query): triage only; never paste into evidence as page proof.\nPrefer changes that are fast and free: improving pages that already rank 4-30, fixing trust/conversion blockers, internal links, then new content. Local/geo only when regex_geo or OWNER CONSTRAINTS call for it. For shop/catalog, also check editorial CPTs (post/news/blog/project) beside the catalog.\nYou can call tools to query Google Search Console, GA4, URL Inspection, read live pages of the site and search its WordPress content. Use them to verify before recommending a page change (e.g. read the page first). No live web/docs browser.\nWrite all user-facing text in {$lang}. Keep URL paths and search queries exactly as they appear in the data.\nToday is {$today}. Search Console data lags about 3 days.\nOWNER CONSTRAINTS: {$oc_line}\nHonour non-empty done_tasks[].note as context for what shipped (do not re-ask for the same work; use notes when planning follow-ups). Ignore reasons remain standing rules for all new tasks.\nEVIDENCE: before keyword/position edit tasks, re-check with gsc_search_analytics (query + page if claiming a page); drop if unreproducible. Prefer non-brand; floor ~30 non-brand impr or clear clicks / striking-distance. opportunity_0_100 is autocomplete proxy not volume; high opp + ~0 GSC impr = idea/measure only. suggested copy = facts on site/profile only (placeholders if unknown). Natural wording: no keyword stuffing in H2/FAQ.\nTRACKING: check ga4.outcome_events (active list), ga4.events_top and ga4.lead_events_90d first; do not re-propose tracking for events already in those lists; within ~30d of milestone/relaunch prefer measure over Critical tracking; prefer theme-level URL-pattern / delegated listener over editing every post. GA4 enhanced measurement click = outbound only; never Create event from click for same-site CTAs.\nEDITORIAL→MONEY: post-to-hub needs clicks + buyer reason; skip comparison/tool-shopping.";
		}
		if ( 'dashboard-report' === $slug ) {
			return "TASK: produce the dashboard report. Research with the tools as needed (a few focused calls, not dozens), then call publish_report, then publish_plan.\n\nask_user only for a critical ambiguity that would make advice wrong; prefer options[] for button choices; otherwise infer.\n\npublish_report is only the plain-language read at the top of the Overview: a headline, a 1-2 sentence summary, and 4-6 verdict findings. Do NOT put the to-do list here. Also fill tab_notes for each data tab (geo = Sources; sales when digest woo is present on purchase shops). In plan tab_note, note ideas deliberately skipped and why. Also fill funnel_read from digest funnel when it has steps: summary with real numbers; for each step key present in digest funnel (clicks/sessions/outcomes only if that step exists) a status (good|watch|fix|early) and a 1-2 sentence site-specific note (rate vs previous 28 days + one action). Never invent numbers or missing steps.\n\npublish_plan is the full Action plan (replaces the current one). Call it once after publish_report. Cap about 8-12 tasks (hard max 12); prefer fewer high-impact; no padding. Prefer kinds: internal-link, copy, conversion, heading, faq, meta, then title. Honour OWNER CONSTRAINTS and standing rules from ignored_tasks on every new task. Read done_tasks[].note when present and use it for follow-ups; do not ignore those notes. Keyword digest columns include gsc_impr_90d, gsc_clicks_90d and is_brand; opportunity is not volume; sitewide pos/impr/clicks are not page×query evidence. Match SITE KIND: services → lead/enquiry outcomes; shop → purchase/product outcomes (categories/PDPs; also check post/news/blog/project content for boosts toward category hubs; when digest woo is present add a few grounded merch tasks via conversion/other). If catalog_mode: leads + category hubs; never treat missing purchases as a tracking bug.";
		}
		if ( 'dashboard-ask' === $slug ) {
			return 'TASK: answer the user question concisely in Markdown. Use tools when the digest is not enough. Respect SITE KIND (services = leads; content = reach on topics, engaged visits, optional signups; shop = purchases/products; catalog_mode = category hubs + leads, missing purchases expected). Honour OWNER CONSTRAINTS, standing rules from ignored_tasks reasons, and notes on Done tasks. Digest keyword pos/impr/clicks are sitewide (not page×query); check page-level numbers with tools. Check editorial CPTs beside Woo catalog when relevant. On purchase shops cite digest woo when present; deeper Sales rows via get_dashboard_section sales_* slices.';
		}
		return "You are a senior growth advisor for this WordPress site.\nWrite in {$lang}. Ground claims in data. Today is {$today}. Search Console lags ~3 days.";
	}

	/**
	 * Shared placeholders for prompt .md files.
	 *
	 * @return array<string,string>
	 */
	private static function prompt_vars() {
		$kind    = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::site_kind() : 'services';
		$catalog = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::catalog_mode() : false;
		$oc      = trim( (string) SHAMGRCO_Settings::get( 'owner_constraints' ) );
		return array(
			'advice_lang'        => (string) SHAMGRCO_Settings::get( 'advice_lang' ),
			'today'              => SHAMGRCO_Collector::today()->format( 'l Y-m-d' ),
			'site_kind'          => $kind,
			'catalog_mode'       => $catalog ? 'true' : 'false',
			'site_scenario'      => self::site_scenario_text( $kind, $catalog ),
			'owner_constraints'  => $oc ? $oc : '(none set in Profiles; still honour standing rules from ignored_tasks reasons and useful done_tasks notes)',
		);
	}

	/**
	 * Compact services/shop/catalog scenario for dashboard/report/ask (not separate prompt files).
	 *
	 * @param string $kind    services|shop|content
	 * @param bool   $catalog Woo catalog-only (no cart sales).
	 * @return string
	 */
	private static function site_scenario_text( $kind, $catalog = false ) {
		if ( $catalog ) {
			return "SCENARIO: WooCommerce CATALOG MODE (products shown, no online cart/checkout/payments).\n"
				. "Profile should use site_kind=shop with catalog_mode=true when products/categories are the main frontend.\n"
				. "Primary outcome = tracked leads (events in digest ga4.outcome_events active/leads: inquiry, contact, catalog download, …), NOT purchases.\n"
				. "Zero GA4 purchase / add_to_cart / ecommerce_purchase events are EXPECTED. Do NOT treat missing purchases as a tracking bug or invent Critical tasks to \"fix ecommerce tracking\".\n"
				. "Money pages = root product category hubs (same IA as a shop). Prefer category archives; nest subcats under the parent; use PDPs via Watch/GSC, not as default hubs.\n"
				. "Prioritise category/product copy, inquiry CTAs, catalog downloads, project references, and routing editorial posts toward category hubs.\n"
				. "Editorial content: check news/blog/project/portfolio CPTs beside the catalog when relevant.\n"
				. "Do not push checkout, shipping, or buy-now heuristics.";
		}
		if ( 'shop' === $kind ) {
			return "SCENARIO: ecommerce / product sales (WooCommerce shop as the business).\n"
				. "Primary outcome = purchases (events in digest ga4.outcome_events active/purchases; add_to_cart is a funnel signal), not form leads.\n"
				. "Money pages = root category hubs (\"Product page impressions\" on the dashboard). Prefer top-level category archives as hubs (nest subcats under the parent); use individual PDPs via Watch/GSC audits, not as default profile hubs.\n"
				. "Prioritise product/category copy, headings, FAQ, trust (shipping/returns), internal links, and buying-intent queries; checkout friction over title rewrites as the default.\n"
				. "Editorial content: the site may also have WP posts and public CPTs (news, blog, project, portfolio, magazine…). Check digest top pages and use search_site_content / fetch_site_page to see if there is boostable content besides the catalog. If yes, route high-impression non-hobby posts toward category hubs (CTA / internal-link). If there is no editorial content, say so and stay on categories/PDPs.\n"
				. "MERCHANDISING (Sales tab / digest woo when present): one ops line on tops, low sellers, AOV, or shipping countries from store orders. Do not restate SEO/copy/FAQ scenario text already covered above. Prefer kind conversion or other for merch tasks; never invent seasonality or competitors.\n"
				. "Do not treat WooCommerce-on-an-agency-site heuristics here: the profile already chose shop.";
		}
		if ( 'content' === $kind ) {
			return "SCENARIO: blog / editorial (the content is the product).\n"
				. "Primary outcome = reach on topics: impressions, clicks and engaged search visits per topic hub (\"Topic page impressions\" on the dashboard), plus optional goal events (newsletter signups, leads; digest ga4.outcome_events). Zero goal events is NOT a tracking bug.\n"
				. "Money pages = topic hubs (category / tag archives) and the posts filed under them. Every non-brand, non-off-topic query is on-topic discovery; informational intent is the business, not noise.\n"
				. "Prioritise: refresh and deepen posts ranking in positions 4-30, consolidate cannibalised posts, strengthen internal links inside a topic and to its hub, title/meta for click-through, and newsletter or lead-magnet CTAs on the highest-traffic posts.\n"
				. "Do not push hire / buy / checkout heuristics or route readers to service pages.";
		}
		return "SCENARIO: services / lead generation.\n"
			. "Primary outcome = tracked leads (events in digest ga4.outcome_events active/leads), not purchases.\n"
			. "Money pages = service hubs (\"Service page impressions\" on the dashboard).\n"
			. "Prioritise service landing pages, hire/cost/agency queries, enquiry CTAs, and routing blog traffic to service pages.\n"
			. "WooCommerce may be installed without making this a shop; follow site_kind=services.";
	}

	/**
	 * @param string     $mode report|ask|profile
	 * @param array|null $inventory non-empty SITE INVENTORY for profile (passed from step); null = thin fallback
	 */
	private static function system_blocks( $mode, $inventory = null ) {
		$vars = self::prompt_vars();

		if ( 'profile' === $mode ) {
			$role = self::load_prompt( 'profile', $vars );
			if ( ! is_array( $inventory ) || ! $inventory ) {
				// Emergency only, step() should always pass inventory. Core-only, no HTTP.
				if ( class_exists( 'SHAMGRCO_Wizard' ) ) {
					$c     = SHAMGRCO_Wizard::wp_inventory_core();
					$brand = trim( (string) SHAMGRCO_Settings::get( 'regex_brand' ) );
					$inventory = array(
						'site'        => array(
							'home_url'  => home_url( '/' ),
							'blogname'  => get_bloginfo( 'name' ),
							'language'  => get_bloginfo( 'language' ),
						),
						'pages'       => $c['pages'],
						'menus'       => $c['menus'],
						'woocommerce' => $c['woocommerce'],
						'brand_hint'  => $brand ? $brand : SHAMGRCO_Wizard::brand_regex(),
						'home'        => array( 'error' => 'inventory missing, core-only fallback' ),
						'note'        => 'thin fallback, inventory missing',
					);
				} else {
					$inventory = array( 'error' => 'wizard missing', 'home' => array( 'error' => 'unavailable' ) );
				}
			}
			$existing = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::read_model() : null;
			$blocks   = array(
				array( 'type' => 'text', 'text' => $role ),
				array(
					'type'          => 'text',
					'text'          => "SITE INVENTORY (JSON):\n" . wp_json_encode( $inventory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					'cache_control' => array( 'type' => 'ephemeral' ),
				),
			);
			if ( is_array( $existing ) && ( ! empty( $existing['hubs'] ) || ! empty( $existing['context'] ) ) ) {
				// Owner constraints are Profiles-UI only; never feed them to Claude as editable CURRENT.
				$for_claude = $existing;
				unset( $for_claude['owner_constraints'], $for_claude['business_context'] );
				$blocks[] = array( 'type' => 'text', 'text' => "CURRENT model.json (JSON):\n" . wp_json_encode( $for_claude, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			}
			return $blocks;
		}

		$role = self::load_prompt( 'dashboard', $vars );
		if ( 'report' === $mode ) {
			$role .= "\n\n" . self::load_prompt( 'dashboard-report', $vars );
		} else {
			$role .= "\n\n" . self::load_prompt( 'dashboard-ask', $vars );
		}
		$blocks = array(
			array( 'type' => 'text', 'text' => $role ),
			array( 'type' => 'text', 'text' => "SITE KIND (authoritative from the profile, do not re-guess): {$vars['site_kind']}; catalog_mode={$vars['catalog_mode']}\n{$vars['site_scenario']}" ),
			array( 'type' => 'text', 'text' => "BUSINESS CONTEXT (from the site owner):\n" . SHAMGRCO_Settings::get( 'context' ) ),
			array( 'type' => 'text', 'text' => "OWNER CONSTRAINTS (standing rules from Profiles; honour on every task):\n" . $vars['owner_constraints'] ),
			array( 'type' => 'text', 'text' => "DASHBOARD DIGEST (JSON, built from the latest data pull):\n" . wp_json_encode( self::digest(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 'cache_control' => array( 'type' => 'ephemeral' ) ),
		);
		return $blocks;
	}

	/**
	 * Cap path_graph for digest (never raw path_edges).
	 *
	 * @param mixed $g path_graph blob.
	 * @return array|null
	 */
	private static function digest_path_graph( $g ) {
		if ( ! is_array( $g ) ) {
			return null;
		}
		return array(
			'top_entry' => isset( $g['top_entry'] ) ? $g['top_entry'] : '',
			'entries'   => array_slice( isset( $g['entries'] ) ? $g['entries'] : array(), 0, 5 ),
			'next_hops' => array_slice( isset( $g['next_hops'] ) ? $g['next_hops'] : array(), 0, 10 ),
			'abandon'   => array_slice( isset( $g['abandon'] ) ? $g['abandon'] : array(), 0, 5 ),
			'hops'      => array_slice( isset( $g['hops'] ) ? $g['hops'] : array(), 0, 10 ),
		);
	}

	public static function digest() {
		$D = SHAMGRCO_Store::get( 'dashboard', array() );
		if ( ! $D ) {
			return array( 'note' => 'No dashboard data yet.' );
		}
		$done     = SHAMGRCO_Profiles::get_plan_done();
		$ignored  = SHAMGRCO_Profiles::get_plan_ignored();
		$raw_plan = isset( $D['plan'] ) ? (array) $D['plan'] : array();
		$plan     = array();
		foreach ( SHAMGRCO_Plan_Util::merge_user_status( $raw_plan, $done, $ignored ) as $t ) {
			if ( ! is_array( $t ) || empty( $t['id'] ) ) {
				continue;
			}
			$id                = (string) $t['id'];
			$t['user_ticked']  = SHAMGRCO_Plan_Util::tick_on( isset( $done[ $id ] ) ? $done[ $id ] : null );
			$t['user_ignored'] = SHAMGRCO_Plan_Util::ignore_on( isset( $ignored[ $id ] ) ? $ignored[ $id ] : null );
			$plan[]            = $t;
		}
		$ign_list  = SHAMGRCO_Plan_Util::ignored_list( $ignored, $raw_plan );
		$done_list = SHAMGRCO_Plan_Util::done_list( $done, $raw_plan );
		SHAMGRCO_Plan_Util::apply_referral_spam_ack( $D, $done, $ignored, $raw_plan );
		$hubs = array();
		foreach ( $D['hubs'] as $h ) {
			$hubs[] = array(
				'key' => $h['key'], 'label' => $h['label'], 'impr_90d' => $h['i'] + $h['legacy_i'], 'legacy_impr' => $h['legacy_i'], 'clicks' => $h['c'],
				'brand_impr' => $h['brand_i'], 'nonbrand_impr' => $h['nonbrand_i'], 'top_nonbrand' => array_slice( $h['nonbrand'], 0, 6 ),
				'urls' => array_map( function ( $u ) {
					$in = (array) $u['insp'];
					$au = (array) $u['audit'];
					return array( 'page' => $u['page'], 'impr' => $u['i'], 'pos' => $u['p'], 'index' => isset( $in['verdict'] ) ? $in['verdict'] : null, 'coverage' => isset( $in['coverage'] ) ? $in['coverage'] : null, 'last_crawl' => isset( $in['lastCrawl'] ) ? substr( $in['lastCrawl'], 0, 10 ) : null, 'title' => isset( $au['title'] ) ? $au['title'] : null, 'words' => isset( $au['words'] ) ? $au['words'] : null, 'issues' => isset( $au['issues'] ) ? array_column( $au['issues'], 'msg' ) : array() );
				}, $h['urls'] ),
			);
		}
		$peer_digest = ( isset( $D['peer_sites'] ) && is_array( $D['peer_sites'] ) ) ? $D['peer_sites'] : array();
		if ( ! $peer_digest && class_exists( 'SHAMGRCO_Profiles' ) ) {
			$pmodel      = SHAMGRCO_Profiles::read_model();
			$peer_digest = ( is_array( $pmodel ) && isset( $pmodel['peer_sites'] ) ) ? $pmodel['peer_sites'] : array();
		}
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$peer_digest = SHAMGRCO_Profiles::sanitize_peer_sites( $peer_digest );
		}
		$peer_digest = array_map(
			static function ( $p ) {
				return array(
					'host' => isset( $p['host'] ) ? $p['host'] : '',
					'why'  => isset( $p['why'] ) ? $p['why'] : ( isset( $p['label'] ) ? $p['label'] : '' ),
				);
			},
			array_slice( $peer_digest, 0, 10 )
		);

		$kw_top   = array();
		$brand_rx = class_exists( 'SHAMGRCO_Settings' ) ? SHAMGRCO_Settings::rx( 'brand' ) : '~^\b$~';
		foreach ( array_slice( $D['kw'], 0, 60 ) as $k ) {
			$phrase = isset( $k['kw'] ) ? (string) $k['kw'] : '';
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- brand classify; never-match rx is safe
			$is_brand = (bool) @preg_match( $brand_rx, $phrase );
			$kw_top[] = array(
				$phrase,
				isset( $k['lang'] ) ? $k['lang'] : '',
				isset( $k['hub'] ) ? $k['hub'] : '',
				isset( $k['intent'] ) ? $k['intent'] : '',
				isset( $k['opp'] ) ? $k['opp'] : 0,
				isset( $k['pos'] ) ? $k['pos'] : null,
				isset( $k['gi'] ) ? (int) $k['gi'] : 0,
				isset( $k['gc'] ) ? (int) $k['gc'] : 0,
				$is_brand ? 1 : 0,
			);
		}
		$digest = array(
			'site' => $D['site'], 'generated' => $D['generated'], 'ranges' => $D['ranges'], 'last_day' => $D['last_day'],
			'site_kind' => isset( $D['site_kind'] ) ? $D['site_kind'] : ( class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::site_kind() : 'services' ),
			'catalog_mode' => isset( $D['catalog_mode'] ) ? (bool) $D['catalog_mode'] : ( class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::catalog_mode() : false ),
			'kpis' => array_map( function ( $k ) { unset( $k['spark'] ); return $k; }, $D['kpis'] ),
			'kpi_adjustments' => isset( $D['kpi_adjustments'] ) && is_array( $D['kpi_adjustments'] ) ? $D['kpi_adjustments'] : array(),
			'rule_checks' => $D['verdict_rules'], 'query_mix_90d' => $D['mix90'], 'query_mix_28d' => $D['mix28'], 'last_change' => $D['change'],
			'weekly_last12' => array_map( function ( $w ) { return array( $w['start'], $w['c'], $w['i'], $w['p'] ); }, array_slice( $D['weekly'], -12 ) ),
			'milestones' => $D['events'], 'shipped_changes' => $D['changelog'],
			'striking_distance_buyer_queries' => array_slice( $D['striking'], 0, 40 ),
			'conversational_queries' => array_slice( $D['conversational'], 0, 20 ),
			'movers_28d' => array_slice( $D['movers'], 0, 20 ),
			'query_changes' => array(
				'new'     => array_slice( isset( $D['query_changes']['new'] ) ? $D['query_changes']['new'] : array(), 0, 5 ),
				'lost'    => array_slice( isset( $D['query_changes']['lost'] ) ? $D['query_changes']['lost'] : array(), 0, 5 ),
				'gainers' => array_slice( isset( $D['query_changes']['gainers'] ) ? $D['query_changes']['gainers'] : array(), 0, 5 ),
				'losers'  => array_slice( isset( $D['query_changes']['losers'] ) ? $D['query_changes']['losers'] : array(), 0, 5 ),
			),
			'funnel' => isset( $D['funnel'] ) ? $D['funnel'] : null,
			'path_graph' => self::digest_path_graph( isset( $D['path_graph'] ) ? $D['path_graph'] : null ),
			'conversion_proximity' => array_slice( isset( $D['conversion_proximity'] ) ? $D['conversion_proximity'] : array(), 0, 15 ),
			'proximity_mode' => isset( $D['proximity_mode'] ) ? $D['proximity_mode'] : '',
			'dead_paths' => array_slice( isset( $D['dead_paths'] ) && is_array( $D['dead_paths'] ) ? $D['dead_paths'] : array(), 0, 15 ),
			'ctr_gaps' => array_slice( isset( $D['ctr_gaps'] ) ? $D['ctr_gaps'] : array(), 0, 10 ),
			'decaying_pages' => array_slice( isset( $D['decaying_pages'] ) ? $D['decaying_pages'] : array(), 0, 10 ),
			'cannibalisation' => array_slice( isset( $D['cannibalisation'] ) ? $D['cannibalisation'] : array(), 0, 5 ),
			'ai_sources' => array_slice( isset( $D['ai_sources'] ) ? $D['ai_sources'] : array(), 0, 15 ),
			'ai_totals' => isset( $D['ai_totals'] ) ? $D['ai_totals'] : null,
			'tracking_checks' => isset( $D['tracking_checks'] ) ? $D['tracking_checks'] : array(),
			'hubs' => $hubs,
			'top_pages_90d' => array_map( function ( $p ) { return array( $p['page'], $p['cls'], $p['i'], $p['pi'], $p['c'], $p['p'], $p['top'], $p['hobby'] ); }, array_slice( $D['pages'], 0, 40 ) ),
			'top_pages_columns' => array( 'page', 'type', 'impr_90d', 'impr_prev_90d', 'clicks', 'pos', 'top_nonbrand_query', 'hobby_topic' ),
			'ga4' => array(
				'channels'                     => $D['channels'],
				'spam_sources'                 => isset( $D['spam'] ) ? $D['spam'] : array(),
				'referral_spam_acknowledged'   => ! empty( $D['spam_acknowledged'] ),
				'lead_events_90d'              => isset( $D['leads_90'] ) ? $D['leads_90'] : ( isset( $D['leads_365'] ) ? $D['leads_365'] : array() ),
				'outcome_events'               => isset( $D['outcome_events'] ) ? $D['outcome_events'] : array(),
				'events_top'                   => array_slice( $D['events_ga'], 0, 15 ),
				'landing_top'                  => array_slice( isset( $D['landing'] ) && is_array( $D['landing'] ) ? $D['landing'] : array(), 0, 15 ),
				'errors'                       => $D['ga_errors'],
			),
			'gsc_countries' => $D['gsc_countries'], 'devices' => $D['devices'], 'sitemaps' => $D['sitemaps'],
			'keyword_research_top60' => $kw_top,
			'keyword_columns' => array( 'keyword', 'lang', 'hub', 'intent', 'opportunity_0_100', 'your_gsc_position', 'gsc_impr_90d', 'gsc_clicks_90d', 'is_brand' ),
			'keyword_note' => 'your_gsc_position, gsc_impr_90d and gsc_clicks_90d are sitewide for that query string (not page×query). opportunity_0_100 is autocomplete proxy, not volume. is_brand=1 means brand regex matched.',
			'keyword_meta' => $D['kw_meta'],
			'path_status' => isset( $D['path_status'] ) && is_array( $D['path_status'] ) ? $D['path_status'] : array(),
			'path_status_note' => 'Look up a page path in path_status: live = published post/page or public taxonomy term (e.g. category / product_cat); scheduled = will publish soon; draft/private/pending = not live (do not treat as money pages); unknown = unresolved path (not a matching post or public term). Ranked GA unknowns with sessions are also in dead_paths (Tracking); path_graph and landing_top already omit them.',
			'peer_sites' => $peer_digest,
			'serp' => isset( $D['serp'] ) && is_array( $D['serp'] ) ? array_slice( $D['serp'], 0, 20 ) : array(),
			'current_action_plan' => $plan,
			'ignored_tasks' => $ign_list,
			'done_tasks' => $done_list,
			'previous_ai_headline' => isset( $D['ai']['headline'] ) ? $D['ai']['headline'] . ' (' . $D['ai']['generated'] . ')' : null,
		);
		// Purchase-site Sales digest (omit when not purchase or no sales blob). No daily[].
		$is_purchase = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_purchase_site();
		if ( $is_purchase && isset( $D['sales'] ) && is_array( $D['sales'] ) ) {
			$S = $D['sales'];
			$digest['woo'] = array(
				'currency'           => isset( $S['currency'] ) ? (string) $S['currency'] : '',
				'source'             => isset( $S['source'] ) ? (string) $S['source'] : '',
				'last28'             => isset( $S['last28'] ) && is_array( $S['last28'] ) ? $S['last28'] : null,
				'prev28'             => isset( $S['prev28'] ) && is_array( $S['prev28'] ) ? $S['prev28'] : null,
				'top_products_l28'   => array_slice( isset( $S['top_products_l28'] ) ? (array) $S['top_products_l28'] : array(), 0, 10 ),
				'low_products_l28'   => array_slice( isset( $S['low_products_l28'] ) ? (array) $S['low_products_l28'] : array(), 0, 10 ),
				'top_categories_l28' => array_slice( isset( $S['top_categories_l28'] ) ? (array) $S['top_categories_l28'] : array(), 0, 10 ),
				'countries_l28'      => array_slice( isset( $S['countries_l28'] ) ? (array) $S['countries_l28'] : array(), 0, 10 ),
				'ga4_revenue_l28'    => isset( $S['ga4_revenue_l28'] ) ? $S['ga4_revenue_l28'] : null,
				'ga4_revenue_p28'    => isset( $S['ga4_revenue_p28'] ) ? $S['ga4_revenue_p28'] : null,
				'orders_l28'         => isset( $S['orders_l28'] ) ? $S['orders_l28'] : null,
				'orders_p28'         => isset( $S['orders_p28'] ) ? $S['orders_p28'] : null,
			);
		}
		return $digest;
	}

	/* ================================================================ tools */
	private static function tools( $mode ) {
		if ( 'profile' === $mode ) {
			return array(
				array(
					'name'         => 'fetch_site_page',
					'description'  => 'Fetch a live page of this site and return title, meta, headings, main text (truncated), and same-site content links (not header/footer).',
					'input_schema' => array(
						'type'       => 'object',
						'properties' => array(
							'path'      => array( 'type' => 'string' ),
							'max_chars' => array( 'type' => 'integer', 'description' => 'default 5000, max 12000' ),
						),
						'required'   => array( 'path' ),
					),
				),
				array(
					'name'         => 'search_site_content',
					'description'  => 'Search published WordPress content (posts, pages, and public custom post types). post_type: post, page, a public CPT name, or any.',
					'input_schema' => array(
						'type'       => 'object',
						'properties' => array(
							'search'    => array( 'type' => 'string' ),
							'post_type' => array( 'type' => 'string', 'description' => 'post, page, public CPT, or any' ),
							'limit'     => array( 'type' => 'integer', 'description' => 'max 20' ),
						),
						'required'   => array( 'search' ),
					),
				),
				self::ask_user_tool_def(),
				array(
					'name'         => 'publish_model',
					'description'  => 'Write the complete site-model and mark the profile ready. Call once when finished.',
					'input_schema' => array(
						'type'       => 'object',
						'properties' => array(
							'model' => array(
								'type'       => 'object',
								'properties' => array(
									'context'     => array( 'type' => 'string' ),
									'site_kind'   => array(
										'type'        => 'string',
										'enum'        => array( 'services', 'shop', 'content' ),
										'description' => 'services = lead-gen / agency / B2B services landings. shop = product business (Woo categories/PDPs on the frontend). Not “has Woo somewhere”. Catalog-only Woo (products primary, no cart) → site_kind=shop + catalog_mode=true. content = blog / editorial: posts and categories ARE the business (monetised by ads, sponsors, newsletter or affiliate) with no own services or products to sell; hubs = top categories/tags; catalog_mode is always false.',
									),
									'catalog_mode' => array(
										'type'        => 'boolean',
										'description' => 'true when WooCommerce is a product catalog only (no cart/checkout/payments). Prefer with site_kind=shop (category hubs + lead KPIs). Missing GA4 purchases are expected.',
									),
									'hubs'        => array( 'type' => 'object' ),
									'modifiers'   => array( 'type' => 'object' ),
									'audit_pages' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
										'description' => 'Path strings including /',
									),
									'regex_brand' => array( 'type' => 'string' ),
									'regex_hobby' => array( 'type' => 'string' ),
									'regex_buyer' => array( 'type' => 'string' ),
									'regex_geo'   => array( 'type' => 'string' ),
									'milestones'  => array( 'type' => 'string', 'description' => 'Newline milestones YYYY-MM-DD | text' ),
									'change_date' => array( 'type' => 'string' ),
									'peer_sites'  => array(
										'type'        => 'array',
										'description' => 'Optional 0-10 owner-confirmed peer hosts after ask_user only. Prefer empty. Each item: {host, why?, label?, source: owner|ai_confirmed}. Omit to keep existing; never send [] to wipe an owner list.',
										'items'       => array(
											'type'       => 'object',
											'properties' => array(
												'host'   => array( 'type' => 'string' ),
												'label'  => array( 'type' => 'string' ),
												'why'    => array( 'type' => 'string' ),
												'source' => array( 'type' => 'string', 'enum' => array( 'owner', 'ai_confirmed' ) ),
											),
											'required'   => array( 'host' ),
										),
									),
								),
								'required'   => array( 'context', 'site_kind', 'hubs', 'regex_brand' ),
							),
							'notes' => array(
								'type'        => 'string',
								'description' => 'Optional 1–3 short sentences for the site owner (shown under the success banner). Plain language about what changed in the model for their business (context, hubs, seeds, regexes). Kind-relevant only: if site_kind stays services, do not narrate catalog_mode, “Woo is not a store”, shop/cart pedagogy, or Growth Console product/prompt rules. Skip if nothing owner-facing changed. Prefer this field over free-text chatter in the same turn.',
							),
						),
						'required'   => array( 'model' ),
					),
				),
			);
		}
		$date = array( 'type' => 'string', 'description' => 'YYYY-MM-DD' );
		$t    = array(
			array(
				'name' => 'gsc_search_analytics',
				'description' => 'Query Google Search Console Search Analytics for this site (like the gsc MCP). Returns rows with keys, clicks, impressions, ctr, position. Data lags ~3 days; max 16 months back.',
				'input_schema' => array( 'type' => 'object', 'properties' => array(
					'start_date' => $date, 'end_date' => $date,
					'dimensions' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'query', 'page', 'country', 'device', 'date', 'searchAppearance' ) ) ),
					'filters' => array( 'type' => 'array', 'description' => 'AND-ed filters', 'items' => array( 'type' => 'object', 'properties' => array(
						'dimension' => array( 'type' => 'string', 'enum' => array( 'query', 'page', 'country', 'device' ) ),
						'operator' => array( 'type' => 'string', 'enum' => array( 'equals', 'notEquals', 'contains', 'notContains', 'includingRegex', 'excludingRegex' ) ),
						'expression' => array( 'type' => 'string' ) ), 'required' => array( 'dimension', 'operator', 'expression' ) ) ),
					'row_limit' => array( 'type' => 'integer', 'description' => 'max 500, default 100' ),
					'search_type' => array( 'type' => 'string', 'enum' => array( 'web', 'image', 'news', 'discover' ) ),
				), 'required' => array( 'start_date', 'end_date', 'dimensions' ) ),
			),
			array(
				'name' => 'ga4_run_report',
				'description' => 'Run a GA4 Data API report for this site (like the analytics MCP). Use GA4 API names, e.g. dimensions: date, pagePath, landingPagePlusQueryString, sessionSource, sessionMedium, sessionDefaultChannelGroup, eventName, country, deviceCategory; metrics: sessions, engagedSessions, activeUsers, keyEvents, eventCount, averageSessionDuration, bounceRate, screenPageViews.',
				'input_schema' => array( 'type' => 'object', 'properties' => array(
					'dimensions' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'metrics' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'start_date' => array( 'type' => 'string', 'description' => 'YYYY-MM-DD or NdaysAgo' ), 'end_date' => array( 'type' => 'string', 'description' => 'YYYY-MM-DD, yesterday or today' ),
					'limit' => array( 'type' => 'integer', 'description' => 'max 200, default 50' ),
					'order_by_metric' => array( 'type' => 'string' ),
					'filter' => array( 'type' => 'object', 'description' => 'optional single dimension filter', 'properties' => array( 'dimension' => array( 'type' => 'string' ), 'match_type' => array( 'type' => 'string', 'enum' => array( 'EXACT', 'BEGINS_WITH', 'ENDS_WITH', 'CONTAINS', 'FULL_REGEXP', 'PARTIAL_REGEXP' ) ), 'value' => array( 'type' => 'string' ) ), 'required' => array( 'dimension', 'value' ) ),
				), 'required' => array( 'metrics', 'start_date', 'end_date' ) ),
			),
			array(
				'name' => 'gsc_inspect_url',
				'description' => 'URL Inspection API: index status, coverage, last crawl, Google-selected canonical, rich results for one URL path of this site.',
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'path' => array( 'type' => 'string', 'description' => 'e.g. /services/ or /de/leistungen/' ) ), 'required' => array( 'path' ) ),
			),
			array(
				'name' => 'fetch_site_page',
				'description' => 'Fetch a live page of this site and return title, meta description, canonical, robots, H1/H2 headings, schema types, hreflang, word count, the visible main text (truncated), and same-site content links (not header/footer).',
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'path' => array( 'type' => 'string' ), 'max_chars' => array( 'type' => 'integer', 'description' => 'default 5000, max 12000' ) ), 'required' => array( 'path' ) ),
			),
			array(
				'name' => 'search_site_content',
				'description' => 'Search published WordPress posts/pages of this site (title + content). Returns title, URL path, type, date, word count, excerpt. Use it to find existing content before proposing new pages.',
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'search' => array( 'type' => 'string' ), 'post_type' => array( 'type' => 'string', 'description' => 'post, page or any (default any)' ), 'limit' => array( 'type' => 'integer', 'description' => 'max 20' ) ), 'required' => array( 'search' ) ),
			),
			array(
				'name' => 'get_dashboard_section',
				'description' => 'Get more rows from the dashboard data than the digest shows. Sales list slices (purchase shops only): sales_top_products, sales_low_products, sales_categories, sales_countries (shipping destinations, not searcher countries).',
				'input_schema' => array( 'type' => 'object', 'properties' => array(
					'section' => array( 'type' => 'string', 'enum' => array( 'striking', 'conversational', 'movers', 'pages', 'kw', 'audit', 'landing', 'dead_paths', 'sources', 'events_ga', 'countries', 'weekly', 'monthly', 'sales_top_products', 'sales_low_products', 'sales_categories', 'sales_countries' ) ),
					'contains' => array( 'type' => 'string', 'description' => 'optional case-insensitive text filter on the row' ),
					'offset' => array( 'type' => 'integer' ), 'limit' => array( 'type' => 'integer', 'description' => 'max 200, default 60' ),
				), 'required' => array( 'section' ) ),
			),
		);
		if ( 'report' === $mode ) {
			// One reading per funnel step change, keyed by the step it leads INTO (shown as a card under the Funnels stage chart).
			$funnel_step_schema = array(
				'type'       => 'object',
				'properties' => array(
					'status' => array( 'type' => 'string', 'enum' => array( 'good', 'watch', 'fix', 'early' ), 'description' => 'Badge on the card. good = healthy for this site; watch = worth keeping an eye on or slipping; fix = a real blocker to act on first; early = too little data to judge (e.g. under ~20 search visits for the outcome step).' ),
					'note'   => array( 'type' => 'string', 'description' => '1-2 plain sentences specific to THIS site: why this rate is what it is (cite the current and previous-28-day rate from digest funnel) and the single most useful action, naming the page, hub or dashboard tab when relevant. Do not define the metric; the chart already shows the numbers.' ),
				),
				'required'   => array( 'status', 'note' ),
			);
			$t[] = self::ask_user_tool_def();
			$t[] = array(
				'name' => 'publish_report',
				'description' => 'Publish the plain-language read shown at the top of the Overview: headline, summary and verdict. All concrete actions go in publish_plan (not here). Call once, after research.',
				'input_schema' => array( 'type' => 'object', 'properties' => array(
					'headline' => array( 'type' => 'string', 'description' => 'One sentence a non-expert grasps: the single most important thing to do right now.' ),
					'summary' => array( 'type' => 'string', 'description' => '1-2 plain sentences: where the site stands on turning search into outcomes right now (services → leads; content → reach and engaged visits; shop + catalog_mode=false → purchases; catalog_mode=true → leads/enquiries). No jargon, no KPI rehash, no tab_notes rehash.' ),
					'verdict' => array( 'type' => 'array', 'description' => '4-6 short findings for the Overview: the current situation (problems, risks, wins), not a to-do list.', 'items' => array( 'type' => 'object', 'properties' => array(
						'sev' => array( 'type' => 'string', 'enum' => array( 'crit', 'warn', 'good', 'info' ) ), 'msg' => array( 'type' => 'string' ) ), 'required' => array( 'sev', 'msg' ) ) ),
					'tab_notes' => array( 'type' => 'object', 'description' => 'A fresh 1-2 sentence plain-language summary for each data tab: what this tab shows about the site right now and the single most useful takeaway. Simple and clear, no jargon. Fill every key that applies (include sales only on purchase shops when digest woo is present).', 'properties' => array(
						'funnels' => array( 'type' => 'string', 'description' => 'Funnels tab as a whole: path flow, likely abandon pages and closest-to-conversion takeaway (never invent hops). The stage chart reading goes in funnel_read, not here. Dead GA paths live on Tracking.' ),
						'queries' => array( 'type' => 'string', 'description' => 'Striking-distance queries: what stands out and the best quick win.' ),
						'hubs' => array( 'type' => 'string', 'description' => 'Money pages (service or product hubs): which hub is doing well or badly and why it matters.' ),
						'keywords' => array( 'type' => 'string', 'description' => 'Keyword opportunities: the most promising theme to target next.' ),
						'pages' => array( 'type' => 'string', 'description' => 'Content performance: where attention is and where it should go.' ),
						'geo' => array( 'type' => 'string', 'description' => 'Sources: where visitors come from (channels, top sources, countries, devices) and visits referred from AI tools (ChatGPT, Perplexity, etc.; referrals, not citations). Monthly search trend is on Funnels, not here.' ),
						'sales' => array( 'type' => 'string', 'description' => 'Sales tab (purchase shops only): merchandising takeaway from digest woo (tops, low sellers, AOV, shipping countries). Omit when digest has no woo / not a selling shop.' ),
						'tracking' => array( 'type' => 'string', 'description' => 'Tracking health: whether outcomes (leads, or purchases when shop + cart) and traffic are measured correctly; catalog_mode expects leads not purchases.' ),
						'plan' => array( 'type' => 'string', 'description' => 'Action plan: the theme of this cycle and what to do first.' ),
					) ),
					'funnel_read' => array( 'type' => 'object', 'description' => 'Your reading of digest `funnel` (last 28 days vs the previous 28) for THIS site, shown inside the Funnels stage chart. Fill it whenever digest funnel has steps.', 'properties' => array(
						'summary' => array( 'type' => 'string', 'description' => '1-2 plain sentences telling this site\'s funnel story with the real numbers from digest funnel (impressions → clicks → search visits → outcomes) and where the biggest real problem or win is. Outcomes = leads/enquiries (services, or catalog_mode=true) or purchases (shop with catalog_mode=false). Do not repeat tab_notes.funnels.' ),
						'steps'   => array( 'type' => 'object', 'description' => 'Keyed by the step each change leads INTO: clicks = impressions→clicks (click-through), sessions = clicks→search visits recorded in GA4, outcomes = search visits→leads or purchases. Fill every key present in digest funnel.', 'properties' => array(
							'clicks'   => $funnel_step_schema,
							'sessions' => $funnel_step_schema,
							'outcomes' => $funnel_step_schema,
						) ),
					), 'required' => array( 'summary', 'steps' ) ),
				), 'required' => array( 'headline', 'summary', 'verdict' ) ),
			);
			$t[] = array(
				'name' => 'publish_plan',
				'description' => 'Publish the full updated action plan (replaces the current one). Call once, after publish_report.',
				'input_schema' => array( 'type' => 'object', 'properties' => array(
					'plan' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array(
						'id' => array( 'type' => 'string', 'description' => 'Keep existing ids for continuing tasks; new tasks get new short ids' ),
						'phase' => array( 'type' => 'string', 'enum' => array( 'This week', 'Weeks 2-4', 'Months 2-3' ), 'description' => 'Legacy field kept for storage/CSV. Prefer default This week; drive urgency with impact, not calendar phases.' ),
						'area' => array( 'type' => 'string', 'enum' => array( 'Content', 'Technical', 'Conversion', 'Tracking', 'Off-site', 'Local', 'Other' ), 'description' => 'Work bucket for the Action plan category filter. Not the same as kind (edit modality).' ),
						'task' => array( 'type' => 'string', 'description' => 'One-line imperative summary of the action.' ),
						'impact' => array( 'type' => 'string', 'enum' => array( 'Critical', 'High', 'Medium', 'Low' ), 'description' => 'User-facing priority (Critical = Do this first, High = High value, Medium = Worth doing, Low = Nice to have).' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'todo', 'partial', 'done', 'ignored' ) ),
						'kind' => array( 'type' => 'string', 'enum' => array( 'title', 'meta', 'copy', 'heading', 'faq', 'new-post', 'new-landing', 'internal-link', 'technical', 'conversion', 'tracking', 'offpage', 'local', 'measure', 'other' ), 'description' => 'Edit modality for Recommended Action Plan slices (title/meta/copy/…). Distinct from area.' ),
						'page' => array( 'type' => 'string', 'description' => 'The URL path this concerns: the page to edit, the source page for an internal link, or the proposed slug for new content (e.g. /services/pricing/).' ),
						'current' => array( 'type' => 'string', 'description' => 'For an edit (title/meta/copy): the CURRENT text you would replace, taken verbatim from fetch_site_page. Omit for brand-new content.' ),
						'suggested' => array( 'type' => 'string', 'description' => 'Copy-paste ready. For an edit: the exact replacement text (title/meta/sentence/anchor HTML). For new content: a draft, proposed title + H1 + a short outline. Keep titles under ~60 chars.' ),
						'evidence' => array( 'type' => 'string', 'description' => 'One line of proof from the data: the query, position and impressions that justify this action.' ),
					), 'required' => array( 'id', 'phase', 'area', 'task', 'impact', 'status' ) ) ),
				), 'required' => array( 'plan' ) ),
			);
		}
		return $t;
	}

	/** Executes a research tool. @return string (JSON or message) */
	public static function run_tool( $name, $in ) {
		$in = (array) $in;
		$g  = new SHAMGRCO_Google();
		switch ( $name ) {
			case 'gsc_search_analytics':
				$filters = null;
				if ( ! empty( $in['filters'] ) ) {
					$filters = array( array( 'filters' => array_values( array_filter( array_map( function ( $f ) {
						if ( ! is_array( $f ) ) {
							return null;
						}
						return array(
							'dimension'  => isset( $f['dimension'] ) ? $f['dimension'] : '',
							'operator'   => isset( $f['operator'] ) ? $f['operator'] : '',
							'expression' => isset( $f['expression'] ) ? $f['expression'] : '',
						);
					}, (array) $in['filters'] ) ) ) ) );
				}
				$lim = min( 500, max( 1, isset( $in['row_limit'] ) ? (int) $in['row_limit'] : 100 ) );
				$r   = $g->gsc_query( array( $in['start_date'], $in['end_date'] ), (array) $in['dimensions'], $lim, $filters, $lim, isset( $in['search_type'] ) ? $in['search_type'] : 'web' );
				if ( is_wp_error( $r ) ) {
					return 'ERROR: ' . $r->get_error_message();
				}
				$rows = array_map( function ( $x ) {
					return array( 'keys' => array_map( array( 'SHAMGRCO_Collector', 'path_if_url' ), $x['keys'] ), 'clicks' => (int) $x['clicks'], 'impr' => (int) $x['impressions'], 'ctr' => round( $x['ctr'] * 100, 1 ), 'pos' => round( $x['position'], 1 ) );
				}, array_slice( $r, 0, $lim ) );
				return wp_json_encode( array( 'rows' => $rows, 'count' => count( $rows ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			case 'ga4_run_report':
				$filter = null;
				if ( ! empty( $in['filter']['dimension'] ) ) {
					$filter = array( 'filter' => array( 'fieldName' => $in['filter']['dimension'], 'stringFilter' => array( 'matchType' => isset( $in['filter']['match_type'] ) ? $in['filter']['match_type'] : 'CONTAINS', 'value' => (string) $in['filter']['value'] ) ) );
				}
				$dims = isset( $in['dimensions'] ) ? (array) $in['dimensions'] : array();
				$r    = $g->ga4_report( $dims, (array) $in['metrics'], array( $in['start_date'], $in['end_date'] ), min( 200, max( 1, isset( $in['limit'] ) ? (int) $in['limit'] : 50 ) ), isset( $in['order_by_metric'] ) ? $in['order_by_metric'] : null, $filter );
				if ( is_wp_error( $r ) ) {
					return 'ERROR: ' . $r->get_error_message();
				}
				return wp_json_encode( array( 'columns' => array_merge( $dims, (array) $in['metrics'] ), 'rows' => $r ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			case 'gsc_inspect_url':
				$r = $g->gsc_inspect( SHAMGRCO_Settings::get( 'site_base' ) . '/' . ltrim( (string) $in['path'], '/' ) );
				return is_wp_error( $r ) ? 'ERROR: ' . $r->get_error_message() : wp_json_encode( $r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			case 'fetch_site_page':
				$path = '/' . ltrim( (string) $in['path'], '/' );
				if ( preg_match( '~^/+https?:~i', $path ) ) {
					$path = SHAMGRCO_Collector::path( ltrim( $path, '/' ) );
				}
				$url = SHAMGRCO_Settings::get( 'site_base' ) . $path;
				$t0  = microtime( true );
				$r   = wp_remote_get( $url, array( 'timeout' => 40, 'headers' => array( 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/128 Safari/537.36 SGC-Advisor' ) ) );
				$ms  = (int) round( ( microtime( true ) - $t0 ) * 1000 );
				if ( is_wp_error( $r ) ) {
					if ( class_exists( 'SHAMGRCO_Log' ) ) {
						SHAMGRCO_Log::add( 'http', false, $r->get_error_code(), 'fetch_site_page failed', array( 'path' => $path ), $r->get_error_message(), array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
					}
					return 'ERROR: ' . $r->get_error_message();
				}
				$code = (int) wp_remote_retrieve_response_code( $r );
				if ( $code >= 400 && class_exists( 'SHAMGRCO_Log' ) ) {
					SHAMGRCO_Log::add( 'http', false, $code, 'fetch_site_page HTTP ' . $code, array( 'path' => $path ), null, array( 'ms' => $ms, 'method' => 'GET', 'url' => $url ) );
				}
				$x           = SHAMGRCO_Collector::parse_html( wp_remote_retrieve_body( $r ) );
				$max         = min( 12000, max( 500, isset( $in['max_chars'] ) ? (int) $in['max_chars'] : 5000 ) );
				$x['status'] = $code;
				$x['text']   = mb_substr( $x['text'], 0, $max );
				$x['h2']     = array_slice( $x['h2'], 0, 40 );
				unset( $x['links_header'], $x['links_footer'] );
				return wp_json_encode( $x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			case 'search_site_content':
				$allow = self::searchable_post_types();
				$raw   = isset( $in['post_type'] ) ? strtolower( trim( (string) $in['post_type'] ) ) : 'any';
				if ( 'any' === $raw || '' === $raw ) {
					$pt = $allow;
				} elseif ( in_array( $raw, $allow, true ) ) {
					$pt = $raw;
				} else {
					return 'ERROR: post_type not in allowlist: ' . implode( ',', $allow );
				}
				$q   = new WP_Query( array( 's' => (string) $in['search'], 'post_type' => $pt, 'post_status' => 'publish', 'posts_per_page' => min( 20, max( 1, isset( $in['limit'] ) ? (int) $in['limit'] : 10 ) ), 'no_found_rows' => true, 'suppress_filters' => false ) );
				$out = array();
				foreach ( $q->posts as $p ) {
					$txt   = wp_strip_all_tags( strip_shortcodes( $p->post_content ) );
					$out[] = array( 'title' => get_the_title( $p ), 'path' => SHAMGRCO_Collector::path( get_permalink( $p ) ), 'type' => $p->post_type, 'date' => substr( $p->post_date, 0, 10 ), 'modified' => substr( $p->post_modified, 0, 10 ), 'words' => str_word_count( $txt ), 'excerpt' => mb_substr( trim( preg_replace( '/\s+/u', ' ', $txt ) ), 0, 280 ) );
				}
				return wp_json_encode( array( 'results' => $out ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			case 'get_dashboard_section':
				$D       = SHAMGRCO_Store::get( 'dashboard', array() );
				$section = isset( $in['section'] ) ? (string) $in['section'] : '';
				$sales_map = array(
					'sales_top_products' => 'top_products_l28',
					'sales_low_products' => 'low_products_l28',
					'sales_categories'   => 'top_categories_l28',
					'sales_countries'    => 'countries_l28',
				);
				if ( isset( $sales_map[ $section ] ) ) {
					$sales = ( isset( $D['sales'] ) && is_array( $D['sales'] ) ) ? $D['sales'] : array();
					$key   = $sales_map[ $section ];
					$sec   = isset( $sales[ $key ] ) && is_array( $sales[ $key ] ) ? array_values( $sales[ $key ] ) : array();
				} else {
					$sec = isset( $D[ $section ] ) ? (array) $D[ $section ] : array();
				}
				if ( ! empty( $in['contains'] ) ) {
					$needle = mb_strtolower( $in['contains'] );
					$sec    = array_values( array_filter( $sec, function ( $r ) use ( $needle ) { return false !== mb_strpos( mb_strtolower( wp_json_encode( $r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), $needle ); } ) );
				}
				$off = max( 0, isset( $in['offset'] ) ? (int) $in['offset'] : 0 );
				$lim = min( 200, max( 1, isset( $in['limit'] ) ? (int) $in['limit'] : 60 ) );
				return wp_json_encode( array( 'total' => count( $sec ), 'rows' => array_slice( $sec, $off, $lim ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		return 'ERROR: unknown tool ' . $name;
	}

	/* ================================================================ loop */
	/** Starts a conversation. $mode = report | ask | profile. For profile, $question is build|check. */
	public static function start( $mode, $question = '' ) {
		$conv_key = 'conv_' . $mode;
		if ( 'report' === $mode ) {
			$conv = array( 'messages' => array( array( 'role' => 'user', 'content' => 'Analyse the digest (and the live data via tools where useful), then call publish_report and publish_plan.' ) ), 'usage' => array( 'in' => 0, 'out' => 0, 'cache_read' => 0 ), 'published' => array(), 'turn' => 0 );
		} elseif ( 'profile' === $mode ) {
			$job_mode = ( 'check' === $question ) ? 'check' : 'build';
			$seed     = ( 'check' === $job_mode )
				? 'Review the CURRENT model.json against the SITE INVENTORY and live pages. Prefer inventory over questions. Fix gaps with tools and ask_user only when needed. Keep site_kind unless inventory clearly shows the opposite (Woo installed ≠ shop). Honour woocommerce.catalog_mode: if true and products/categories are primary on the frontend → site_kind=shop + catalog_mode=true, root category hubs, inquiry seeds (not purchase), never treat missing purchases as a tracking gap. If site_kind=shop and catalog_mode=false, money hubs = root (is_root/parent=0) woocommerce.cats paths; nest child/subcat paths under the parent hub; demote leaf tech/feature/series hubs back under their parent; purchase seeds/core/modifiers/regex_buyer (replace agency-shaped CURRENT values). If services and not catalog, money hubs = service landings with hire/cost seeds (do not hub incidental Woo cats). Pure blog / editorial (posts and categories are the business; ads, sponsors, newsletter or affiliate; no own services or products) → site_kind=content with top categories/tags as topic hubs. NEVER switch site_kind to or from content on a Recheck without ask_user confirmation. Trust languages.primary/codes/multilingual/hint: do not assume English; do not invent a second language without WPML/Polylang. Infer geo from home.geo_clues (ask once if local vs global unclear); leave regex_geo empty when global. Infer regexes from the site; use regex_defaults only as fallback. Omit unchanged milestones/changelog/change_date unless correcting them. Call publish_model with the corrected full model. If you pass notes (or free-text in the same turn), make them 1–3 short owner-facing sentences about business-model changes only (context, hubs, seeds, regexes). Do not narrate schema fields, catalog_mode, “Woo is not a store”, shop/cart pedagogy, or Growth Console product/prompt changes when site_kind did not change to/from shop.'
				: 'Build a complete site-model from the SITE INVENTORY and tools. Prefer inventory over ask_user. Set site_kind to services, shop or content from what the site does (Woo installed ≠ shop; posts/categories are the business and monetisation is ads, sponsors, newsletter or affiliate with no own offer → content). If woocommerce.catalog_mode and products are primary: site_kind=shop + catalog_mode=true, root category hubs, inquiry/project seeds (not buy/price/shipping). Shop with real cart (catalog_mode=false) → root category hubs from woocommerce.cats (nest children under parent; never peer-hub leaf tech subcats) + purchase seeds/core/mods; services (no catalog) → service landings + hire/cost seeds; content (blog / editorial) → catalog_mode=false, top categories/tags as topic hubs, evergreen topical seeds, empty regex_buyer. Put contact paths on the home hub. Trust languages.primary/codes/multilingual/hint: monolingual sites get one hub language side only (use the real primary code for paths/seeds/page_*; do not invent EN+IT or assume English). Infer geo from home.geo_clues or ask once; infer regexes (regex_defaults only as fallback). Call publish_model once with the full model. Optional notes: short owner-facing summary of the business model (what they sell, hubs); no Growth Console product/prompt pedagogy.';
			$conv = array(
				'messages'   => array( array( 'role' => 'user', 'content' => $seed ) ),
				'usage'      => array( 'in' => 0, 'out' => 0, 'cache_read' => 0 ),
				'published'  => array(),
				'turn'       => 0,
				'transcript' => array(),
				'job_mode'   => $job_mode,
			);
		} else {
			$conv = SHAMGRCO_Store::get( $conv_key, array() );
			if ( empty( $conv['messages'] ) ) {
				$conv = array( 'messages' => array(), 'usage' => array( 'in' => 0, 'out' => 0, 'cache_read' => 0 ), 'transcript' => array() );
			}
			$conv['messages'][]   = array( 'role' => 'user', 'content' => $question );
			$conv['transcript'][] = array( 'role' => 'user', 'text' => $question );
			$conv['turn']         = 0;
			$conv['answer']       = null;
		}
		SHAMGRCO_Store::put( $conv_key, $conv );
	}

	/**
	 * One model turn (+ tool execution). @return true when finished, false when more turns are needed.
	 * @throws Exception on API errors.
	 */
	public static function step( $mode, &$job ) {
		$conv_key = 'conv_' . $mode;
		$conv     = SHAMGRCO_Store::get( $conv_key );
		if ( ! $conv ) {
			throw new Exception( 'AI conversation state lost; start again.' );
		}
		$max  = SHAMGRCO_Settings::claude_max_turns();
		$turn = (int) $conv['turn'] + 1;
		$pub  = isset( $conv['published'] ) ? $conv['published'] : array();

		$inventory = null;
		if ( 'profile' === $mode ) {
			if ( empty( $conv['inventory'] ) || ! is_array( $conv['inventory'] ) ) {
				$inv = class_exists( 'SHAMGRCO_Wizard' ) ? SHAMGRCO_Wizard::site_inventory() : array( 'error' => 'wizard missing' );
				if ( ! is_array( $inv ) || ! $inv ) {
					$inv = array( 'error' => 'empty inventory', 'home' => array( 'error' => 'unavailable' ) );
				}
				$conv['inventory'] = $inv;
				SHAMGRCO_Store::put( $conv_key, $conv );
			}
			$inventory = $conv['inventory'];
		}

		$payload = array(
			'model'      => SHAMGRCO_Settings::claude_model(),
			'max_tokens' => SHAMGRCO_Settings::claude_max_tokens(),
			'system'     => self::system_blocks( $mode, $inventory ),
			'tools'      => self::tools( $mode ),
			'messages'   => $conv['messages'],
		);
		// Claude Sonnet 5.5+ rejects tool_choice type "tool" / "any" (HTTP 400).
		// Nudge via user message instead of forcing a tool; "none" remains OK for Ask turn caps.
		if ( 'report' === $mode ) {
			if ( empty( $pub['report'] ) && $turn >= $max ) {
				$conv['messages'][] = array(
					'role'    => 'user',
					'content' => 'Stop researching. Call publish_report now with the Overview report (headline, summary, findings, tab_notes, funnel_read). Do not call other tools this turn.',
				);
				$payload['messages'] = $conv['messages'];
			} elseif ( ! empty( $pub['report'] ) && empty( $pub['plan'] ) && $turn >= $max + 1 ) {
				$conv['messages'][] = array(
					'role'    => 'user',
					'content' => 'Call publish_plan now with the full Action plan. Do not call other tools this turn.',
				);
				$payload['messages'] = $conv['messages'];
			}
		} elseif ( 'profile' === $mode ) {
			if ( empty( $pub['model'] ) && $turn >= $max ) {
				$conv['messages'][] = array(
					'role'    => 'user',
					'content' => 'Publish a complete valid model now via publish_model: non-empty context (≥~120 chars), site_kind (services, shop or content), catalog_mode (bool; true for Woo catalog-only → prefer shop + catalog_mode; always false for content), and regex_brand; hub key home (paths OK, no seeds required, put contact on home); at least one money hub with paths and seeds on each language side actually in use (do not invent a second language without WPML/Polylang; shop or catalog → root woocommerce.cats archives with child paths nested under the parent + kind-matching seeds/core, not leaf tech peer hubs or PDP dumps; services without catalog → service landings + hire/cost seeds; content → top category/tag topic hubs + evergreen topical seeds); audit_pages array including /. Do not invent milestones. Call publish_model only this turn (no other tools).',
				);
				$payload['messages'] = $conv['messages'];
			}
		} elseif ( $turn >= $max ) {
			$payload['tool_choice'] = array( 'type' => 'none' );
		}
		$job['progress'] = 'AI turn ' . $turn . ( in_array( $mode, array( 'report', 'profile' ), true ) ? ' of ~' . ( $max + 1 ) : '' );
		$r               = SHAMGRCO_Claude::messages( $payload, 300, $mode );
		if ( is_wp_error( $r ) ) {
			// Plain text: job UI uses textContent / JSON; do not HTML-escape here (avoids &quot; in the log).
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message is not echoed as HTML; jobs decode entities for display.
			throw new Exception( $r->get_error_message() );
		}
		if ( ! empty( $r['model'] ) ) {
			$conv['response_model'] = sanitize_text_field( (string) $r['model'] );
		}
		$u                          = isset( $r['usage'] ) ? $r['usage'] : array();
		$conv['usage']['in']        += ( isset( $u['input_tokens'] ) ? $u['input_tokens'] : 0 ) + ( isset( $u['cache_creation_input_tokens'] ) ? $u['cache_creation_input_tokens'] : 0 );
		$conv['usage']['cache_read'] += isset( $u['cache_read_input_tokens'] ) ? $u['cache_read_input_tokens'] : 0;
		$conv['usage']['out']       += isset( $u['output_tokens'] ) ? $u['output_tokens'] : 0;
		$content                    = isset( $r['content'] ) ? $r['content'] : array();
		$conv['messages'][]         = array( 'role' => 'assistant', 'content' => $content );
		$conv['turn']               = $turn;

		$results = array();
		$texts   = array();
		$paused  = false;
		$skipped = array();
		$profile_tools = array( 'fetch_site_page', 'search_site_content', 'ask_user', 'publish_model' );
		foreach ( $content as $b ) {
			if ( ! is_array( $b ) || empty( $b['type'] ) ) {
				continue;
			}
			if ( 'text' === $b['type'] ) {
				$texts[] = isset( $b['text'] ) ? $b['text'] : '';
			} elseif ( 'tool_use' === $b['type'] ) {
				$in = isset( $b['input'] ) ? $b['input'] : array();
				if ( ! is_array( $in ) ) {
					$in = array();
				}
				if ( $paused ) {
					// After ask_user, do not run further tools; stash results for resume (API needs all tool_results).
					$skipped[] = array( 'type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => 'Skipped: waiting for user answer.' );
					continue;
				}
				if ( 'publish_report' === $b['name'] ) {
					$pub['report'] = $in;
					$job['log'][]  = 'AI → publish_report';
					// Persist Overview advice immediately so a later turn failure does not waste it.
					try {
						self::save_report(
							array(
								'report' => $in,
								'plan'   => isset( $pub['plan'] ) ? $pub['plan'] : array(),
							),
							$conv['usage'],
							isset( $conv['response_model'] ) ? $conv['response_model'] : '',
							array(
								'incomplete'        => empty( $pub['plan'] ),
								'incomplete_parts'  => empty( $pub['plan'] ) ? array( 'plan' ) : array(),
								'incomplete_reason' => empty( $pub['plan'] ) ? 'Waiting for publish_plan.' : '',
							)
						);
						$job['log'][] = empty( $pub['plan'] )
							? 'Saved Overview advice (Action plan still pending).'
							: 'Saved Overview advice.';
					} catch ( Exception $ex ) {
						$job['log'][] = 'Could not save Overview advice yet: ' . $ex->getMessage();
					}
					$res = 'Saved. Now call publish_plan with the full updated action plan.';
				} elseif ( 'publish_plan' === $b['name'] ) {
					$pub['plan']  = isset( $in['plan'] ) ? $in['plan'] : array();
					$job['log'][] = 'AI → publish_plan';
					$res          = 'Saved.';
				} elseif ( 'ask_user' === $b['name'] && in_array( $mode, array( 'profile', 'report' ), true ) ) {
					$ask = self::normalize_ask_user_input( $in );
					$q   = sanitize_textarea_field( $ask['question'] );
					if ( '' === $q ) {
						$res = 'ERROR: ask_user requires a non-empty question.';
						$results[] = array( 'type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => $res );
						continue;
					}
					$opts = array();
					foreach ( $ask['options'] as $opt ) {
						$opts[] = sanitize_text_field( $opt );
					}
					$note = sanitize_textarea_field( $ask['note'] );
					$job['status']              = 'waiting_user';
					$job['pending_ask']         = array(
						'question' => $q,
						'options'  => $opts,
						'note'     => $note,
					);
					$job['pending_question']    = $q; // Compat for older JS / logs.
					$job['pending_tool_use_id'] = $b['id'];
					$job['progress']            = __( 'Waiting for your answer', 'shambix-growth-console' );
					$job['log'][]               = 'AI asked: ' . mb_substr( $q, 0, 160 );
					$conv['transcript'][]       = array(
						'role' => 'assistant',
						'text' => $ask['display'],
						'ask'  => $job['pending_ask'],
					);
					$paused                     = true;
					continue;
				} elseif ( 'publish_model' === $b['name'] && 'profile' === $mode ) {
					$job['log'][] = 'AI → publish_model';
					$saved        = self::publish_model( isset( $in['model'] ) ? $in['model'] : array(), $job );
					if ( is_wp_error( $saved ) ) {
						$res = 'ERROR: ' . $saved->get_error_message() . ' Fix the model and call publish_model again.';
					} else {
						$pub['model'] = true;
						$res          = 'Saved. Profile marked ready.';
						$summary_bits = array();
						if ( ! empty( $texts ) ) {
							$t = trim( implode( "\n\n", $texts ) );
							if ( '' !== $t ) {
								$summary_bits[]           = $t;
								$conv['transcript'][]     = array( 'role' => 'assistant', 'text' => $t );
							}
						}
						if ( ! empty( $in['notes'] ) ) {
							$n = sanitize_textarea_field( $in['notes'] );
							if ( '' !== $n ) {
								$summary_bits[]       = $n;
								$conv['transcript'][] = array( 'role' => 'assistant', 'text' => $n );
							}
						}
						if ( $summary_bits && ! empty( $job['edit_flash'] ) && is_array( $job['edit_flash'] ) ) {
							$job['edit_flash']['summary'] = trim( implode( "\n\n", $summary_bits ) );
							$uid_flash = ! empty( $job['user_id'] ) ? (int) $job['user_id'] : (int) get_current_user_id();
							SHAMGRCO_Profiles::set_edit_flash( $job['edit_flash'], $uid_flash );
						}
					}
				} else {
					if ( 'profile' === $mode && ! in_array( $b['name'], $profile_tools, true ) ) {
						$res = 'ERROR: tool not available in profile mode.';
					} else {
						$job['log'][] = 'AI → ' . $b['name'] . ' ' . mb_substr( wp_json_encode( $in, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 160 );
						$res          = self::run_tool( $b['name'], $in );
						if ( mb_strlen( $res ) > 14000 ) {
							$res = mb_substr( $res, 0, 14000 ) . '… [truncated]';
						}
					}
				}
				$results[] = array( 'type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => $res );
			}
		}
		$conv['published'] = $pub;
		$finished          = false;

		if ( $paused ) {
			// Keep assistant message. Prior tool_results (before ask_user) + skipped (after) resume with the answer.
			$job['pending_prior_results']   = $results;
			$job['pending_skipped_results'] = $skipped;
			SHAMGRCO_Store::put( $conv_key, $conv );
			return false;
		}

		if ( 'report' === $mode ) {
			if ( ! empty( $pub['report'] ) && ! empty( $pub['plan'] ) ) {
				self::save_report(
					$pub,
					$conv['usage'],
					isset( $conv['response_model'] ) ? $conv['response_model'] : '',
					array(
						'incomplete'        => false,
						'incomplete_parts'  => array(),
						'incomplete_reason' => '',
					)
				);
				$finished = true;
			} elseif ( $results ) {
				$conv['messages'][] = array( 'role' => 'user', 'content' => $results );
			} else {
				$conv['messages'][] = array(
					'role'    => 'user',
					'content' => empty( $pub['report'] )
						? 'Please call publish_report now (or ask_user once if a critical ambiguity would make advice wrong).'
						: 'Please call publish_plan now.',
				);
			}
			if ( ! $finished && $turn >= $max + 3 ) {
				throw new Exception( 'AI did not publish a complete report within the turn limit. Overview advice may still have been saved if publish_report ran; Regenerate AI advice runs a full new analysis (it does not resume).' );
			}
		} elseif ( 'profile' === $mode ) {
			if ( ! empty( $pub['model'] ) ) {
				$finished = true;
			} elseif ( $results ) {
				$conv['messages'][] = array( 'role' => 'user', 'content' => $results );
			} else {
				$conv['messages'][] = array( 'role' => 'user', 'content' => 'Continue. Call ask_user only if a real ambiguity remains (with options when possible), then publish_model when the model is complete.' );
			}
			if ( ! $finished && $turn >= $max + 3 ) {
				throw new Exception( 'AI did not publish a site-model within the turn limit.' );
			}
		} else {
			if ( $results ) {
				$conv['messages'][] = array( 'role' => 'user', 'content' => $results );
			} else {
				$conv['answer']       = trim( implode( "\n\n", $texts ) );
				$conv['transcript'][] = array( 'role' => 'assistant', 'text' => $conv['answer'], 'usage' => $conv['usage'] );
				$finished             = true;
			}
		}
		SHAMGRCO_Store::put( $conv_key, $conv );
		return $finished;
	}

	/**
	 * Public post types searchable by Claude (post + page + public non-builtin, capped).
	 * @return string[]
	 */
	public static function searchable_post_types() {
		$allow = array( 'post', 'page' );
		foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'names' ) as $name ) {
			$allow[] = $name;
			if ( count( $allow ) >= 20 ) {
				break;
			}
		}
		return array_values( array_unique( $allow ) );
	}

	/** Coerce audit_pages on merged model to a string path list including /. @return array|WP_Error */
	public static function coerce_audit_pages( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return array( '/' );
		}
		if ( is_string( $raw ) ) {
			$parts = preg_split( '/\r\n|\r|\n/', $raw );
			$list  = array();
			foreach ( (array) $parts as $p ) {
				$p = trim( (string) $p );
				if ( '' !== $p ) {
					$list[] = $p;
				}
			}
		} elseif ( is_array( $raw ) ) {
			$list = array();
			foreach ( $raw as $p ) {
				if ( ! is_scalar( $p ) ) {
					return new WP_Error( 'shamgrco_model', 'audit_pages must be an array of path strings.' );
				}
				$p = trim( (string) $p );
				if ( '' !== $p ) {
					$list[] = $p;
				}
			}
		} else {
			return new WP_Error( 'shamgrco_model', 'audit_pages must be a string list of paths.' );
		}
		$list = array_values( array_unique( $list ) );
		if ( ! $list ) {
			return new WP_Error( 'shamgrco_model', 'audit_pages must include at least /.' );
		}
		if ( ! in_array( '/', $list, true ) ) {
			array_unshift( $list, '/' );
		}
		return $list;
	}

	/**
	 * Raised publish bar on merged+filtered model (money hubs only for seeds; home exempt).
	 * @return true|WP_Error
	 */
	public static function validate_model_for_publish( $model ) {
		$model = (array) $model;
		$ctx   = isset( $model['context'] ) ? trim( (string) $model['context'] ) : '';
		$brand = isset( $model['regex_brand'] ) ? trim( (string) $model['regex_brand'] ) : '';
		$hubs  = isset( $model['hubs'] ) && is_array( $model['hubs'] ) ? $model['hubs'] : array();
		if ( mb_strlen( $ctx ) < 120 ) {
			return new WP_Error( 'shamgrco_model', 'context must be a concrete business paragraph (≥ ~120 characters).' );
		}
		if ( '' === $brand ) {
			return new WP_Error( 'shamgrco_model', 'regex_brand is required and must be non-empty.' );
		}
		$kind = isset( $model['site_kind'] ) ? SHAMGRCO_Profiles::parse_site_kind( $model['site_kind'] ) : null;
		if ( null === $kind ) {
			return new WP_Error( 'shamgrco_model', 'site_kind must be services, shop or content.' );
		}
		if ( empty( $hubs['home'] ) || ! is_array( $hubs['home'] ) ) {
			return new WP_Error( 'shamgrco_model', 'hubs must include a home hub (put contact paths on home, do not invent a contact hub).' );
		}
		$money_ok  = false;
		$has_paths = false;
		foreach ( $hubs as $hid => $h ) {
			if ( ! is_array( $h ) ) {
				return new WP_Error( 'shamgrco_model', 'hub "' . $hid . '" must be an object.' );
			}
			$lang_codes = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::hub_lang_codes( $h ) : array();
			foreach ( $h as $hk => $hv ) {
				if ( is_string( $hk ) && preg_match( '/^page_([a-z]{2})$/', $hk, $pm ) && ! empty( $hv ) ) {
					if ( ! in_array( $pm[1], $lang_codes, true ) ) {
						$lang_codes[] = $pm[1];
					}
				}
			}
			$side_in_use = false;
			foreach ( $lang_codes as $code ) {
				if ( ( ! empty( $h[ $code ] ) && is_array( $h[ $code ] ) ) || ! empty( $h[ 'page_' . $code ] ) ) {
					$side_in_use = true;
					break;
				}
			}
			if ( $side_in_use || ( ! empty( $h['legacy'] ) && is_array( $h['legacy'] ) ) ) {
				$has_paths = true;
			}
			if ( 'home' === $hid ) {
				continue;
			}
			if ( $side_in_use || ( ! empty( $h['legacy'] ) && is_array( $h['legacy'] ) ) ) {
				$money_ok   = true;
				$any_seeds  = false;
				foreach ( $lang_codes as $code ) {
					$in_use = ( ! empty( $h[ $code ] ) && is_array( $h[ $code ] ) ) || ! empty( $h[ 'page_' . $code ] );
					if ( $in_use && empty( $h[ 'seeds_' . $code ] ) ) {
						return new WP_Error( 'shamgrco_model', 'money hub "' . $hid . '" uses ' . $code . ' paths/page_' . $code . ' but seeds_' . $code . ' is empty.' );
					}
					if ( ! empty( $h[ 'seeds_' . $code ] ) ) {
						$any_seeds = true;
					}
				}
				if ( empty( $h['core'] ) && ! $any_seeds ) {
					return new WP_Error( 'shamgrco_model', 'money hub "' . $hid . '" needs core and/or seeds.' );
				}
			}
		}
		if ( ! $has_paths ) {
			return new WP_Error( 'shamgrco_model', 'At least one hub must include paths (language sides, legacy, or page_*).' );
		}
		if ( ! $money_ok ) {
			return new WP_Error( 'shamgrco_model', 'Add at least one money hub (not home) with service/product paths.' );
		}
		$audit = self::coerce_audit_pages( isset( $model['audit_pages'] ) ? $model['audit_pages'] : null );
		if ( is_wp_error( $audit ) ) {
			return $audit;
		}
		return true;
	}

	/**
	 * Validate + merge AI model onto read_model(), write, mark ready.
	 * @return true|WP_Error
	 */
	/**
	 * Shop only: fold money hubs whose canonical path sits under another hub's path into that parent.
	 * Stops peer hubs for leaf tech/feature subcategories when AI republishes them.
	 *
	 * @param array $model Filtered model.
	 * @return array{0:array,1:string[]} [model, list of "child→parent" fold notes]
	 */
	public static function fold_shop_child_hubs( $model ) {
		$model = is_array( $model ) ? $model : array();
		$notes = array();
		$kind  = class_exists( 'SHAMGRCO_Profiles' )
			? SHAMGRCO_Profiles::normalize_site_kind( isset( $model['site_kind'] ) ? $model['site_kind'] : 'services' )
			: 'services';
		$catalog = class_exists( 'SHAMGRCO_Profiles' )
			? SHAMGRCO_Profiles::normalize_catalog_mode( isset( $model['catalog_mode'] ) ? $model['catalog_mode'] : false )
			: false;
		// Shop or catalog: category hubs (catalog → lead KPIs; prefer site_kind=shop). Fold leaf peer hubs.
		if ( ( 'shop' !== $kind && ! $catalog ) || empty( $model['hubs'] ) || ! is_array( $model['hubs'] ) ) {
			return array( $model, $notes );
		}
		$hubs = $model['hubs'];
		$path_of = function ( $h ) {
			if ( ! is_array( $h ) ) {
				return '';
			}
			$codes = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::hub_lang_codes( $h ) : array();
			foreach ( $codes as $code ) {
				$k = 'page_' . $code;
				if ( ! empty( $h[ $k ] ) && class_exists( 'SHAMGRCO_Collector' ) ) {
					return SHAMGRCO_Collector::path_key( $h[ $k ] );
				}
				if ( ! empty( $h[ $k ] ) ) {
					return (string) $h[ $k ];
				}
			}
			foreach ( $codes as $side ) {
				if ( empty( $h[ $side ] ) || ! is_array( $h[ $side ] ) ) {
					continue;
				}
				foreach ( $h[ $side ] as $u ) {
					if ( ! $u ) {
						continue;
					}
					return class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path_key( $u ) : (string) $u;
				}
			}
			return '';
		};
		$guard = 0;
		while ( $guard++ < 30 ) {
			$paths = array();
			foreach ( $hubs as $k => $h ) {
				if ( 'home' === $k ) {
					continue;
				}
				$p = $path_of( $h );
				if ( $p && '/' !== $p ) {
					$paths[ $k ] = $p;
				}
			}
			$child_key  = '';
			$parent_key = '';
			$best_child = 0;
			foreach ( $paths as $ck => $cp ) {
				$clen = strlen( $cp );
				foreach ( $paths as $pk => $pp ) {
					if ( $ck === $pk || strlen( $pp ) >= $clen ) {
						continue;
					}
					if ( 0 !== strpos( $cp, $pp ) ) {
						continue;
					}
					// Prefer deepest child (longest path) so grandchild folds before parent.
					if ( $clen > $best_child ) {
						$child_key  = $ck;
						$parent_key = $pk;
						$best_child = $clen;
					}
				}
			}
			if ( ! $child_key || ! $parent_key || empty( $hubs[ $child_key ] ) || empty( $hubs[ $parent_key ] ) ) {
				break;
			}
			$child = $hubs[ $child_key ];
			$bucket = array( 'legacy' => isset( $child['legacy'] ) && is_array( $child['legacy'] ) ? $child['legacy'] : array() );
			$child_codes = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::hub_lang_codes( $child ) : array();
			foreach ( $child_codes as $side ) {
				$bucket[ $side ] = isset( $child[ $side ] ) && is_array( $child[ $side ] ) ? $child[ $side ] : array();
				if ( ! empty( $child[ 'page_' . $side ] ) ) {
					$bucket[ $side ][] = $child[ 'page_' . $side ];
				}
			}
			// Route each child path to the money hub with the longest matching path prefix (not only the fold parent).
			$remain_paths = $paths;
			unset( $remain_paths[ $child_key ] );
			foreach ( array_keys( $bucket ) as $side ) {
				foreach ( array_unique( array_filter( array_map( 'strval', $bucket[ $side ] ) ) ) as $u ) {
					$uk = class_exists( 'SHAMGRCO_Collector' ) ? SHAMGRCO_Collector::path_key( $u ) : $u;
					$dest = $parent_key;
					$best = 0;
					foreach ( $remain_paths as $pk => $pp ) {
						if ( strlen( $pp ) > $best && strlen( $pp ) < strlen( $uk ) && 0 === strpos( $uk, $pp ) ) {
							$dest = $pk;
							$best = strlen( $pp );
						}
					}
					if ( empty( $hubs[ $dest ][ $side ] ) || ! is_array( $hubs[ $dest ][ $side ] ) ) {
						$hubs[ $dest ][ $side ] = array();
					}
					$hubs[ $dest ][ $side ][] = $u;
					$hubs[ $dest ][ $side ] = array_values( array_unique( $hubs[ $dest ][ $side ] ) );
				}
			}
			unset( $hubs[ $child_key ] );
			$notes[] = $child_key . '→' . $parent_key;
		}
		$model['hubs'] = $hubs;
		return array( $model, $notes );
	}

	public static function publish_model( $incoming, &$job ) {
		$incoming = (array) $incoming;
		// Owner standing rules are Profiles-UI only; never let publish_model overwrite them.
		unset( $incoming['advice_lang_override'], $incoming['business_context'], $incoming['owner_constraints'] );
		// peer_sites: omit → keep base; confirmed non-empty → write; empty invent → do not wipe owner list.
		$incoming_has_peers = array_key_exists( 'peer_sites', $incoming );
		$incoming_peers     = $incoming_has_peers ? $incoming['peer_sites'] : null;
		if ( $incoming_has_peers ) {
			unset( $incoming['peer_sites'] );
		}
		// Check-mode: empty history fields mean "omit" (do not wipe base).
		$job_mode = isset( $job['mode'] ) ? $job['mode'] : '';
		if ( 'check' === $job_mode ) {
			foreach ( array( 'milestones', 'changelog', 'change_date' ) as $hk ) {
				if ( ! array_key_exists( $hk, $incoming ) ) {
					continue;
				}
				$v = $incoming[ $hk ];
				$empty = ( null === $v )
					|| ( is_array( $v ) && ! $v )
					|| ( is_string( $v ) && '' === trim( $v ) );
				if ( $empty ) {
					unset( $incoming[ $hk ] );
				}
			}
		}
		if ( ! class_exists( 'SHAMGRCO_Profiles' ) ) {
			return new WP_Error( 'shamgrco_model', 'Profiles not available.' );
		}
		$pid = ! empty( $job['profile_id'] ) ? $job['profile_id'] : SHAMGRCO_Profiles::current();
		if ( ! $pid ) {
			$pid = SHAMGRCO_Profiles::default_id();
		}
		$base = SHAMGRCO_Profiles::read_model( $pid );
		if ( ! is_array( $base ) ) {
			$base = SHAMGRCO_Profiles::empty_model();
		}
		$preserve_owner_constraints = isset( $base['owner_constraints'] ) ? (string) $base['owner_constraints'] : '';
		// Build must send site_kind; check may omit it to keep the base value. Reject garbage either way.
		if ( array_key_exists( 'site_kind', $incoming ) ) {
			if ( null === SHAMGRCO_Profiles::parse_site_kind( $incoming['site_kind'] ) ) {
				return new WP_Error( 'shamgrco_model', 'site_kind must be services, shop or content.' );
			}
		} elseif ( 'check' !== $job_mode ) {
			return new WP_Error( 'shamgrco_model', 'site_kind is required (services, shop or content).' );
		}
		$merged = array_merge( $base, $incoming );
		$merged = SHAMGRCO_Profiles::filter_model( $merged );
		$merged['owner_constraints'] = $preserve_owner_constraints;
		$base_peers = isset( $base['peer_sites'] ) ? SHAMGRCO_Profiles::sanitize_peer_sites( $base['peer_sites'] ) : array();
		if ( $incoming_has_peers ) {
			$san_peers = SHAMGRCO_Profiles::sanitize_peer_sites( $incoming_peers );
			if ( $san_peers ) {
				$merged['peer_sites'] = $san_peers;
			} elseif ( $base_peers ) {
				// Empty invent must not wipe an owner-confirmed list (clear peers in Profiles UI).
				$merged['peer_sites'] = $base_peers;
				$job['log'][]         = 'peer_sites empty in publish_model; kept existing list (confirm clear in Profiles).';
			} else {
				$merged['peer_sites'] = array();
			}
		} else {
			$merged['peer_sites'] = $base_peers;
		}
		$merged['site_kind']    = SHAMGRCO_Profiles::normalize_site_kind( isset( $merged['site_kind'] ) ? $merged['site_kind'] : 'services' );
		$merged['catalog_mode'] = SHAMGRCO_Profiles::normalize_catalog_mode( isset( $merged['catalog_mode'] ) ? $merged['catalog_mode'] : false );
		if ( 'content' === $merged['site_kind'] ) {
			$merged['catalog_mode'] = false;
		}
		// Catalog = product chrome + lead KPIs; prefer shop when products are primary (do not force services).
		if ( $merged['catalog_mode'] && 'services' === $merged['site_kind'] ) {
			$job['log'][] = 'catalog_mode with site_kind=services (edge case). Prefer shop + catalog_mode when Woo products/categories are the main frontend.';
		} elseif ( $merged['catalog_mode'] ) {
			$job['log'][] = 'catalog_mode=true with site_kind=shop (category hubs; leads KPI; missing purchases expected).';
		}
		$fold = self::fold_shop_child_hubs( $merged );
		$merged = $fold[0];
		$folded = $fold[1];
		if ( $folded ) {
			$job['log'][] = 'Folded shop child hub(s) into parent: ' . implode( ', ', $folded );
		}
		$audit  = self::coerce_audit_pages( isset( $merged['audit_pages'] ) ? $merged['audit_pages'] : null );
		if ( is_wp_error( $audit ) ) {
			return $audit;
		}
		$merged['audit_pages'] = $audit;
		$ok = self::validate_model_for_publish( $merged );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		// Soft warnings (job log only).
		if ( empty( $merged['regex_buyer'] ) && 'content' !== $merged['site_kind'] ) {
			$job['log'][] = 'Note: regex_buyer is empty, buyer vs hobby classification may be weak.';
		}
		$mods = isset( $merged['modifiers'] ) && is_array( $merged['modifiers'] ) ? $merged['modifiers'] : array();
		$thin = true;
		foreach ( $mods as $ml => $list ) {
			if ( ! empty( $list ) && is_array( $list ) ) {
				foreach ( $list as $m ) {
					if ( '' !== trim( (string) $m ) ) {
						$thin = false;
						break 2;
					}
				}
			}
		}
		if ( $thin ) {
			$job['log'][] = 'Note: modifiers are empty beyond "", keyword expansion will be thin.';
		}
		$paths_changed = self::model_paths_need_refresh( $base, $merged );
		$existing      = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::model_was_populated( $base ) : false;
		$sections      = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::model_changed_sections( $base, $merged ) : array();
		$hubs_before   = ( isset( $base['hubs'] ) && is_array( $base['hubs'] ) ) ? array_keys( $base['hubs'] ) : array();
		$hubs_after    = ( isset( $merged['hubs'] ) && is_array( $merged['hubs'] ) ) ? array_keys( $merged['hubs'] ) : array();
		if ( ! SHAMGRCO_Profiles::write_model( $pid, $merged ) ) {
			return new WP_Error( 'shamgrco_model', 'Failed to write model.json.' );
		}
		SHAMGRCO_Profiles::set_profile_status( $pid, 'ready', array(
			'profile_checked_at' => gmdate( 'c' ),
			'profile_source'     => 'claude_' . ( isset( $job['mode'] ) ? $job['mode'] : 'build' ),
		) );
		if ( class_exists( 'SHAMGRCO_Wizard' ) ) {
			SHAMGRCO_Wizard::stamp_inventory_fp( $pid );
		}
		$uid = ! empty( $job['user_id'] ) ? (int) $job['user_id'] : (int) get_current_user_id();
		$mode_slug = ( 'check' === $job_mode ) ? 'ai_check' : 'ai_build';
		$notes     = array();
		if ( $folded ) {
			$notes[] = sprintf(
				/* translators: %s: child→parent hub fold list */
				__( 'Folded leaf category hub(s) into parent: %s', 'shambix-growth-console' ),
				implode( ', ', $folded )
			);
		}
		$hubs_removed = array_values( array_diff( $hubs_before, $hubs_after ) );
		$hubs_added   = array_values( array_diff( $hubs_after, $hubs_before ) );
		$flash        = array(
			'ok'            => true,
			'source'        => $mode_slug,
			'profile_id'    => $pid,
			'existing'      => $existing,
			'sections'      => $sections,
			'paths_refresh' => $paths_changed,
			'notes'         => $notes,
			'hubs_before'   => $hubs_before,
			'hubs_after'    => $hubs_after,
			'hubs_removed'  => $hubs_removed,
			'hubs_added'    => $hubs_added,
		);
		SHAMGRCO_Profiles::set_edit_flash( $flash, $uid );
		$job['edit_flash'] = $flash;
		if ( $paths_changed ) {
			if ( $uid ) {
				set_transient( 'shamgrco_notice_refresh_' . $uid, 1, DAY_IN_SECONDS );
			}
			$job['log'][] = 'Model published; profile ' . $pid . ' marked ready. Refresh data to apply hub URL map.';
		} else {
			if ( $uid ) {
				delete_transient( 'shamgrco_notice_refresh_' . $uid );
			}
			$job['log'][] = 'Model published; profile ' . $pid . ' marked ready. Hub paths and audit pages unchanged; no Refresh required for the URL map.';
		}
		return true;
	}

	/**
	 * True when hub URL lists or audit_pages changed (dashboard Refresh needed for URL map / audits).
	 *
	 * @param array $prev previous model
	 * @param array $next new model
	 */
	public static function model_paths_need_refresh( $prev, $next ) {
		return self::model_hub_paths_fp( $prev ) !== self::model_hub_paths_fp( $next )
			|| self::model_audit_pages_fp( $prev ) !== self::model_audit_pages_fp( $next );
	}

	/**
	 * @param array $model model
	 * @return string
	 */
	private static function model_hub_paths_fp( $model ) {
		$hubs = ( is_array( $model ) && isset( $model['hubs'] ) && is_array( $model['hubs'] ) ) ? $model['hubs'] : array();
		$out  = array();
		foreach ( $hubs as $key => $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$row   = array();
			$sides = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::hub_lang_codes( $h ) : array();
			$sides[] = 'legacy';
			foreach ( array_unique( $sides ) as $lang ) {
				$paths = isset( $h[ $lang ] ) ? (array) $h[ $lang ] : array();
				$norm  = array();
				foreach ( $paths as $u ) {
					$u = is_string( $u ) ? trim( $u ) : '';
					if ( '' !== $u ) {
						$norm[] = $u;
					}
				}
				sort( $norm );
				$row[ $lang ] = array_values( $norm );
			}
			$out[ (string) $key ] = $row;
		}
		ksort( $out );
		return wp_json_encode( $out );
	}

	/**
	 * @param array $model model
	 * @return string
	 */
	private static function model_audit_pages_fp( $model ) {
		$pages = ( is_array( $model ) && isset( $model['audit_pages'] ) ) ? (array) $model['audit_pages'] : array();
		$norm  = array();
		foreach ( $pages as $p ) {
			$p = is_string( $p ) ? trim( $p ) : '';
			if ( '' !== $p ) {
				$norm[] = $p;
			}
		}
		sort( $norm );
		return wp_json_encode( array_values( $norm ) );
	}

	/**
	 * Persist AI Overview (+ optional plan). Pass $meta to mark incomplete runs.
	 *
	 * @param array  $pub            published tool payloads (report, plan)
	 * @param array  $usage          token usage counters
	 * @param string $response_model model id from API
	 * @param array  $meta           optional: incomplete, incomplete_parts, incomplete_reason
	 */
	private static function save_report( $pub, $usage, $response_model = '', $meta = array() ) {
		$rep = isset( $pub['report'] ) ? $pub['report'] : null;
		if ( ! is_array( $rep ) ) {
			throw new Exception( 'AI publish_report returned an invalid report payload.' );
		}
		$sevs = array( 'crit', 'warn', 'good', 'info' );
		$imps = array( 'Critical', 'High', 'Medium', 'Low' );
		$verdict = array();
		foreach ( isset( $rep['verdict'] ) ? (array) $rep['verdict'] : array() as $v ) {
			// Claude sometimes returns plain strings instead of {sev,msg} objects.
			if ( is_string( $v ) ) {
				$v = array( 'sev' => 'info', 'msg' => $v );
			}
			if ( ! is_array( $v ) ) {
				continue;
			}
			$verdict[] = array(
				'sev' => isset( $v['sev'] ) && in_array( $v['sev'], $sevs, true ) ? $v['sev'] : 'info',
				'msg' => sanitize_text_field( isset( $v['msg'] ) ? $v['msg'] : '' ),
			);
		}
		$sections = array();
		foreach ( isset( $rep['sections'] ) ? (array) $rep['sections'] : array() as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$items = array();
			foreach ( isset( $s['items'] ) ? (array) $s['items'] : array() as $it ) {
				if ( is_string( $it ) ) {
					$it = array( 'action' => $it, 'why' => '' );
				}
				if ( ! is_array( $it ) ) {
					continue;
				}
				$items[] = array(
					'action' => sanitize_textarea_field( isset( $it['action'] ) ? $it['action'] : '' ),
					'why'    => sanitize_textarea_field( isset( $it['why'] ) ? $it['why'] : '' ),
					'page'   => sanitize_text_field( isset( $it['page'] ) ? $it['page'] : '' ),
					'impact' => isset( $it['impact'] ) && in_array( $it['impact'], $imps, true ) ? $it['impact'] : '',
				);
			}
			$sections[] = array(
				'title' => sanitize_text_field( isset( $s['title'] ) ? $s['title'] : '' ),
				'items' => $items,
			);
		}
		$tab_notes = array();
		if ( isset( $rep['tab_notes'] ) && is_array( $rep['tab_notes'] ) ) {
			foreach ( array( 'funnels', 'queries', 'hubs', 'keywords', 'pages', 'geo', 'sales', 'tracking', 'plan' ) as $tk ) {
				if ( ! empty( $rep['tab_notes'][ $tk ] ) && is_scalar( $rep['tab_notes'][ $tk ] ) ) {
					$tab_notes[ $tk ] = sanitize_textarea_field( (string) $rep['tab_notes'][ $tk ] );
				}
			}
		}
		// Funnels stage chart reading: summary + per-step badge/note (keys = step the change leads into).
		$funnel_read = class_exists( 'SHAMGRCO_Plan_Util' )
			? SHAMGRCO_Plan_Util::sanitize_funnel_read( isset( $rep['funnel_read'] ) ? $rep['funnel_read'] : null )
			: null;
		$incomplete = ! empty( $meta['incomplete'] );
		$parts      = ( ! empty( $meta['incomplete_parts'] ) && is_array( $meta['incomplete_parts'] ) )
			? array_values( array_map( 'sanitize_key', $meta['incomplete_parts'] ) )
			: array();
		$report = array(
			'generated'         => SHAMGRCO_Collector::today()->format( 'Y-m-d H:i' ),
			'model'             => $response_model ? sanitize_text_field( (string) $response_model ) : SHAMGRCO_Settings::claude_model(),
			'headline'          => sanitize_text_field( isset( $rep['headline'] ) ? $rep['headline'] : '' ),
			'summary'           => sanitize_textarea_field( isset( $rep['summary'] ) ? $rep['summary'] : '' ),
			'verdict'           => $verdict,
			'sections'          => $sections,
			'tab_notes'         => $tab_notes,
			'funnel_read'       => $funnel_read,
			'usage'             => $usage,
			'incomplete'        => $incomplete,
			'incomplete_parts'  => $parts,
			'incomplete_reason' => $incomplete ? sanitize_textarea_field( isset( $meta['incomplete_reason'] ) ? (string) $meta['incomplete_reason'] : '' ) : '',
		);

		$plan     = array();
		$seen     = array();
		$ignored  = SHAMGRCO_Profiles::get_plan_ignored();
		$done_map = SHAMGRCO_Profiles::get_plan_done();
		$statuses = array( 'todo', 'partial', 'done', 'ignored' );
		foreach ( isset( $pub['plan'] ) ? (array) $pub['plan'] : array() as $t ) {
			if ( is_string( $t ) ) {
				$t = array( 'task' => $t, 'id' => '', 'phase' => 'This week', 'area' => 'Other', 'impact' => 'Medium', 'status' => 'todo' );
			}
			if ( ! is_array( $t ) ) {
				continue;
			}
			$id = sanitize_key( isset( $t['id'] ) ? $t['id'] : '' );
			if ( ! $id || isset( $seen[ $id ] ) ) {
				$id = 'n' . substr( md5( wp_json_encode( $t ) ), 0, 5 );
			}
			$seen[ $id ] = 1;
			$status      = isset( $t['status'] ) && in_array( $t['status'], $statuses, true ) ? $t['status'] : 'todo';
			// User ignore / done maps win over Claude flipping status back.
			$ign_row = isset( $ignored[ $id ] ) ? $ignored[ $id ] : null;
			if ( SHAMGRCO_Plan_Util::ignore_on( $ign_row ) ) {
				$status = 'ignored';
				if ( ! is_array( $ign_row ) ) {
					$ignored[ $id ] = array( 'reason' => is_string( $ign_row ) ? $ign_row : '', 'at' => gmdate( 'Y-m-d' ) );
				}
			} elseif ( SHAMGRCO_Plan_Util::tick_on( isset( $done_map[ $id ] ) ? $done_map[ $id ] : null ) ) {
				$status = 'done';
			} elseif ( 'ignored' === $status && empty( $ignored[ $id ] ) ) {
				$ignored[ $id ] = array( 'reason' => '', 'at' => gmdate( 'Y-m-d' ) );
			}
			$phases_ok = array( 'This week', 'Weeks 2-4', 'Months 2-3' );
			$phase_raw = sanitize_text_field( isset( $t['phase'] ) ? $t['phase'] : 'This week' );
			$row = array(
				'id'     => $id,
				'phase'  => in_array( $phase_raw, $phases_ok, true ) ? $phase_raw : 'This week',
				'area'   => SHAMGRCO_Plan_Util::normalize_plan_area( isset( $t['area'] ) ? $t['area'] : '' ),
				'task'   => sanitize_textarea_field( isset( $t['task'] ) ? $t['task'] : '' ),
				'impact' => isset( $t['impact'] ) && in_array( $t['impact'], $imps, true ) ? $t['impact'] : 'Medium',
				'status' => $status,
			);
			// Optional structured "concrete edit" fields (before→after / draft rendered on the dashboard).
			$kinds = array( 'title', 'meta', 'copy', 'heading', 'faq', 'new-post', 'new-landing', 'internal-link', 'technical', 'conversion', 'tracking', 'offpage', 'local', 'measure', 'other' );
			if ( ! empty( $t['kind'] ) && in_array( $t['kind'], $kinds, true ) ) {
				$row['kind'] = $t['kind'];
			}
			foreach ( array( 'page', 'current', 'suggested', 'evidence' ) as $f ) {
				if ( isset( $t[ $f ] ) && '' !== trim( (string) $t[ $f ] ) ) {
					$row[ $f ] = ( 'page' === $f ) ? sanitize_text_field( $t[ $f ] ) : sanitize_textarea_field( $t[ $f ] );
				}
			}
			$plan[] = $row;
		}
		if ( $plan ) {
			SHAMGRCO_Profiles::save_plan( $plan );
			SHAMGRCO_Profiles::save_plan_ignored( $ignored );
		}
		SHAMGRCO_Profiles::save_ai_report( $report );
	}

	/**
	 * After a mid-job AI failure: keep any publish_report already in the conversation.
	 *
	 * @param array  $job    job (by ref; log lines appended)
	 * @param string $reason failure message
	 * @return string|false 'full' (report+plan), 'partial' (report only), or false
	 */
	public static function salvage_partial_report( &$job, $reason ) {
		$conv = SHAMGRCO_Store::get( 'conv_report' );
		if ( ! is_array( $conv ) || empty( $conv['published']['report'] ) || ! is_array( $conv['published']['report'] ) ) {
			return false;
		}
		$has_plan = ! empty( $conv['published']['plan'] ) && is_array( $conv['published']['plan'] );
		try {
			self::save_report(
				$conv['published'],
				isset( $conv['usage'] ) ? $conv['usage'] : array(),
				isset( $conv['response_model'] ) ? $conv['response_model'] : '',
				array(
					'incomplete'        => ! $has_plan,
					'incomplete_parts'  => $has_plan ? array() : array( 'plan' ),
					// Keep raw exception in the job log only; banner uses incomplete_parts + this short note.
					'incomplete_reason' => $has_plan ? '' : 'Action plan was not finished this run.',
				)
			);
			$job['log'][] = $has_plan
				? 'Recovered AI advice from this run despite the error.'
				: 'Recovered Overview advice from this run. Action plan was not published; Regenerate AI advice for a full new analysis.';
			return $has_plan ? 'full' : 'partial';
		} catch ( Exception $e ) {
			$job['log'][] = 'Could not recover partial AI advice: ' . $e->getMessage();
			return false;
		}
	}
}
