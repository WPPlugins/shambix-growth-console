<?php
/** Settings: Google OAuth (site-wide) + schedule, Growth Cloud AI, optional DataForSEO Trends/SERP. */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Settings {
	const OPT = 'shamgrco_settings';
	const PREFS_OPT = 'shamgrco_prefs';
	/** Install-time default for advice_lang (separate from OPT so it never looks like legacy data). */
	const DEFAULT_ADVICE_LANG_OPT = 'shamgrco_default_advice_lang';
	/** Encrypted Google OAuth blob (separate from Settings form option so sanitize cannot wipe Connect). */
	const GOOGLE_OAUTH_OPT = 'shamgrco_google_oauth';

	/** Viewer-facing dashboard UI prefs (theme, CSV delimiter, number format). Kept separate from config/profile settings. */
	public static function prefs() {
		$d = array( 'theme' => 'light', 'csv_delim' => ';', 'num_format' => 'eu' );
		$o = get_option( self::PREFS_OPT, array() );
		$p = array_merge( $d, is_array( $o ) ? $o : array() );
		if ( empty( $p['num_format'] ) || ! in_array( $p['num_format'], array( 'eu', 'us' ), true ) ) {
			$p['num_format'] = 'eu';
		}
		return $p;
	}

	/** Merge + persist UI prefs. Returns the full prefs array. Only known, whitelisted values are accepted. */
	public static function save_prefs( $in ) {
		$p = self::prefs();
		if ( isset( $in['theme'] ) && in_array( $in['theme'], array( 'light', 'dark' ), true ) ) {
			$p['theme'] = $in['theme'];
		}
		if ( isset( $in['csv_delim'] ) && in_array( $in['csv_delim'], array( ';', ',' ), true ) ) {
			$p['csv_delim'] = $in['csv_delim'];
		}
		if ( isset( $in['num_format'] ) && in_array( $in['num_format'], array( 'eu', 'us' ), true ) ) {
			$p['num_format'] = $in['num_format'];
		}
		update_option( self::PREFS_OPT, $p, false );
		return $p;
	}

	/**
	 * Format a number for dashboard / widget display using the site number-format pref.
	 * eu (default): 1.234,5 · us: 1,234.5
	 *
	 * @param mixed $n        value
	 * @param int|null $decimals null = 0 for integers, up to 2 otherwise
	 * @return string
	 */
	public static function format_number( $n, $decimals = null ) {
		if ( null === $n || '' === $n || ! is_numeric( $n ) ) {
			return '–';
		}
		$x = (float) $n;
		if ( null === $decimals ) {
			$decimals = ( floor( $x ) === $x ) ? 0 : 2;
		}
		$decimals = max( 0, (int) $decimals );
		$eu       = ( 'us' !== self::prefs()['num_format'] );
		return number_format( $x, $decimals, $eu ? ',' : '.', $eu ? '.' : ',' );
	}

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'repair_unslashed' ) );
		add_action( 'admin_init', array( __CLASS__, 'clear_leftover_claude_key' ) );
		add_action( 'admin_init', array( __CLASS__, 'migrate_claude_model_default' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate_google_oauth_opt' ) );
		add_action( 'admin_init', array( __CLASS__, 'clear_leftover_google_sa' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_notice_google_oauth' ) );
		add_action( 'wp_ajax_shamgrco_test_google', array( __CLASS__, 'ajax_test_google' ) );
		add_action( 'wp_ajax_shamgrco_list_google_properties', array( __CLASS__, 'ajax_list_google_properties' ) );
		add_action( 'wp_ajax_shamgrco_test_cloud', array( __CLASS__, 'ajax_test_cloud' ) );
		add_action( 'wp_ajax_shamgrco_cloud_status', array( __CLASS__, 'ajax_cloud_status' ) );
		add_action( 'wp_ajax_shamgrco_cloud_usage', array( __CLASS__, 'ajax_cloud_usage' ) );
		add_action( 'admin_post_shamgrco_google_oauth_start', array( __CLASS__, 'oauth_start' ) );
		add_action( 'admin_post_shamgrco_google_oauth_cb', array( __CLASS__, 'oauth_callback' ) );
		add_action( 'admin_post_shamgrco_google_oauth_disconnect', array( __CLASS__, 'oauth_disconnect' ) );
		add_action( 'admin_post_shamgrco_google_refresh_props', array( __CLASS__, 'refresh_google_props' ) );
		add_filter( 'wp_redirect', array( __CLASS__, 'redirect_keep_profile' ) );
	}

	/** One-time: drop leftover Settings Anthropic key option (unused). */
	public static function clear_leftover_claude_key() {
		if ( get_option( 'shamgrco_cleared_claude_key_opt', false ) ) {
			return;
		}
		$o = get_option( self::OPT, array() );
		if ( is_array( $o ) && ! empty( $o['claude_key'] ) ) {
			$o['claude_key'] = '';
			self::update_settings_raw( $o );
		}
		update_option( 'shamgrco_cleared_claude_key_opt', 1, false );
	}

	/**
	 * One-time: bump leftover Settings model ids (pre-Sonnet 5.5) to the current code default.
	 * Cloud AI ignores this (Worker ANTHROPIC_MODEL); filter-key path uses claude_model().
	 */
	public static function migrate_claude_model_default() {
		if ( get_option( 'shamgrco_migrated_claude_model_55', false ) ) {
			return;
		}
		$o = get_option( self::OPT, array() );
		if ( is_array( $o ) && ! empty( $o['claude_model'] ) ) {
			$old = array( 'claude-sonnet-5', 'claude-sonnet-4-5', 'claude-3-5-sonnet-latest', 'claude-3-5-sonnet-20241022' );
			if ( in_array( (string) $o['claude_model'], $old, true ) ) {
				$o['claude_model'] = 'claude-sonnet-5-5';
				self::update_settings_raw( $o );
			}
		}
		update_option( 'shamgrco_migrated_claude_model_55', 1, false );
	}

	/** Keep ?profile= after Settings save via options.php. */
	public static function redirect_keep_profile( $loc ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php already verified settings_fields nonce
		if ( empty( $_POST['profile_id'] ) || ! is_string( $loc ) || false === strpos( $loc, 'page=shamgrco-settings' ) ) {
			return $loc;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php already verified settings_fields nonce
		$pid = sanitize_key( wp_unslash( $_POST['profile_id'] ) );
		return $pid ? add_query_arg( 'profile', $pid, $loc ) : $loc;
	}

	public static function defaults() {
		// Model-shaped keys are empty stubs only (overlay from Profiles::all). Never seed Shambix factories here.
		$empty_fields = class_exists( 'SHAMGRCO_Profiles' )
			? SHAMGRCO_Profiles::settings_fields_from_model( SHAMGRCO_Profiles::empty_model() )
			: array(
				'context'           => '',
				'owner_constraints' => '',
				'hubs_json'         => '{}',
				'modifiers_json'    => '{}',
				'audit_pages'       => '/',
				'regex_brand'       => '',
				'regex_hobby'       => '',
				'regex_buyer'       => '',
				'regex_geo'         => '',
				'milestones'        => '',
				'changelog'         => '',
				'change_date'       => '',
			);
		return array_merge(
			array(
				'claude_key'         => '',
				'claude_model'       => 'claude-sonnet-5-5',
				'claude_max_turns'   => 8,
				'claude_max_tokens'  => 12000,
				'advice_lang'        => self::default_advice_lang(),
				'google_sa'          => '', // leftover ciphertext cleared on Disconnect
				'google_oauth'       => '',
				'gsc_site'           => 'sc-domain:' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				'ga4_property'       => '',
				'ga4_outcome_events' => self::default_ga4_outcome_events( '' ),
				'site_base'          => untrailingslashit( home_url() ),
				'kw_enabled'         => 1,
				'kw_refresh_days'    => 30,
				'schedule'           => 'off',
				'with_ai_on_schedule' => 1,
				'time_budget'        => 20,
				'cloud_api_key'      => '',
				'dfs_login'          => '',
				'dfs_password'       => '',
			),
			$empty_fields
		);
	}

	/**
	 * Empty/seeded GA4 outcome blob (property-scoped connection metadata).
	 *
	 * @param string $property Digits-only GA4 property id.
	 * @param bool   $with_seeds When true, fill leads/purchases from Plan_Util seeds.
	 * @return array{property:string,leads:array,purchases:array,suppressed:array,updated_at:string}
	 */
	public static function default_ga4_outcome_events( $property = '', $with_seeds = false ) {
		$property = preg_replace( '/\D/', '', (string) $property );
		$leads    = array();
		$purch    = array();
		if ( $with_seeds && class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			$leads = SHAMGRCO_Plan_Util::ga4_seed_leads();
			$purch = SHAMGRCO_Plan_Util::ga4_seed_purchases();
		}
		return array(
			'property'   => $property,
			'leads'      => $leads,
			'purchases'  => $purch,
			'suppressed' => array(),
			'updated_at' => $with_seeds ? gmdate( 'Y-m-d H:i:s' ) : '',
		);
	}

	/**
	 * Languages for Settings → Advice language (passed into AI system prompts).
	 *
	 * Source: Anthropic multilingual docs (Oct 2026):
	 * https://platform.claude.com/docs/en/build-with-claude/multilingual-support
	 * Claude scores well on the listed eval languages and can reply in most Unicode
	 * world languages (Anthropic cites 200+ for support chat). Values are English
	 * language names for the prompt, except legacy "Italiano".
	 *
	 * @return array{featured: array<string,string>, more: array<string,string>} value => label
	 */
	public static function advice_languages() {
		// Official zero-shot eval table (relative to English). Keep "Italiano" for existing installs.
		$featured = array(
			'English'               => 'English',
			'Spanish'               => 'Spanish (Español)',
			'Portuguese (Brazil)'   => 'Portuguese - Brazil (Português)',
			'Italiano'              => 'Italian (Italiano)',
			'French'                => 'French (Français)',
			'Indonesian'            => 'Indonesian (Bahasa Indonesia)',
			'German'                => 'German (Deutsch)',
			'Arabic'                => 'Arabic (العربية)',
			'Chinese (Simplified)'  => 'Chinese - Simplified (简体中文)',
			'Korean'                => 'Korean (한국어)',
			'Japanese'              => 'Japanese (日本語)',
			'Hindi'                 => 'Hindi (हिन्दी)',
			'Bengali'               => 'Bengali (বাংলা)',
			'Swahili'               => 'Swahili (Kiswahili)',
			'Yoruba'                => 'Yoruba (Yorùbá)',
		);

		// Additional widely used languages Claude handles (Unicode / multilingual apps).
		$more = array(
			'Afrikaans'                => 'Afrikaans',
			'Albanian'                 => 'Albanian (Shqip)',
			'Amharic'                  => 'Amharic (አማርኛ)',
			'Armenian'                 => 'Armenian (Հայերեն)',
			'Azerbaijani'              => 'Azerbaijani (Azərbaycan)',
			'Basque'                   => 'Basque (Euskara)',
			'Belarusian'               => 'Belarusian (Беларуская)',
			'Bosnian'                  => 'Bosnian (Bosanski)',
			'Bulgarian'                => 'Bulgarian (Български)',
			'Burmese'                  => 'Burmese (မြန်မာ)',
			'Catalan'                  => 'Catalan (Català)',
			'Chinese (Traditional)'    => 'Chinese - Traditional (繁體中文)',
			'Croatian'                 => 'Croatian (Hrvatski)',
			'Czech'                    => 'Czech (Čeština)',
			'Danish'                   => 'Danish (Dansk)',
			'Dutch'                    => 'Dutch (Nederlands)',
			'Estonian'                 => 'Estonian (Eesti)',
			'Filipino'                 => 'Filipino (Tagalog)',
			'Finnish'                  => 'Finnish (Suomi)',
			'Galician'                 => 'Galician (Galego)',
			'Georgian'                 => 'Georgian (ქართული)',
			'Greek'                    => 'Greek (Ελληνικά)',
			'Gujarati'                 => 'Gujarati (ગુજરાતી)',
			'Hebrew'                   => 'Hebrew (עברית)',
			'Hungarian'                => 'Hungarian (Magyar)',
			'Icelandic'                => 'Icelandic (Íslenska)',
			'Irish'                    => 'Irish (Gaeilge)',
			'Kannada'                  => 'Kannada (ಕನ್ನಡ)',
			'Kazakh'                   => 'Kazakh (Қазақ)',
			'Khmer'                    => 'Khmer (ខ្មែរ)',
			'Lao'                      => 'Lao (ລາວ)',
			'Latvian'                  => 'Latvian (Latviešu)',
			'Lithuanian'               => 'Lithuanian (Lietuvių)',
			'Macedonian'               => 'Macedonian (Македонски)',
			'Malay'                    => 'Malay (Bahasa Melayu)',
			'Malayalam'                => 'Malayalam (മലയാളം)',
			'Maltese'                  => 'Maltese (Malti)',
			'Marathi'                  => 'Marathi (मराठी)',
			'Mongolian'                => 'Mongolian (Монгол)',
			'Nepali'                   => 'Nepali (नेपाली)',
			'Norwegian'                => 'Norwegian (Norsk)',
			'Pashto'                   => 'Pashto (پښتو)',
			'Persian'                  => 'Persian (فارسی)',
			'Polish'                   => 'Polish (Polski)',
			'Portuguese (Portugal)'    => 'Portuguese - Portugal (Português)',
			'Punjabi'                  => 'Punjabi (ਪੰਜਾਬੀ)',
			'Romanian'                 => 'Romanian (Română)',
			'Russian'                  => 'Russian (Русский)',
			'Serbian'                  => 'Serbian (Српски)',
			'Sinhala'                  => 'Sinhala (සිංහල)',
			'Slovak'                   => 'Slovak (Slovenčina)',
			'Slovenian'                => 'Slovenian (Slovenščina)',
			'Somali'                   => 'Somali (Soomaali)',
			'Swedish'                  => 'Swedish (Svenska)',
			'Tamil'                    => 'Tamil (தமிழ்)',
			'Telugu'                   => 'Telugu (తెలుగు)',
			'Thai'                     => 'Thai (ไทย)',
			'Turkish'                  => 'Turkish (Türkçe)',
			'Ukrainian'                => 'Ukrainian (Українська)',
			'Urdu'                     => 'Urdu (اردو)',
			'Uzbek'                    => 'Uzbek (Oʻzbek)',
			'Vietnamese'               => 'Vietnamese (Tiếng Việt)',
			'Welsh'                    => 'Welsh (Cymraeg)',
			'Zulu'                     => 'Zulu (isiZulu)',
		);

		ksort( $more, SORT_NATURAL | SORT_FLAG_CASE );

		return array(
			'featured' => $featured,
			'more'     => $more,
		);
	}

	/**
	 * Flat value => label map for advice languages (featured first, then more).
	 *
	 * @return array<string,string>
	 */
	public static function advice_language_choices() {
		$groups = self::advice_languages();
		return array_merge( $groups['featured'], $groups['more'] );
	}

	/**
	 * DataForSEO signup / plan URL (author affiliate). Used in Settings + Help.
	 * API host stays api.dataforseo.com; legal Terms/Privacy stay on dataforseo.com.
	 *
	 * @return string
	 */
	public static function dataforseo_plan_url() {
		return 'https://try.dataforseo.com/02y0kwtbqt87';
	}

	/**
	 * Normalize a stored / posted advice_lang to a known choice.
	 *
	 * @param string $raw Raw value.
	 * @return string
	 */
	public static function normalize_advice_lang( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return 'English';
		}
		// Legacy aliases.
		if ( 'Italian' === $raw || 'italian' === $raw ) {
			return 'Italiano';
		}
		$choices = self::advice_language_choices();
		if ( isset( $choices[ $raw ] ) ) {
			return $raw;
		}
		// Case-insensitive match on value or label.
		$lower = strtolower( $raw );
		foreach ( $choices as $val => $label ) {
			if ( strtolower( $val ) === $lower || strtolower( $label ) === $lower ) {
				return $val;
			}
		}
		return 'English';
	}

	/**
	 * Map a WordPress locale / WPML or Polylang language slug (pt_BR, pt-br, zh_hans, it) to an advice language choice.
	 * Unknown or empty input falls back to English.
	 *
	 * @param string $locale Locale or language slug.
	 * @return string Value from advice_language_choices().
	 */
	public static function advice_lang_from_locale( $locale ) {
		$loc = strtolower( str_replace( '-', '_', trim( (string) $locale ) ) );
		if ( '' === $loc ) {
			return 'English';
		}
		$regional = array(
			'pt_br'   => 'Portuguese (Brazil)',
			'pt_pt'   => 'Portuguese (Portugal)',
			'zh_cn'   => 'Chinese (Simplified)',
			'zh_sg'   => 'Chinese (Simplified)',
			'zh_hans' => 'Chinese (Simplified)',
			'zh_tw'   => 'Chinese (Traditional)',
			'zh_hk'   => 'Chinese (Traditional)',
			'zh_hant' => 'Chinese (Traditional)',
		);
		if ( isset( $regional[ $loc ] ) ) {
			return $regional[ $loc ];
		}
		$iso   = explode( '_', $loc );
		$iso   = $iso[0];
		$by_iso = array(
			'en' => 'English', 'es' => 'Spanish', 'pt' => 'Portuguese (Portugal)', 'it' => 'Italiano', 'fr' => 'French',
			'id' => 'Indonesian', 'de' => 'German', 'ar' => 'Arabic', 'zh' => 'Chinese (Simplified)', 'ko' => 'Korean',
			'ja' => 'Japanese', 'hi' => 'Hindi', 'bn' => 'Bengali', 'sw' => 'Swahili', 'yo' => 'Yoruba',
			'af' => 'Afrikaans', 'sq' => 'Albanian', 'am' => 'Amharic', 'hy' => 'Armenian', 'az' => 'Azerbaijani',
			'eu' => 'Basque', 'be' => 'Belarusian', 'bs' => 'Bosnian', 'bg' => 'Bulgarian', 'my' => 'Burmese',
			'ca' => 'Catalan', 'hr' => 'Croatian', 'cs' => 'Czech', 'da' => 'Danish', 'nl' => 'Dutch',
			'et' => 'Estonian', 'fil' => 'Filipino', 'tl' => 'Filipino', 'fi' => 'Finnish', 'gl' => 'Galician',
			'ka' => 'Georgian', 'el' => 'Greek', 'gu' => 'Gujarati', 'he' => 'Hebrew', 'hu' => 'Hungarian',
			'is' => 'Icelandic', 'ga' => 'Irish', 'kn' => 'Kannada', 'kk' => 'Kazakh', 'km' => 'Khmer',
			'lo' => 'Lao', 'lv' => 'Latvian', 'lt' => 'Lithuanian', 'mk' => 'Macedonian', 'ms' => 'Malay',
			'ml' => 'Malayalam', 'mt' => 'Maltese', 'mr' => 'Marathi', 'mn' => 'Mongolian', 'ne' => 'Nepali',
			'nb' => 'Norwegian', 'nn' => 'Norwegian', 'no' => 'Norwegian', 'ps' => 'Pashto', 'fa' => 'Persian',
			'pl' => 'Polish', 'pa' => 'Punjabi', 'ro' => 'Romanian', 'ru' => 'Russian', 'sr' => 'Serbian',
			'si' => 'Sinhala', 'sk' => 'Slovak', 'sl' => 'Slovenian', 'so' => 'Somali', 'sv' => 'Swedish',
			'ta' => 'Tamil', 'te' => 'Telugu', 'th' => 'Thai', 'tr' => 'Turkish', 'uk' => 'Ukrainian',
			'ur' => 'Urdu', 'uz' => 'Uzbek', 'vi' => 'Vietnamese', 'cy' => 'Welsh', 'zu' => 'Zulu',
		);
		return isset( $by_iso[ $iso ] ) ? $by_iso[ $iso ] : 'English';
	}

	/**
	 * Advice language for a fresh install: the site's default language (WPML / Polylang default, else the
	 * WordPress Site Language). Not the current admin user's locale.
	 *
	 * @return string
	 */
	public static function site_default_advice_lang() {
		$raw = class_exists( 'SHAMGRCO_Wizard' ) ? SHAMGRCO_Wizard::default_language_raw() : '';
		return self::advice_lang_from_locale( '' !== $raw ? $raw : get_locale() );
	}

	/**
	 * First install only (activation hook): remember the site language as the install-time default.
	 * Kept in its own option: writing shamgrco_settings here would look like legacy data to
	 * Profiles::has_legacy_data() and trigger a spurious migration. add_option never overwrites, and
	 * upgrades never run the activation hook, so existing installs keep their effective language.
	 */
	public static function seed_default_advice_lang() {
		add_option( self::DEFAULT_ADVICE_LANG_OPT, self::site_default_advice_lang() );
	}

	/** Install-time default for advice_lang (English when never seeded). */
	private static function default_advice_lang() {
		$v = get_option( self::DEFAULT_ADVICE_LANG_OPT, 'English' );
		return is_string( $v ) && '' !== $v ? $v : 'English';
	}

	public static function all() {
		$o = get_option( self::OPT, array() );
		$a = array_merge( self::defaults(), is_array( $o ) ? $o : array() );
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			$schema = (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 );
			// Schema ≥2: profile model is the only site-model source (empty stub if missing).
			if ( $schema >= 2 ) {
				$model = SHAMGRCO_Profiles::read_model();
				$a     = array_merge(
					$a,
					SHAMGRCO_Profiles::settings_fields_from_model( is_array( $model ) ? $model : SHAMGRCO_Profiles::empty_model() )
				);
			}
		}
		return $a;
	}

	public static function get( $k ) {
		$a = self::all();
		if ( ! isset( $a[ $k ] ) ) {
			return null;
		}
		if ( 'advice_lang' === $k ) {
			return self::normalize_advice_lang( (string) $a[ $k ] );
		}
		return $a[ $k ];
	}

	/**
	 * Host PHP max_execution_time in seconds.
	 *
	 * @return int Positive seconds, or 0 if unlimited / unreadable (keep the saved budget).
	 */
	public static function php_max_execution_time() {
		$raw = @ini_get( 'max_execution_time' );
		if ( false === $raw || '' === $raw || null === $raw ) {
			return 0;
		}
		$n = (int) $raw;
		return $n > 0 ? $n : 0;
	}

	/**
	 * Upper bound for step time_budget.
	 * Hard max 120s (shared-host / proxy timeouts often kill the request earlier).
	 * Also clamped to host PHP max_execution_time − 2s when that limit is lower.
	 */
	public static function time_budget_max() {
		$host = self::php_max_execution_time();
		if ( $host <= 0 ) {
			return 120;
		}
		return max( 8, min( 120, $host - 2 ) );
	}

	/** Clamp a budget into [8, time_budget_max()]. */
	public static function clamp_time_budget( $n ) {
		return max( 8, min( self::time_budget_max(), (int) $n ) );
	}

	/** Saved time_budget after host PHP clamp (fallback = saved when host unknown). */
	public static function effective_time_budget() {
		return self::clamp_time_budget( (int) self::get( 'time_budget' ) );
	}

	/** Site-model keys that live in profile model.json after migrate (never persist in shamgrco_settings). */
	public static function model_setting_keys() {
		return array( 'hubs_json', 'modifiers_json', 'peer_sites_text', 'audit_pages', 'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo', 'milestones', 'changelog', 'change_date', 'context', 'owner_constraints', 'site_kind', 'catalog_mode' );
	}

	/**
	 * One-time repair (v1.1.1) for settings saved while sanitize() double-unslashed input:
	 * restore default regexes whose backslashes were stripped.
	 */
	public static function repair_unslashed() {
		if ( get_option( 'shamgrco_unslash_repaired' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = get_option( self::OPT );
		if ( is_array( $s ) ) {
			$changed = false;
			foreach ( shamgrco_default_regex() as $k => $def ) {
				if ( isset( $s[ 'regex_' . $k ] ) && $s[ 'regex_' . $k ] !== $def && stripslashes( $def ) === $s[ 'regex_' . $k ] ) {
					$s[ 'regex_' . $k ] = $def;
					$changed            = true;
				}
			}
			if ( $changed ) {
				remove_all_filters( 'sanitize_option_' . self::OPT );
				update_option( self::OPT, $s );
			}
		}
		update_option( 'shamgrco_unslash_repaired', 1, false );
	}

	/** Decrypts a stored secret, peeling extra encryption layers left by an earlier double-sanitize bug. */
	public static function unwrap( $stored ) {
		$v = (string) $stored;
		for ( $i = 0; $i < 4 && 0 === strpos( $v, SHAMGRCO_Crypto::PREFIX ); $i++ ) {
			$v = SHAMGRCO_Crypto::decrypt( $v );
		}
		return $v;
	}

	/** Strips whitespace, quotes and invisible characters that sneak in when copying an API key. */
	public static function clean_claude_key( $k ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $k );
	}

	/**
	 * AI backend mode.
	 * @return string direct|cloud|none
	 */
	public static function ai_mode() {
		if ( self::claude_key() ) {
			return 'direct';
		}
		if ( class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled() ) {
			return 'cloud';
		}
		return 'none';
	}

	/** True when profile/AI/ask jobs may start. */
	public static function ai_ready() {
		return 'none' !== self::ai_mode();
	}

	/**
	 * Persist a Growth Cloud site API key (sgc_…). Used by Settings sanitize and the Get started wizard.
	 *
	 * @param string $plain raw key from the user
	 * @return true|WP_Error
	 */
	public static function save_cloud_api_key( $plain ) {
		$ck = sanitize_text_field( (string) $plain );
		$ck = preg_replace( '/\s+/', '', $ck );
		if ( '' === $ck ) {
			return new WP_Error( 'shamgrco_cloud_key', __( 'Paste a Growth Cloud API key (starts with sgc_).', 'shambix-growth-console' ) );
		}
		if ( 0 === strpos( $ck, SHAMGRCO_Crypto::PREFIX ) ) {
			$ck = self::unwrap( $ck );
		}
		if ( ! $ck || 0 !== strpos( $ck, 'sgc_' ) ) {
			return new WP_Error( 'shamgrco_cloud_key', __( 'Growth Cloud key not saved: it must start with sgc_.', 'shambix-growth-console' ) );
		}
		$opt = get_option( self::OPT, array() );
		if ( ! is_array( $opt ) ) {
			$opt = array();
		}
		$enc = SHAMGRCO_Crypto::encrypt( $ck );
		if ( '' === $enc ) {
			return new WP_Error( 'shamgrco_openssl', __( 'PHP OpenSSL is required to store API keys securely.', 'shambix-growth-console' ) );
		}
		$opt['cloud_api_key'] = $enc;
		foreach ( self::model_setting_keys() as $k ) {
			unset( $opt[ $k ] );
		}
		unset( $opt['cloud_api_url'] );
		update_option( self::OPT, $opt, false );
		if ( class_exists( 'SHAMGRCO_Cloud' ) ) {
			SHAMGRCO_Cloud::clear_attest();
			SHAMGRCO_Cloud::invalidate_account_cache();
		}
		return true;
	}

	/* ---------- Anthropic key via filter (Settings option ignored) ---------- */
	/**
	 * Anthropic API key when supplied via `shamgrco_anthropic_api_key`. Empty = use Growth Cloud.
	 */
	public static function claude_key() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy BC alias before shamgrco rename.
		$key = apply_filters( 'sgc_anthropic_api_key', '' );
		$key = apply_filters( 'shamgrco_anthropic_api_key', $key );
		return $key ? self::clean_claude_key( $key ) : '';
	}

	/** Model id for Advisor payloads (code default or filter). Worker overwrites on cloud. */
	public static function claude_model() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy BC alias before shamgrco rename.
		$filtered = apply_filters( 'sgc_anthropic_model', '' );
		$filtered = apply_filters( 'shamgrco_anthropic_model', $filtered );
		if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
			return sanitize_text_field( $filtered );
		}
		$m = (string) self::get( 'claude_model' );
		return $m ? $m : 'claude-sonnet-5-5';
	}

	/** Max output tokens for Advisor payloads (code default or filter). Worker caps on cloud. */
	public static function claude_max_tokens() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy BC alias before shamgrco rename.
		$filtered = (int) apply_filters( 'sgc_anthropic_max_tokens', 0 );
		$filtered = (int) apply_filters( 'shamgrco_anthropic_max_tokens', $filtered );
		if ( $filtered > 0 ) {
			return max( 256, min( 64000, $filtered ) );
		}
		$n = (int) self::get( 'claude_max_tokens' );
		return $n > 0 ? max( 2000, min( 64000, $n ) ) : 12000;
	}

	/**
	 * Max Advisor tool-use turns per job (profile / report / ask).
	 * Default 8. Override in wp-config: define( 'SHAMGRCO_CLAUDE_MAX_TURNS', 12 );
	 * Shown read-only in Settings when the constant is defined.
	 */
	public static function claude_max_turns() {
		if ( defined( 'SHAMGRCO_CLAUDE_MAX_TURNS' ) && (int) SHAMGRCO_CLAUDE_MAX_TURNS > 0 ) {
			return max( 1, min( 20, (int) SHAMGRCO_CLAUDE_MAX_TURNS ) );
		}
		return 8;
	}

	/** True when local JSON import is enabled via wp-config. */
	public static function local_import_allowed() {
		return defined( 'SHAMGRCO_ALLOW_LOCAL_IMPORT' ) && SHAMGRCO_ALLOW_LOCAL_IMPORT;
	}

	/**
	 * Active wp-config operator overrides for Settings (read-only).
	 *
	 * @return array<int, array{const:string,label:string,value:string,note:string}>
	 */
	public static function wp_config_overrides() {
		$rows = array();
		if ( self::local_import_allowed() ) {
			$rows[] = array(
				'const' => 'SHAMGRCO_ALLOW_LOCAL_IMPORT',
				'label' => __( 'Local import', 'shambix-growth-console' ),
				'value' => __( 'On', 'shambix-growth-console' ),
				'note'  => __( 'Dashboard shows Import & rebuild for _local_dash JSON. Customers never see this.', 'shambix-growth-console' ),
			);
		}
		if ( defined( 'SHAMGRCO_CLAUDE_MAX_TURNS' ) && (int) SHAMGRCO_CLAUDE_MAX_TURNS > 0 ) {
			$rows[] = array(
				'const' => 'SHAMGRCO_CLAUDE_MAX_TURNS',
				'label' => __( 'AI max turns', 'shambix-growth-console' ),
				/* translators: %d: max turns number */
				'value' => sprintf( __( '%d (1–20)', 'shambix-growth-console' ), self::claude_max_turns() ),
				'note'  => __( 'Advisor tool-use rounds per profile / advice / Ask job. Default without this constant: 8.', 'shambix-growth-console' ),
			);
		}
		if ( defined( 'SHAMGRCO_CLOUD_API_URL' ) && SHAMGRCO_CLOUD_API_URL ) {
			$rows[] = array(
				'const' => 'SHAMGRCO_CLOUD_API_URL',
				'label' => __( 'Cloud API URL', 'shambix-growth-console' ),
				'value' => (string) SHAMGRCO_CLOUD_API_URL,
				'note'  => __( 'Overrides the default Growth Cloud Worker URL.', 'shambix-growth-console' ),
			);
		}
		return $rows;
	}

	/**
	 * Quiet SA hatch (wp-config). Settings ciphertext is ignored after OAuth cutover.
	 *
	 * @return array|null decoded service-account JSON
	 */
	public static function google_sa() {
		if ( ! defined( 'SHAMGRCO_GOOGLE_SA_JSON' ) || ! SHAMGRCO_GOOGLE_SA_JSON ) {
			return null;
		}
		$raw = SHAMGRCO_GOOGLE_SA_JSON;
		if ( '{' !== substr( ltrim( $raw ), 0, 1 ) && is_readable( $raw ) ) {
			$raw = file_get_contents( $raw );
		}
		$j = json_decode( (string) $raw, true );
		return ( is_array( $j ) && ! empty( $j['client_email'] ) && ! empty( $j['private_key'] ) ) ? $j : null;
	}

	/**
	 * Site-wide Google OAuth tokens (refresh_token + email), or null.
	 * Stored in option shamgrco_google_oauth (not inside shamgrco_settings).
	 *
	 * @return array|null
	 */
	public static function google_oauth() {
		self::maybe_migrate_google_oauth_opt();
		$raw = self::unwrap( get_option( self::GOOGLE_OAUTH_OPT, '' ) );
		if ( '' === $raw ) {
			return null;
		}
		$j = json_decode( (string) $raw, true );
		if ( ! is_array( $j ) || empty( $j['refresh_token'] ) ) {
			return null;
		}
		return array(
			'refresh_token' => (string) $j['refresh_token'],
			'email'         => isset( $j['email'] ) ? (string) $j['email'] : '',
			'scope'         => isset( $j['scope'] ) ? (string) $j['scope'] : '',
			'connected_at'  => isset( $j['connected_at'] ) ? (int) $j['connected_at'] : 0,
		);
	}

	public static function google_oauth_connected() {
		return (bool) self::google_oauth();
	}

	/** Display identity for Help / Test / Connected UI. */
	public static function google_account_email() {
		$o = self::google_oauth();
		if ( $o && ! empty( $o['email'] ) ) {
			return (string) $o['email'];
		}
		$sa = self::google_sa();
		return $sa ? (string) $sa['client_email'] : '';
	}

	/**
	 * One-time: move leftover google_oauth ciphertext out of shamgrco_settings into shamgrco_google_oauth.
	 * Settings sanitize used to wipe Connect on every update_option(shamgrco_settings).
	 */
	public static function maybe_migrate_google_oauth_opt() {
		if ( get_option( 'shamgrco_migrated_google_oauth_opt', false ) ) {
			return;
		}
		$legacy = get_option( self::OPT, array() );
		if ( is_array( $legacy ) && ! empty( $legacy['google_oauth'] ) && ! get_option( self::GOOGLE_OAUTH_OPT ) ) {
			update_option( self::GOOGLE_OAUTH_OPT, $legacy['google_oauth'], false );
		}
		if ( is_array( $legacy ) && array_key_exists( 'google_oauth', $legacy ) ) {
			unset( $legacy['google_oauth'] );
			self::update_settings_raw( $legacy );
		}
		update_option( 'shamgrco_migrated_google_oauth_opt', 1, false );
	}

	/** One-time: drop leftover Settings google_sa ciphertext. */
	public static function clear_leftover_google_sa() {
		if ( get_option( 'shamgrco_cleared_google_sa_opt', false ) ) {
			return;
		}
		$o = get_option( self::OPT, array() );
		if ( is_array( $o ) && ! empty( $o['google_sa'] ) ) {
			$o['google_sa'] = '';
			self::update_settings_raw( $o );
		}
		update_option( 'shamgrco_cleared_google_sa_opt', 1, false );
	}

	/**
	 * Write shamgrco_settings without running sanitize() (form-oriented).
	 *
	 * @param array $o Full option array (merge secrets yourself; do not strip cloud_api_key).
	 */
	public static function update_settings_raw( array $o ) {
		$cb  = array( __CLASS__, 'sanitize' );
		$had = has_filter( 'sanitize_option_' . self::OPT, $cb );
		remove_all_filters( 'sanitize_option_' . self::OPT );
		update_option( self::OPT, $o, false );
		if ( false !== $had ) {
			add_filter( 'sanitize_option_' . self::OPT, $cb );
		}
	}

	/**
	 * Normalize stored ga4_outcome_events blob.
	 *
	 * @param mixed $raw
	 * @return array{property:string,leads:array,purchases:array,suppressed:array,updated_at:string}
	 */
	public static function normalize_ga4_outcome_events( $raw ) {
		$def = self::default_ga4_outcome_events( '' );
		if ( ! is_array( $raw ) ) {
			return $def;
		}
		$property = preg_replace( '/\D/', '', isset( $raw['property'] ) ? (string) $raw['property'] : '' );
		$leads    = class_exists( 'SHAMGRCO_Plan_Util' )
			? SHAMGRCO_Plan_Util::sanitize_event_name_list( isset( $raw['leads'] ) ? $raw['leads'] : array(), 50 )
			: array();
		$purch    = class_exists( 'SHAMGRCO_Plan_Util' )
			? SHAMGRCO_Plan_Util::sanitize_event_name_list( isset( $raw['purchases'] ) ? $raw['purchases'] : array(), 50 )
			: array();
		$supp     = class_exists( 'SHAMGRCO_Plan_Util' )
			? SHAMGRCO_Plan_Util::sanitize_event_name_list( isset( $raw['suppressed'] ) ? $raw['suppressed'] : array(), 100 )
			: array();
		$updated  = isset( $raw['updated_at'] ) ? sanitize_text_field( (string) $raw['updated_at'] ) : '';
		return array(
			'property'   => $property,
			'leads'      => $leads,
			'purchases'  => $purch,
			'suppressed' => $supp,
			'updated_at' => $updated,
		);
	}

	/**
	 * @param string $kind leads|purchases
	 * @return string[]
	 */
	public static function ga4_outcome_event_names( $kind ) {
		$blob = self::normalize_ga4_outcome_events( self::get( 'ga4_outcome_events' ) );
		$kind = ( 'purchases' === $kind ) ? 'purchases' : 'leads';
		return isset( $blob[ $kind ] ) && is_array( $blob[ $kind ] ) ? array_values( $blob[ $kind ] ) : array();
	}

	/**
	 * Active outcome list for current profile site kind (purchase vs leads).
	 * Empty stored list → seeds; always drop suppressed names.
	 *
	 * @return string[]
	 */
	public static function ga4_outcome_events_active() {
		$purchase = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_purchase_site();
		$kind     = $purchase ? 'purchases' : 'leads';
		$list     = self::ga4_outcome_event_names( $kind );
		if ( ! $list && class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			$list = $purchase ? SHAMGRCO_Plan_Util::ga4_seed_purchases() : SHAMGRCO_Plan_Util::ga4_seed_leads();
		}
		$blob = self::normalize_ga4_outcome_events( self::get( 'ga4_outcome_events' ) );
		$supp = isset( $blob['suppressed'] ) ? $blob['suppressed'] : array();
		if ( ! $supp || ! class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			return array_values( $list );
		}
		$out = array();
		foreach ( $list as $n ) {
			if ( ! SHAMGRCO_Plan_Util::ga4_event_name_in_list( $n, $supp ) ) {
				$out[] = $n;
			}
		}
		return $out;
	}

	/**
	 * Clear and re-seed outcome lists for a GA4 property (or empty when cleared).
	 *
	 * @param string $property Digits-only property id (may be empty).
	 */
	public static function reset_ga4_outcome_events( $property ) {
		$property = preg_replace( '/\D/', '', (string) $property );
		$o        = get_option( self::OPT, array() );
		if ( ! is_array( $o ) ) {
			$o = array();
		}
		$o['ga4_outcome_events'] = self::default_ga4_outcome_events( $property, '' !== $property );
		self::update_settings_raw( $o );
	}

	/**
	 * Additive classify+merge of seen GA4 event names into Settings.
	 *
	 * @param string[] $seen_names
	 * @param string   $property
	 * @return bool True when option written.
	 */
	public static function merge_ga4_outcome_events( $seen_names, $property ) {
		if ( ! class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			return false;
		}
		$property = preg_replace( '/\D/', '', (string) $property );
		if ( '' === $property ) {
			return false;
		}
		$o = get_option( self::OPT, array() );
		if ( ! is_array( $o ) ) {
			$o = array();
		}
		$blob = self::normalize_ga4_outcome_events( isset( $o['ga4_outcome_events'] ) ? $o['ga4_outcome_events'] : array() );
		if ( $blob['property'] && $blob['property'] !== $property ) {
			$blob = self::default_ga4_outcome_events( $property, true );
		} elseif ( ! $blob['property'] ) {
			$blob['property'] = $property;
			if ( ! $blob['leads'] && ! $blob['purchases'] ) {
				$blob['leads']     = SHAMGRCO_Plan_Util::ga4_seed_leads();
				$blob['purchases'] = SHAMGRCO_Plan_Util::ga4_seed_purchases();
			}
		}
		$leads = array_fill_keys( $blob['leads'], true );
		$purch = array_fill_keys( $blob['purchases'], true );
		$supp  = $blob['suppressed'];
		$added = false;
		foreach ( (array) $seen_names as $raw ) {
			$kind = SHAMGRCO_Plan_Util::classify_ga4_outcome_event( $raw, $supp );
			if ( ! $kind ) {
				continue;
			}
			$n = SHAMGRCO_Plan_Util::sanitize_ga4_event_name( $raw );
			if ( '' === $n ) {
				continue;
			}
			if ( 'purchases' === $kind ) {
				if ( ! isset( $purch[ $n ] ) && count( $purch ) < 50 ) {
					$purch[ $n ] = true;
					$added       = true;
				}
			} elseif ( ! isset( $leads[ $n ] ) && count( $leads ) < 50 ) {
				$leads[ $n ] = true;
				$added       = true;
			}
		}
		$new = array(
			'property'   => $property,
			'leads'      => array_keys( $leads ),
			'purchases'  => array_keys( $purch ),
			'suppressed' => $supp,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		// Always stamp property/updated_at even if nothing new (first merge with seeds only).
		if ( ! $added && $blob['property'] === $property && $blob['leads'] === $new['leads'] && $blob['purchases'] === $new['purchases'] && $blob['updated_at'] ) {
			return false;
		}
		$o['ga4_outcome_events'] = $new;
		self::update_settings_raw( $o );
		return true;
	}

	/**
	 * Apply owner-edited lead/purchase lists: diff → suppressed (Plan_Util pure helper).
	 *
	 * @param array  $blob Previous normalized blob.
	 * @param mixed  $leads_raw
	 * @param mixed  $purch_raw
	 * @param string $property
	 * @return array
	 */
	private static function apply_ga4_outcome_lists_from_form( array $blob, $leads_raw, $purch_raw, $property ) {
		if ( ! class_exists( 'SHAMGRCO_Plan_Util' ) ) {
			return $blob;
		}
		$edited = SHAMGRCO_Plan_Util::ga4_outcome_apply_list_edit(
			isset( $blob['leads'] ) ? $blob['leads'] : array(),
			isset( $blob['purchases'] ) ? $blob['purchases'] : array(),
			$leads_raw,
			$purch_raw,
			isset( $blob['suppressed'] ) ? $blob['suppressed'] : array()
		);
		return array(
			'property'   => preg_replace( '/\D/', '', (string) $property ),
			'leads'      => $edited['leads'],
			'purchases'  => $edited['purchases'],
			'suppressed' => $edited['suppressed'],
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Persist OAuth blob (encrypt at rest) in shamgrco_google_oauth.
	 * Does not touch cloud_api_key or other Settings fields.
	 *
	 * @param array $tokens keys: refresh_token, email?, scope?
	 */
	public static function save_google_oauth( array $tokens ) {
		if ( empty( $tokens['refresh_token'] ) ) {
			return false;
		}
		$blob = array(
			'refresh_token' => (string) $tokens['refresh_token'],
			'email'         => isset( $tokens['email'] ) ? (string) $tokens['email'] : '',
			'scope'         => isset( $tokens['scope'] ) ? (string) $tokens['scope'] : '',
			'connected_at'  => time(),
		);
		$enc = SHAMGRCO_Crypto::encrypt( wp_json_encode( $blob ) );
		if ( '' === $enc ) {
			return false;
		}
		update_option( self::GOOGLE_OAUTH_OPT, $enc, false );
		// Drop any leftover oauth/sa ciphertext inside the Settings option.
		$o = get_option( self::OPT, array() );
		if ( is_array( $o ) && ( ! empty( $o['google_oauth'] ) || ! empty( $o['google_sa'] ) || array_key_exists( 'google_oauth', $o ) ) ) {
			$o['google_oauth'] = '';
			$o['google_sa']    = '';
			self::update_settings_raw( $o );
		}
		SHAMGRCO_Google::clear_token_cache( $blob['email'] );
		SHAMGRCO_Google::clear_reauth_flag();
		// New connection (possibly another Google account): property lists must be fetched again.
		self::invalidate_google_props();
		// Round-trip check (catches object-cache / encrypt failures).
		$check = self::google_oauth();
		return (bool) ( $check && ! empty( $check['refresh_token'] ) );
	}

	/**
	 * Clear OAuth + optional leftover SA ciphertext. Does not touch hatch constant or cloud_api_key.
	 *
	 * @param bool $revoke_remote call Google revoke with refresh_token when present
	 */
	public static function clear_google_oauth( $revoke_remote = true ) {
		$o = self::google_oauth();
		$email = $o ? $o['email'] : '';
		if ( $revoke_remote && $o && ! empty( $o['refresh_token'] ) ) {
			SHAMGRCO_Google::revoke_token( $o['refresh_token'] );
		}
		delete_option( self::GOOGLE_OAUTH_OPT );
		$opt = get_option( self::OPT, array() );
		if ( is_array( $opt ) && ( ! empty( $opt['google_oauth'] ) || ! empty( $opt['google_sa'] ) ) ) {
			$opt['google_oauth'] = '';
			$opt['google_sa']    = '';
			self::update_settings_raw( $opt );
		}
		SHAMGRCO_Google::clear_token_cache( $email );
		delete_option( 'shamgrco_google_test' );
		delete_option( 'shamgrco_google_props' );
	}

	/** GSC property actually saved in shamgrco_settings (not the in-memory default). */
	public static function saved_gsc_site() {
		$o = get_option( self::OPT, array() );
		return ( is_array( $o ) && ! empty( $o['gsc_site'] ) ) ? (string) $o['gsc_site'] : '';
	}

	public static function is_configured() {
		$auth = self::google_oauth_connected() || self::google_sa();
		if ( ! $auth ) {
			return false;
		}
		$gsc = self::saved_gsc_site();
		// Hatch may rely on the Settings default string without an explicit save.
		if ( ! $gsc && self::google_sa() && ! self::google_oauth_connected() ) {
			$gsc = (string) self::get( 'gsc_site' );
		}
		return (bool) $gsc;
	}

	/** Last Test Google result is a pass (GSC OK; GA4 OK when a property is set). */
	public static function google_test_ok() {
		$t = get_option( 'shamgrco_google_test' );
		if ( ! is_array( $t ) || empty( $t['gsc_ok'] ) ) {
			return false;
		}
		if ( self::get( 'ga4_property' ) && empty( $t['ga4_ok'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Cached GSC/GA4 property lists + match counts for this site host.
	 * Kept until Google is disconnected / reconnected, the token is rejected, the connection test fails,
	 * the site host changes, or the user clicks Reload list. Settings render from it without calling Google.
	 * @return array|null
	 */
	public static function google_props_snapshot() {
		$s = get_option( 'shamgrco_google_props' );
		return is_array( $s ) ? $s : null;
	}

	/** Drop the cached Google property lists (next Settings load or Reload list fetches them again). */
	public static function invalidate_google_props() {
		delete_option( 'shamgrco_google_props' );
	}

	/**
	 * Cached property lists usable for this site right now, or null when they must be fetched.
	 * @return array{gsc:array,ga4:array,time:int,host:string}|null
	 */
	public static function google_props_cached_lists() {
		$s = self::google_props_snapshot();
		if ( ! $s || ! isset( $s['gsc_list'], $s['ga4_list'] ) || ! is_array( $s['gsc_list'] ) || ! is_array( $s['ga4_list'] ) ) {
			return null;
		}
		if ( ! class_exists( 'SHAMGRCO_Google' ) || SHAMGRCO_Google::needs_reauth() ) {
			return null;
		}
		if ( (string) ( isset( $s['host'] ) ? $s['host'] : '' ) !== (string) SHAMGRCO_Google::expected_host() ) {
			return null;
		}
		return array(
			'gsc'  => $s['gsc_list'],
			'ga4'  => $s['ga4_list'],
			'time' => isset( $s['time'] ) ? (int) $s['time'] : 0,
			'host' => (string) $s['host'],
		);
	}

	/** True when the cached GA4 list says this property has a web stream matching the site host. */
	private static function ga4_cached_match( $property_id ) {
		$lists = self::google_props_cached_lists();
		if ( ! $lists ) {
			return false;
		}
		foreach ( $lists['ga4'] as $row ) {
			if ( isset( $row['id'] ) && (string) $row['id'] === (string) $property_id ) {
				return ! empty( $row['match'] );
			}
		}
		return false;
	}

	/**
	 * <option> markup for the Settings property selects (same layout the admin.js loader builds).
	 *
	 * @param string $kind    gsc|ga4
	 * @param array  $rows    cached rows
	 * @param string $current saved value
	 * @param string $host    site host
	 */
	private static function google_props_options_html( $kind, array $rows, $current, $host ) {
		$match  = array();
		$others = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! empty( $row['match'] ) ) {
				$match[] = $row;
			} else {
				$others[] = $row;
			}
		}
		$cur  = (string) $current;
		$html = '<option value="">' . esc_html(
			$match
				? __( 'Select a matching property…', 'shambix-growth-console' )
				: ( 'gsc' === $kind ? __( 'No matching Search Console property', 'shambix-growth-console' ) : __( 'No matching GA4 property', 'shambix-growth-console' ) )
		) . '</option>';
		$seen = false;
		foreach ( $match as $row ) {
			$val   = 'gsc' === $kind ? (string) $row['site'] : (string) $row['id'];
			$label = 'gsc' === $kind
				/* translators: 1: Search Console property, 2: site host */
				? sprintf( __( '%1$s · matches %2$s', 'shambix-growth-console' ), $val, $host )
				: ( isset( $row['name'] ) ? (string) $row['name'] : $val ) . ' (' . $val . ')';
			$sel   = ( '' !== $cur && $val === $cur );
			$seen  = $seen || $sel;
			$html .= '<option value="' . esc_attr( $val ) . '"' . ( 'ga4' === $kind ? ' data-match="1"' : '' ) . selected( $sel, true, false ) . '>' . esc_html( $label ) . '</option>';
		}
		// Saved value missing from the cached list: keep it selectable so Save never wipes it.
		if ( '' !== $cur && ! $seen ) {
			$html .= '<option value="' . esc_attr( $cur ) . '" selected="selected">' . esc_html( $cur ) . '</option>';
		}
		if ( $others ) {
			$html .= '<optgroup label="' . esc_attr__( 'Other properties (cannot save)', 'shambix-growth-console' ) . '">';
			foreach ( $others as $row ) {
				$val   = 'gsc' === $kind ? (string) $row['site'] : (string) $row['id'];
				$label = 'gsc' === $kind ? $val : ( isset( $row['name'] ) ? (string) $row['name'] : $val ) . ' (' . $val . ')';
				$html .= '<option value="' . esc_attr( $val ) . '" disabled>' . esc_html( $label ) . '</option>';
			}
			$html .= '</optgroup>';
		}
		return $html;
	}

	/** True when we know the connected account has zero host-matching Search Console properties. */
	public static function google_no_matching_gsc() {
		$s = self::google_props_snapshot();
		return is_array( $s ) && isset( $s['gsc_matches'] ) && (int) $s['gsc_matches'] === 0;
	}

	/**
	 * Persist match counts from a properties list response.
	 *
	 * @param string $host
	 * @param array  $gsc rows [ ['site'=>, 'match'=>bool], … ]
	 * @param array  $ga4 rows [ ['id'=>, 'match'=>bool], … ]
	 */
	public static function store_google_props_snapshot( $host, array $gsc, array $ga4 ) {
		$gsc_m = 0;
		foreach ( $gsc as $row ) {
			if ( ! empty( $row['match'] ) ) {
				++$gsc_m;
			}
		}
		$ga4_m = 0;
		foreach ( $ga4 as $row ) {
			if ( ! empty( $row['match'] ) ) {
				++$ga4_m;
			}
		}
		$gsc_list = array();
		foreach ( $gsc as $row ) {
			if ( is_array( $row ) && isset( $row['site'] ) ) {
				$gsc_list[] = array( 'site' => (string) $row['site'], 'match' => ! empty( $row['match'] ) );
			}
		}
		$ga4_list = array();
		foreach ( $ga4 as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$ga4_list[] = array(
					'id'    => (string) $row['id'],
					'name'  => isset( $row['name'] ) ? (string) $row['name'] : (string) $row['id'],
					'match' => ! empty( $row['match'] ),
				);
			}
		}
		update_option(
			'shamgrco_google_props',
			array(
				'time'         => time(),
				'host'         => (string) $host,
				'gsc_matches'  => $gsc_m,
				'ga4_matches'  => $ga4_m,
				'gsc_total'    => count( $gsc ),
				'ga4_total'    => count( $ga4 ),
				'gsc_list'     => $gsc_list,
				'ga4_list'     => $ga4_list,
			),
			false
		);
	}

	/** Clear a phantom / non-matching saved GSC (+ optional GA4) after a failed match probe. */
	public static function clear_unmatched_google_properties() {
		$o = get_option( self::OPT, array() );
		if ( ! is_array( $o ) ) {
			return;
		}
		$changed     = false;
		$cleared_ga4 = false;
		if ( ! empty( $o['gsc_site'] ) ) {
			$o['gsc_site'] = '';
			$changed       = true;
		}
		if ( ! empty( $o['ga4_property'] ) ) {
			$o['ga4_property'] = '';
			$changed           = true;
			$cleared_ga4       = true;
		}
		if ( $changed ) {
			self::update_settings_raw( $o );
		}
		if ( $cleared_ga4 ) {
			self::reset_ga4_outcome_events( '' );
		}
	}

	/**
	 * Pick first host-matching GSC / GA4 properties when missing or mismatched.
	 * Used after wizard OAuth so Test can run without a Settings round-trip.
	 *
	 * @return array{gsc:string,ga4:string,changed:bool}|WP_Error
	 */
	public static function bind_matching_google_properties() {
		if ( ! self::google_oauth_connected() && ! self::google_sa() ) {
			return new WP_Error( 'shamgrco_google', __( 'Google is not connected.', 'shambix-growth-console' ) );
		}
		$g     = new SHAMGRCO_Google();
		$host  = SHAMGRCO_Google::expected_host();
		$sites = $g->gsc_sites_list();
		if ( is_wp_error( $sites ) ) {
			return $sites;
		}
		$gsc_rows  = array();
		$gsc_match = '';
		foreach ( $sites as $site ) {
			$match     = SHAMGRCO_Google::gsc_matches_host( $site, $host );
			$gsc_rows[] = array( 'site' => (string) $site, 'match' => $match );
			if ( $match && ! $gsc_match ) {
				$gsc_match = (string) $site;
			}
		}
		$ga4_list = $g->ga4_list_properties();
		$ga4_rows = is_wp_error( $ga4_list ) ? array() : $ga4_list;
		self::store_google_props_snapshot( $host, $gsc_rows, $ga4_rows );
		if ( ! $gsc_match ) {
			self::clear_unmatched_google_properties();
			return new WP_Error(
				'shamgrco_google_no_match',
				sprintf(
					/* translators: %s: site host */
					__( 'No Search Console property matches this site host (%s). Connect with a Google account that has access to this website in Search Console and Google Analytics, or add the property then Refresh properties.', 'shambix-growth-console' ),
					$host
				)
			);
		}
		$ga4_match = '';
		foreach ( $ga4_rows as $row ) {
			if ( ! empty( $row['match'] ) && ! empty( $row['id'] ) ) {
				$ga4_match = (string) $row['id'];
				break;
			}
		}
		$o = get_option( self::OPT, array() );
		if ( ! is_array( $o ) ) {
			$o = array();
		}
		$cur_gsc = isset( $o['gsc_site'] ) ? (string) $o['gsc_site'] : '';
		$cur_ga4 = isset( $o['ga4_property'] ) ? (string) $o['ga4_property'] : '';
		$changed = false;
		$ga4_bound = false;
		if ( ! $cur_gsc || ! SHAMGRCO_Google::gsc_matches_host( $cur_gsc, $host ) ) {
			$o['gsc_site'] = $gsc_match;
			$changed       = true;
		}
		if ( $ga4_match && ! $cur_ga4 ) {
			$o['ga4_property'] = $ga4_match;
			$changed           = true;
			$ga4_bound         = true;
		}
		if ( $changed ) {
			if ( empty( $o['site_base'] ) ) {
				$o['site_base'] = untrailingslashit( home_url() );
			}
			self::update_settings_raw( $o );
		}
		if ( $ga4_bound ) {
			self::reset_ga4_outcome_events( $ga4_match );
		}
		return array(
			'gsc'     => self::saved_gsc_site() ? self::saved_gsc_site() : $gsc_match,
			'ga4'     => isset( $o['ga4_property'] ) ? (string) $o['ga4_property'] : (string) self::get( 'ga4_property' ),
			'changed' => $changed,
		);
	}

	/**
	 * Run GSC (+ GA4) smoke test and persist shamgrco_google_test.
	 *
	 * @return array{account:string,gsc:string,ga4:string,gsc_ok:bool,ga4_ok:bool}|WP_Error
	 */
	public static function run_google_test() {
		if ( ! self::google_oauth_connected() && ! self::google_sa() ) {
			return new WP_Error( 'shamgrco_google', __( 'Google is not connected. Use Connect with Google, then Test.', 'shambix-growth-console' ) );
		}
		if ( ! self::get( 'gsc_site' ) ) {
			return new WP_Error( 'shamgrco_google', __( 'Pick a Search Console property and Save Changes first.', 'shambix-growth-console' ) );
		}
		$g   = new SHAMGRCO_Google();
		$out = array( 'account' => $g->client_email() );
		$r   = $g->gsc_query( array( gmdate( 'Y-m-d', time() - 10 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) ), array( 'date' ), 10 );
		$out['gsc_ok'] = ! is_wp_error( $r );
		$out['gsc']    = $out['gsc_ok']
			? sprintf(
				/* translators: %d: number of days with data */
				__( 'OK (%d days of data)', 'shambix-growth-console' ),
				count( $r )
			)
			: sprintf(
				/* translators: %s: error message */
				__( 'ERROR: %s', 'shambix-growth-console' ),
				$r->get_error_message()
			);
		if ( self::get( 'ga4_property' ) ) {
			$r = $g->ga4_report( array( 'date' ), array( 'sessions' ), array( gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ), 10 );
			$out['ga4_ok'] = ! is_wp_error( $r );
			$out['ga4']    = $out['ga4_ok']
				? sprintf(
					/* translators: %d: number of rows */
					__( 'OK (%d rows)', 'shambix-growth-console' ),
					count( $r )
				)
				: sprintf(
					/* translators: %s: error message */
					__( 'ERROR: %s', 'shambix-growth-console' ),
					$r->get_error_message()
				);
		} else {
			$out['ga4']    = __( 'skipped: no GA4 property ID', 'shambix-growth-console' );
			$out['ga4_ok'] = false;
		}
		update_option(
			'shamgrco_google_test',
			array(
				'time'   => time(),
				'gsc_ok' => $out['gsc_ok'],
				'ga4_ok' => $out['ga4_ok'],
				'gsc'    => $out['gsc'],
				'ga4'    => $out['ga4'],
			),
			false
		);
		return $out;
	}

	/**
	 * After wizard OAuth: bind matching properties, run Test, return result summary.
	 *
	 * @return array{ok:bool,message:string,gsc?:string,ga4?:string}
	 */
	public static function post_oauth_wizard_verify() {
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::set_activity_override( 'settings' );
		}
		try {
			$bind = self::bind_matching_google_properties();
			if ( is_wp_error( $bind ) ) {
				update_option(
					'shamgrco_google_test',
					array(
						'time'   => time(),
						'gsc_ok' => false,
						'ga4_ok' => false,
						'gsc'    => sprintf(
							/* translators: %s: error message */
							__( 'ERROR: %s', 'shambix-growth-console' ),
							$bind->get_error_message()
						),
						'ga4'    => '',
					),
					false
				);
				return array(
					'ok'      => false,
					'code'    => $bind->get_error_code() ? $bind->get_error_code() : 'shamgrco_google_no_match',
					'message' => $bind->get_error_message(),
				);
			}
			$test = self::run_google_test();
			if ( is_wp_error( $test ) ) {
				update_option(
					'shamgrco_google_test',
					array(
						'time'   => time(),
						'gsc_ok' => false,
						'ga4_ok' => false,
						'gsc'    => sprintf(
							/* translators: %s: error message */
							__( 'ERROR: %s', 'shambix-growth-console' ),
							$test->get_error_message()
						),
						'ga4'    => '',
					),
					false
				);
				return array(
					'ok'      => false,
					'code'    => 'test_failed',
					'message' => $test->get_error_message(),
				);
			}
			$ok = ! empty( $test['gsc_ok'] ) && ( ! self::get( 'ga4_property' ) || ! empty( $test['ga4_ok'] ) );
			if ( $ok ) {
				$msg = __( 'Google connected and tested.', 'shambix-growth-console' );
			} elseif ( $test['ga4'] ) {
				$msg = sprintf(
					/* translators: 1: GSC test result, 2: GA4 test result */
					__( 'Google test failed. GSC: %1$s · GA4: %2$s', 'shambix-growth-console' ),
					$test['gsc'],
					$test['ga4']
				);
			} else {
				$msg = sprintf(
					/* translators: %s: GSC test result */
					__( 'Google test failed. GSC: %s', 'shambix-growth-console' ),
					$test['gsc']
				);
			}
			return array(
				'ok'      => $ok,
				'code'    => $ok ? 'ok' : 'test_failed',
				'message' => $msg,
				'gsc'     => isset( $bind['gsc'] ) ? $bind['gsc'] : (string) self::get( 'gsc_site' ),
				'ga4'     => isset( $bind['ga4'] ) ? $bind['ga4'] : (string) self::get( 'ga4_property' ),
			);
		} finally {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
	}

	/* ---------- parsed config ---------- */
	public static function hubs() {
		$h = json_decode( (string) self::get( 'hubs_json' ), true );
		if ( ! is_array( $h ) ) {
			$h = array();
		}
		if ( ! $h ) {
			// Schema ≥2: empty profile must not inherit factory Shambix hubs.
			if ( class_exists( 'SHAMGRCO_Profiles' ) && (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) >= 2 ) {
				return array();
			}
			$h = shamgrco_default_hubs();
		}
		foreach ( $h as $k => &$v ) {
			$v = array_merge( array( 'label' => $k, 'legacy' => array() ), (array) $v );
		}
		unset( $v );
		// json_decode is not sanitization.
		return class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::sanitize_hubs( $h ) : $h;
	}

	public static function modifiers() {
		$m = json_decode( (string) self::get( 'modifiers_json' ), true );
		if ( is_array( $m ) ) {
			return class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::sanitize_modifiers( $m ) : $m;
		}
		if ( class_exists( 'SHAMGRCO_Profiles' ) && (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) >= 2 ) {
			$primary = SHAMGRCO_Profiles::default_primary_lang();
			return array( $primary => array( '' ) );
		}
		return shamgrco_default_modifiers();
	}

	public static function lines( $k ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) self::get( $k ) ) ) ) );
	}

	/** "YYYY-MM-DD | text" lines -> [[date, text], ...] */
	public static function dated_lines( $k ) {
		$out = array();
		foreach ( self::lines( $k ) as $l ) {
			$p = array_map( 'trim', explode( '|', $l, 2 ) );
			if ( 2 === count( $p ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $p[0] ) ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	public static function rx( $k ) {
		$pat = (string) self::get( 'regex_' . $k );
		if ( '' === trim( $pat ) ) {
			return '~^\b$~'; // never-match, empty must not brand every query
		}
		return '~' . str_replace( '~', '\~', $pat ) . '~iu';
	}

	/* ---------- registration + sanitize ---------- */
	public static function register() {
		register_setting( 'shamgrco', self::OPT, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
		register_setting( 'shamgrco', self::PREFS_OPT, array( 'sanitize_callback' => array( __CLASS__, 'sanitize_prefs' ) ) );
	}

	/** Sanitize dashboard UI prefs coming from the Settings form (pure, options.php persists the return). */
	public static function sanitize_prefs( $in ) {
		$p  = self::prefs();
		$in = is_array( $in ) ? $in : array();
		if ( isset( $in['theme'] ) && in_array( $in['theme'], array( 'light', 'dark' ), true ) ) {
			$p['theme'] = $in['theme'];
		}
		if ( isset( $in['csv_delim'] ) && in_array( $in['csv_delim'], array( ';', ',' ), true ) ) {
			$p['csv_delim'] = $in['csv_delim'];
		}
		if ( isset( $in['num_format'] ) && in_array( $in['num_format'], array( 'eu', 'us' ), true ) ) {
			$p['num_format'] = $in['num_format'];
		}
		return $p;
	}

	public static function sanitize( $in ) {
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			SHAMGRCO_Profiles::resolve_request_profile();
		}
		$old = self::all();
		$out = $old;
		// No wp_unslash() here: options.php has already unslashed the POST value. Unslashing twice stripped every
		// backslash (private_key "\n" escapes became "n", regex \b became b).
		$in  = is_array( $in ) ? $in : array();

		// Anthropic key/model/max_tokens: never accept from Settings POST. Clear leftover option.
		$out['claude_key'] = '';

		// SA paste UI removed: reject/ignore google_sa POST.
		if ( ! empty( $in['google_sa'] ) || ! empty( $in['google_sa_clear'] ) ) {
			add_settings_error( self::OPT, 'sa_gone', __( 'Google service-account paste was removed. Use Connect with Google.', 'shambix-growth-console' ), 'warning' );
		}
		unset( $in['google_sa'], $in['google_sa_clear'] );
		// Never keep Settings SA ciphertext after OAuth cutover.
		$out['google_sa'] = '';

		// Never store oauth inside shamgrco_settings (dedicated option shamgrco_google_oauth). Strip leftovers.
		$out['google_oauth'] = '';
		unset( $in['google_oauth'] );

		// Ignore POST claude_model / claude_max_tokens / claude_max_turns (wp-config / code defaults only).
		foreach ( array( 'gsc_site', 'ga4_property', 'schedule' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		if ( isset( $in['advice_lang'] ) ) {
			$out['advice_lang'] = self::normalize_advice_lang( sanitize_text_field( $in['advice_lang'] ) );
		}
		$out['ga4_property'] = preg_replace( '/\D/', '', (string) $out['ga4_property'] );

		// Host match when OAuth-connected (hatch keeps free-text properties).
		if ( self::google_oauth_connected() ) {
			$gsc = (string) $out['gsc_site'];
			if ( $gsc && ! SHAMGRCO_Google::gsc_matches_host( $gsc ) ) {
				add_settings_error(
					self::OPT,
					'gsc_host',
					sprintf(
						/* translators: %s: site host */
						__( 'Search Console property must match this site host (%s). Pick a matching property from the list.', 'shambix-growth-console' ),
						SHAMGRCO_Google::expected_host()
					)
				);
				$out['gsc_site'] = $old['gsc_site'];
			} elseif ( $gsc ) {
				$out['site_base'] = SHAMGRCO_Google::site_base_from_gsc( $gsc );
			}
			$ga4_same = (string) $out['ga4_property'] === preg_replace( '/\D/', '', (string) ( isset( $old['ga4_property'] ) ? $old['ga4_property'] : '' ) );
			if ( ! empty( $out['ga4_property'] ) && ! $ga4_same && ! self::ga4_cached_match( $out['ga4_property'] ) ) {
				$g    = new SHAMGRCO_Google();
				$uris = $g->ga4_stream_uris( $out['ga4_property'] );
				if ( is_wp_error( $uris ) ) {
					add_settings_error(
						self::OPT,
						'ga4_host',
						sprintf(
							/* translators: %s: error message */
							__( 'Could not verify GA4 web streams for host match (%s). Fix the connection or pick another property.', 'shambix-growth-console' ),
							$uris->get_error_message()
						)
					);
					$out['ga4_property'] = $old['ga4_property'];
				} elseif ( ! SHAMGRCO_Google::ga4_streams_match_host( $uris ) ) {
					add_settings_error(
						self::OPT,
						'ga4_host',
						sprintf(
							/* translators: %s: site host */
							__( 'GA4 property must have a web stream whose URL matches this site host (%s).', 'shambix-growth-console' ),
							SHAMGRCO_Google::expected_host()
						)
					);
					$out['ga4_property'] = $old['ga4_property'];
				}
			}
		}

		// GA4 outcome event lists (property-scoped). Flat POST keys; omit = keep. Never accept nested blob from POST.
		unset( $in['ga4_outcome_events'] );
		$old_ga4 = preg_replace( '/\D/', '', (string) ( isset( $old['ga4_property'] ) ? $old['ga4_property'] : '' ) );
		$new_ga4 = preg_replace( '/\D/', '', (string) $out['ga4_property'] );
		$blob    = self::normalize_ga4_outcome_events( isset( $old['ga4_outcome_events'] ) ? $old['ga4_outcome_events'] : array() );
		if ( $old_ga4 !== $new_ga4 ) {
			// Property change: re-seed; ignore posted lists (they belong to the previous property).
			$out['ga4_outcome_events'] = self::default_ga4_outcome_events( $new_ga4, '' !== $new_ga4 );
		} else {
			$out['ga4_outcome_events'] = $blob;
			if ( array_key_exists( 'ga4_outcome_leads', $in ) || array_key_exists( 'ga4_outcome_purchases', $in ) ) {
				$leads_in = array_key_exists( 'ga4_outcome_leads', $in ) ? $in['ga4_outcome_leads'] : implode( ', ', $blob['leads'] );
				$purch_in = array_key_exists( 'ga4_outcome_purchases', $in ) ? $in['ga4_outcome_purchases'] : implode( ', ', $blob['purchases'] );
				$out['ga4_outcome_events'] = self::apply_ga4_outcome_lists_from_form( $blob, $leads_in, $purch_in, $new_ga4 );
			}
		}

		if ( isset( $in['site_base'] ) && ! self::google_oauth_connected() ) {
			$out['site_base'] = untrailingslashit( esc_url_raw( trim( $in['site_base'] ) ) );
		} elseif ( isset( $in['site_base'] ) && self::google_oauth_connected() && empty( $out['gsc_site'] ) ) {
			$out['site_base'] = untrailingslashit( esc_url_raw( trim( $in['site_base'] ) ) );
		}
		if ( isset( $in['kw_refresh_days'] ) ) {
			$out['kw_refresh_days'] = max( 14, min( 90, (int) $in['kw_refresh_days'] ) );
		}
		if ( isset( $in['time_budget'] ) ) {
			// Cap to host PHP when known; otherwise keep posted value in the hard 8–120 range.
			$out['time_budget'] = self::clamp_time_budget( (int) $in['time_budget'] );
		}
		// Agent turns: SHAMGRCO_CLAUDE_MAX_TURNS in wp-config only, never from Settings.
		unset( $in['claude_max_turns'] );
		$out['kw_enabled']          = empty( $in['kw_enabled'] ) ? 0 : 1;
		$out['with_ai_on_schedule'] = empty( $in['with_ai_on_schedule'] ) ? 0 : 1;
		if ( ! in_array( $out['schedule'], array( 'off', 'daily', 'weekly' ), true ) ) {
			$out['schedule'] = 'off';
		}
		// Site-model fields are owned by Profiles, never parse/write them here.
		foreach ( self::model_setting_keys() as $k ) {
			unset( $out[ $k ] );
		}
		unset( $out['cloud_api_url'] ); // leftover Settings key, URL is SHAMGRCO_CLOUD_API_URL / DEFAULT_URL only
		if ( $out['schedule'] !== $old['schedule'] ) {
			SHAMGRCO_Jobs::reschedule( $out['schedule'] );
		}

		if ( ! empty( $in['cloud_api_key_clear'] ) ) {
			$out['cloud_api_key'] = '';
			if ( class_exists( 'SHAMGRCO_Cloud' ) ) {
				SHAMGRCO_Cloud::clear_attest();
				SHAMGRCO_Cloud::invalidate_account_cache();
			}
		} elseif ( ! empty( $in['cloud_api_key'] ) ) {
			// Same ciphertext already stored (programmatic update_option of full options): keep as-is.
			if ( isset( $old['cloud_api_key'] ) && (string) $in['cloud_api_key'] === (string) $old['cloud_api_key'] ) {
				$out['cloud_api_key'] = $old['cloud_api_key'];
			} else {
				$ck = sanitize_text_field( $in['cloud_api_key'] );
				if ( 0 === strpos( $ck, SHAMGRCO_Crypto::PREFIX ) ) {
					$plain = self::unwrap( $ck );
					if ( $plain && 0 !== strpos( $plain, 'sgc_' ) ) {
						add_settings_error( self::OPT, 'cloud_key', __( 'Growth Cloud key not saved: it must start with sgc_.', 'shambix-growth-console' ) );
					} elseif ( $plain && 0 === strpos( $plain, 'sgc_' ) ) {
						$enc = SHAMGRCO_Crypto::encrypt( $plain );
						if ( '' === $enc ) {
							add_settings_error( self::OPT, 'cloud_key', __( 'PHP OpenSSL is required to store API keys securely.', 'shambix-growth-console' ) );
							$out['cloud_api_key'] = isset( $old['cloud_api_key'] ) ? $old['cloud_api_key'] : '';
						} else {
							$out['cloud_api_key'] = $enc;
							if ( class_exists( 'SHAMGRCO_Cloud' ) ) {
								SHAMGRCO_Cloud::clear_attest();
								SHAMGRCO_Cloud::invalidate_account_cache();
							}
						}
					} else {
						// Corrupt / empty unwrap: keep previous key, never replace with empty encrypt.
						$out['cloud_api_key'] = isset( $old['cloud_api_key'] ) ? $old['cloud_api_key'] : '';
					}
				} elseif ( 0 !== strpos( $ck, 'sgc_' ) ) {
					add_settings_error( self::OPT, 'cloud_key', __( 'Growth Cloud key not saved: it must start with sgc_.', 'shambix-growth-console' ) );
				} else {
					$enc = SHAMGRCO_Crypto::encrypt( $ck );
					if ( '' === $enc ) {
						add_settings_error( self::OPT, 'cloud_key', __( 'PHP OpenSSL is required to store API keys securely.', 'shambix-growth-console' ) );
						$out['cloud_api_key'] = isset( $old['cloud_api_key'] ) ? $old['cloud_api_key'] : '';
					} else {
						$out['cloud_api_key'] = $enc;
						if ( class_exists( 'SHAMGRCO_Cloud' ) ) {
							SHAMGRCO_Cloud::clear_attest();
							SHAMGRCO_Cloud::invalidate_account_cache();
						}
					}
				}
			}
		}

		// Optional DataForSEO Trends login (billed on their side, not Growth Cloud credits).
		if ( ! empty( $in['dfs_password_clear'] ) ) {
			$out['dfs_login']    = '';
			$out['dfs_password'] = '';
		} else {
			if ( isset( $in['dfs_login'] ) ) {
				$out['dfs_login'] = sanitize_text_field( $in['dfs_login'] );
			}
			if ( ! empty( $in['dfs_password'] ) ) {
				// Do not use sanitize_text_field — it can strip valid password characters.
				$dfs_pass = trim( wp_unslash( (string) $in['dfs_password'] ) );
				$enc      = $dfs_pass !== '' ? SHAMGRCO_Crypto::encrypt( $dfs_pass ) : '';
				if ( '' === $enc ) {
					add_settings_error( self::OPT, 'dfs_pass', __( 'PHP OpenSSL is required to store the DataForSEO password securely.', 'shambix-growth-console' ) );
					$out['dfs_password'] = isset( $old['dfs_password'] ) ? $old['dfs_password'] : '';
				} else {
					$out['dfs_password'] = $enc;
				}
			}
			if ( isset( $out['dfs_login'] ) && '' === trim( (string) $out['dfs_login'] ) ) {
				$out['dfs_password'] = '';
			}
		}

		return $out;
	}

	/* ---------- Google OAuth (admin-post) ---------- */

	/** Log Connect / callback / Disconnect under channel google (Logs → Google auth). Never pass tokens/seal/blob. */
	private static function oauth_log( $ok, $code, $summary, $request = null, $response = null ) {
		if ( ! class_exists( 'SHAMGRCO_Log' ) ) {
			return;
		}
		SHAMGRCO_Log::set_activity_override( 'settings' );
		SHAMGRCO_Log::add(
			'google',
			(bool) $ok,
			$code,
			$summary,
			$request,
			$response,
			array(
				'method' => 'OAUTH',
				'url'    => 'google_oauth',
			)
		);
		SHAMGRCO_Log::clear_activity_override();
	}

	public static function settings_url( $args = array() ) {
		return self::admin_page_url( 'shamgrco-settings', $args );
	}

	/** Whitelist admin pages allowed as Google OAuth return targets. */
	public static function sanitize_oauth_return_page( $page ) {
		$page = sanitize_key( (string) $page );
		return in_array( $page, array( 'shamgrco', 'shamgrco-settings' ), true ) ? $page : 'shamgrco-settings';
	}

	/**
	 * Allowlist oauth_error codes from Worker/Google (never log raw attacker input).
	 *
	 * @param string $code Raw code from query string.
	 * @return string
	 */
	private static function sanitize_oauth_error_code( $code ) {
		$code = sanitize_key( (string) $code );
		$allowed = array(
			'access_denied',
			'invalid_request',
			'unauthorized_client',
			'unsupported_response_type',
			'invalid_scope',
			'server_error',
			'temporarily_unavailable',
			'token_exchange_failed',
			'no_tokens',
			'oauth_denied',
		);
		return in_array( $code, $allowed, true ) ? $code : 'oauth_denied';
	}

	/**
	 * Decode and verify the signed OAuth state against the one-time transient seal.
	 * Must run before any logging or other side effects that use callback query input.
	 *
	 * @param string $state_raw Base64url JSON state from Google/Worker.
	 * @param string $nonce     One-time callback nonce.
	 * @param array  $tr        Transient row (must include seal).
	 * @return true|string True on success, or internal error code.
	 */
	private static function verify_oauth_callback_origin( $state_raw, $nonce, array $tr ) {
		if ( '' === (string) $state_raw || '' === (string) $nonce || empty( $tr['seal'] ) ) {
			return 'missing_state';
		}
		$pad = strlen( $state_raw ) % 4;
		$b64 = strtr( $state_raw, '-_', '+/' ) . ( $pad ? str_repeat( '=', 4 - $pad ) : '' );
		$sj  = json_decode( (string) base64_decode( $b64 ), true );
		if ( ! is_array( $sj ) || empty( $sj['m'] ) || empty( $sj['s'] ) || (string) $sj['s'] !== (string) $tr['seal'] ) {
			return 'state_hmac';
		}
		$expect = hash_hmac(
			'sha256',
			wp_json_encode( array( $sj['n'], $sj['r'], $sj['h'], $sj['s'], $sj['t'] ) ),
			wp_salt( 'auth' )
		);
		if ( ! hash_equals( $expect, (string) $sj['m'] ) || (string) $sj['n'] !== (string) $nonce ) {
			return 'state_hmac';
		}
		if ( (int) $tr['user_id'] !== get_current_user_id() ) {
			return 'user_mismatch';
		}
		return true;
	}

	/** Admin URL for an OAuth return page (dashboard or Settings). */
	public static function admin_page_url( $page, $args = array() ) {
		$url = admin_url( 'admin.php?page=' . self::sanitize_oauth_return_page( $page ) );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	public static function maybe_notice_google_oauth() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, array( 'shamgrco', 'shamgrco-settings', 'shamgrco-help' ), true ) ) {
			return;
		}
		if ( class_exists( 'SHAMGRCO_Google' ) && SHAMGRCO_Google::needs_reauth() ) {
			add_settings_error( self::OPT, 'google_reauth', __( 'Google connection expired or was revoked. Open Settings and Connect with Google again.', 'shambix-growth-console' ), 'error' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['shamgrco_google'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = sanitize_key( wp_unslash( $_GET['shamgrco_google'] ) );
		if ( 'connected' === $msg ) {
			if ( self::google_oauth_connected() ) {
				$type = 'updated';
				if ( 'shamgrco' === $page && self::google_test_ok() ) {
					$ok = __( 'Google connected and tested. Continue setup below.', 'shambix-growth-console' );
				} elseif ( 'shamgrco' === $page ) {
					$ok   = __( 'Google signed in, but the connection test failed. Try Connect again, or choose properties in Settings.', 'shambix-growth-console' );
					$type = 'error';
				} else {
					$ok = __( 'Google connected. Pick matching Search Console and GA4 properties, then Save Changes.', 'shambix-growth-console' );
				}
				add_settings_error( self::OPT, 'google_ok', $ok, $type );
			} else {
				add_settings_error( self::OPT, 'google_err', __( 'Google Connect finished but the connection was not saved. Try Connect again, or open Logs → Google auth for details.', 'shambix-growth-console' ) );
			}
		} elseif ( 'disconnected' === $msg ) {
			add_settings_error( self::OPT, 'google_off', __( 'Google disconnected.', 'shambix-growth-console' ), 'updated' );
		} elseif ( 'error' === $msg ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$detail_raw = isset( $_GET['shamgrco_google_err'] ) ? sanitize_key( wp_unslash( $_GET['shamgrco_google_err'] ) ) : 'unknown';
			// Internal callback codes + any code accepted by sanitize_oauth_error_code() (keep lists in sync).
			$detail_ok  = array(
				'no_matching_property',
				'test_failed',
				'missing_state',
				'state_expired',
				'state_hmac',
				'user_mismatch',
				'missing_blob',
				'unseal_failed',
				'no_refresh_token',
				'save_failed',
				'oauth_not_configured',
				'unknown',
			);
			$detail     = in_array( $detail_raw, $detail_ok, true ) || self::sanitize_oauth_error_code( $detail_raw ) === $detail_raw
				? $detail_raw
				: 'unknown';
			if ( 'no_matching_property' === $detail ) {
				$host = class_exists( 'SHAMGRCO_Google' ) ? SHAMGRCO_Google::expected_host() : '';
				add_settings_error(
					self::OPT,
					'google_err',
					$host
						? sprintf(
							/* translators: %s: site host */
							__( 'No Search Console property matches this site (%s). Connect with a Google account that has access to this website in Search Console and Google Analytics, or create the property then use Refresh properties.', 'shambix-growth-console' ),
							$host
						)
						: __( 'No Search Console property matches this site. Connect with a Google account that has access to this website in Search Console and Google Analytics, or create the property then use Refresh properties.', 'shambix-growth-console' )
				);
			} elseif ( 'test_failed' === $detail ) {
				add_settings_error(
					self::OPT,
					'google_err',
					__( 'Google connection test failed. Confirm the Search Console and GA4 properties in Settings, or Connect with another account.', 'shambix-growth-console' )
				);
			} else {
				add_settings_error(
					self::OPT,
					'google_err',
					sprintf(
						/* translators: %s: error detail code */
						__( 'Google Connect failed: %s', 'shambix-growth-console' ),
						$detail
					)
				);
			}
		}
	}

	public static function oauth_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_google_oauth_start' );
		$admin_page = self::sanitize_oauth_return_page(
			isset( $_GET['return'] ) ? sanitize_text_field( wp_unslash( $_GET['return'] ) ) : 'shamgrco-settings'
		);
		$client_id  = SHAMGRCO_Google::oauth_client_id();
		$redirect   = SHAMGRCO_Google::oauth_redirect_uri();
		if ( ! $client_id || ! $redirect ) {
			self::oauth_log(
				false,
				'oauth_not_configured',
				'oauth start blocked: not configured',
				array(
					'has_client_id' => (bool) $client_id,
					'has_redirect'  => (bool) $redirect,
					'admin_page'    => $admin_page,
				)
			);
			wp_safe_redirect( self::admin_page_url( $admin_page, array( 'shamgrco_google' => 'error', 'shamgrco_google_err' => 'oauth_not_configured' ) ) );
			exit;
		}
		$nonce      = wp_generate_password( 24, false, false );
		$seal       = bin2hex( random_bytes( 32 ) );
		$return_url = admin_url( 'admin-post.php?action=shamgrco_google_oauth_cb' );
		$home_host  = SHAMGRCO_Google::normalize_host( home_url() );
		$ts         = time();
		set_transient(
			'shamgrco_goauth_' . $nonce,
			array(
				'seal'       => $seal,
				'return_url' => $return_url,
				'home'       => $home_host,
				'user_id'    => get_current_user_id(),
				'ts'         => $ts,
				'admin_page' => $admin_page,
			),
			900
		);
		$payload      = array(
			'n' => $nonce,
			'r' => $return_url,
			'h' => $home_host,
			's' => $seal,
			't' => $ts,
		);
		$payload['m'] = hash_hmac( 'sha256', wp_json_encode( array( $payload['n'], $payload['r'], $payload['h'], $payload['s'], $payload['t'] ) ), wp_salt( 'auth' ) );
		$state        = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ), '+/', '-_' ), '=' );
		$auth         = add_query_arg(
			array(
				'client_id'              => $client_id,
				'redirect_uri'           => $redirect,
				'response_type'          => 'code',
				'scope'                  => SHAMGRCO_Google::OAUTH_SCOPES,
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'true',
				'state'                  => $state,
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
		self::oauth_log(
			true,
			'start',
			'oauth start → Google authorize',
			array(
				'home'        => $home_host,
				'redirect'    => $redirect,
				'return_url'  => $return_url,
				'admin_page'  => $admin_page,
				'user_id'     => get_current_user_id(),
				'nonce_len'   => strlen( $nonce ),
				'client_id_prefix' => substr( $client_id, 0, 12 ) . '…',
			)
		);
		$allow_google = static function ( $hosts ) {
			$hosts[] = 'accounts.google.com';
			return $hosts;
		};
		add_filter( 'allowed_redirect_hosts', $allow_google );
		wp_safe_redirect( $auth );
		remove_filter( 'allowed_redirect_hosts', $allow_google );
		exit;
	}

	public static function oauth_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'shambix-growth-console' ), 403 );
		}
		// Sanitize early. Origin (one-time transient + signed state) is verified before any logging.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth return; origin verified via verify_oauth_callback_origin()
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$blob = isset( $_GET['blob'] ) ? sanitize_text_field( wp_unslash( $_GET['blob'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$oerr = isset( $_GET['oauth_error'] ) ? sanitize_text_field( wp_unslash( $_GET['oauth_error'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state_raw = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		// Default return until origin is proven (do not trust transient admin_page before HMAC).
		$admin_page = 'shamgrco-settings';

		// Pre-origin abort: redirect only, no logs (avoids cross-origin log writes from forged oauth_error).
		$abort = function ( $code ) use ( &$admin_page ) {
			wp_safe_redirect(
				SHAMGRCO_Settings::admin_page_url(
					$admin_page,
					array(
						'shamgrco_google'     => 'error',
						'shamgrco_google_err' => sanitize_key( (string) $code ),
					)
				)
			);
			exit;
		};

		if ( ! $nonce || ! $state_raw ) {
			$abort( 'missing_state' );
		}

		$key = 'shamgrco_goauth_' . $nonce;
		$tr  = get_transient( $key );
		if ( ! is_array( $tr ) || empty( $tr['seal'] ) ) {
			$abort( 'state_expired' );
		}

		$origin = self::verify_oauth_callback_origin( $state_raw, $nonce, $tr );
		if ( true !== $origin ) {
			$abort( $origin );
		}

		// Origin proven: consume one-time state, then allow logging / token handling.
		delete_transient( $key );
		if ( ! empty( $tr['admin_page'] ) ) {
			$admin_page = self::sanitize_oauth_return_page( $tr['admin_page'] );
		}

		$fail = function ( $code, $detail = null ) use ( $nonce, $blob, $state_raw, &$admin_page ) {
			$code = sanitize_key( (string) $code );
			self::oauth_log(
				false,
				$code,
				'oauth callback failed: ' . $code,
				array(
					'has_nonce'  => (bool) $nonce,
					'has_blob'   => (bool) $blob,
					'has_state'  => (bool) $state_raw,
					'blob_len'   => strlen( (string) $blob ),
					'admin_page' => $admin_page,
				),
				$detail
			);
			wp_safe_redirect( self::admin_page_url( $admin_page, array( 'shamgrco_google' => 'error', 'shamgrco_google_err' => $code ) ) );
			exit;
		};

		if ( $oerr ) {
			$fail( self::sanitize_oauth_error_code( $oerr ), array( 'source' => 'worker_or_google' ) );
		}
		if ( ! $blob ) {
			$fail( 'missing_blob' );
		}
		$tokens = SHAMGRCO_Google::oauth_unseal( $tr['seal'], $blob );
		if ( ! $tokens || empty( $tokens['refresh_token'] ) ) {
			$fail(
				( $tokens && empty( $tokens['refresh_token'] ) && ! empty( $tokens['access_token'] ) ) ? 'no_refresh_token' : 'unseal_failed',
				array(
					'unsealed'         => (bool) $tokens,
					'has_access_token' => ! empty( $tokens['access_token'] ),
					'has_scope'        => ! empty( $tokens['scope'] ),
					'scope'            => isset( $tokens['scope'] ) ? (string) $tokens['scope'] : '',
				)
			);
		}
		$email = isset( $tokens['email'] ) ? (string) $tokens['email'] : '';
		if ( ! $email && ! empty( $tokens['access_token'] ) ) {
			$ui = wp_remote_get(
				'https://openidconnect.googleapis.com/v1/userinfo',
				array(
					'timeout' => 15,
					'headers' => array( 'Authorization' => 'Bearer ' . $tokens['access_token'] ),
				)
			);
			if ( is_wp_error( $ui ) ) {
				self::oauth_log( false, 'userinfo', 'oauth userinfo failed', null, $ui->get_error_message() );
			} else {
				$uj = json_decode( wp_remote_retrieve_body( $ui ), true );
				if ( ! empty( $uj['email'] ) ) {
					$email = (string) $uj['email'];
				} else {
					self::oauth_log(
						false,
						'userinfo',
						'oauth userinfo missing email',
						null,
						array( 'http' => wp_remote_retrieve_response_code( $ui ) )
					);
				}
			}
		}
		$saved = self::save_google_oauth(
			array(
				'refresh_token' => $tokens['refresh_token'],
				'email'         => $email,
				'scope'         => isset( $tokens['scope'] ) ? (string) $tokens['scope'] : '',
			)
		);
		if ( ! $saved || ! self::google_oauth_connected() ) {
			$fail(
				'save_failed',
				array(
					'save_returned' => (bool) $saved,
					'connected'     => self::google_oauth_connected(),
					'email'         => $email,
				)
			);
		}
		if ( ! empty( $tokens['access_token'] ) && $email ) {
			$enc = SHAMGRCO_Crypto::encrypt( $tokens['access_token'] );
			if ( '' !== $enc ) {
				set_transient( 'shamgrco_gtok_' . md5( $email ), $enc, 3000 );
			}
		}
		self::oauth_log(
			true,
			'connected',
			'oauth connected',
			array(
				'email'      => $email,
				'home'       => isset( $tr['home'] ) ? $tr['home'] : '',
				'scope'      => isset( $tokens['scope'] ) ? (string) $tokens['scope'] : '',
				'admin_page' => $admin_page,
			)
		);
		if ( 'shamgrco' === $admin_page ) {
			$verify = self::post_oauth_wizard_verify();
			self::oauth_log(
				! empty( $verify['ok'] ),
				! empty( $verify['ok'] ) ? 'test_ok' : 'test_fail',
				'oauth wizard verify: ' . ( isset( $verify['message'] ) ? $verify['message'] : '' ),
				array(
					'gsc' => isset( $verify['gsc'] ) ? $verify['gsc'] : '',
					'ga4' => isset( $verify['ga4'] ) ? $verify['ga4'] : '',
				)
			);
		}
		wp_safe_redirect( self::admin_page_url( $admin_page, array( 'shamgrco_google' => 'connected' ) ) );
		exit;
	}

	public static function oauth_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_google_oauth_disconnect' );
		$admin_page = self::sanitize_oauth_return_page(
			isset( $_GET['return'] ) ? sanitize_text_field( wp_unslash( $_GET['return'] ) ) : 'shamgrco-settings'
		);
		$email      = self::google_account_email();
		self::clear_google_oauth( true );
		self::clear_unmatched_google_properties();
		SHAMGRCO_Google::clear_reauth_flag();
		self::oauth_log(
			true,
			'disconnected',
			'oauth disconnected',
			array( 'email' => $email )
		);
		wp_safe_redirect( self::admin_page_url( $admin_page, array( 'shamgrco_google' => 'disconnected' ) ) );
		exit;
	}

	/** Re-list matching GSC/GA4, bind, and re-test (wizard / Settings Refresh properties). */
	public static function refresh_google_props() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_google_refresh_props' );
		$admin_page = self::sanitize_oauth_return_page(
			isset( $_GET['return'] ) ? sanitize_text_field( wp_unslash( $_GET['return'] ) ) : 'shamgrco-settings'
		);
		if ( ! self::google_oauth_connected() && ! self::google_sa() ) {
			wp_safe_redirect( self::admin_page_url( $admin_page, array( 'shamgrco_google' => 'error', 'shamgrco_google_err' => 'not_connected' ) ) );
			exit;
		}
		$verify = self::post_oauth_wizard_verify();
		if ( ! empty( $verify['ok'] ) ) {
			$args = array( 'shamgrco_google' => 'connected' );
		} else {
			$code = isset( $verify['code'] ) ? (string) $verify['code'] : 'test_failed';
			$err  = ( 'shamgrco_google_no_match' === $code || self::google_no_matching_gsc() )
				? 'no_matching_property'
				: 'test_failed';
			$args = array( 'shamgrco_google' => 'error', 'shamgrco_google_err' => $err );
		}
		wp_safe_redirect( self::admin_page_url( $admin_page, $args ) );
		exit;
	}

	/* ---------- AJAX tests ---------- */
	public static function ajax_test_google() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::set_activity_override( 'settings' );
		}
		try {
			$out = self::run_google_test();
			if ( is_wp_error( $out ) ) {
				wp_send_json_error( $out->get_error_message() );
			}
			if ( empty( $out['gsc_ok'] ) ) {
				// Connection failed: cached property lists may be stale; refetch on next load.
				self::invalidate_google_props();
			}
			wp_send_json_success( $out );
		} finally {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
	}

	public static function ajax_list_google_properties() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( ! self::google_oauth_connected() && ! self::google_sa() ) {
			self::oauth_log( false, 'not_connected', 'list properties: Google not connected' );
			wp_send_json_error( __( 'Connect Google first.', 'shambix-growth-console' ) );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::set_activity_override( 'settings' );
		}
		try {
			$g     = new SHAMGRCO_Google();
			$host  = SHAMGRCO_Google::expected_host();
			$sites = $g->gsc_sites_list();
			if ( is_wp_error( $sites ) ) {
				self::oauth_log( false, $sites->get_error_code(), 'list GSC properties failed', array( 'host' => $host ), $sites->get_error_message() );
				wp_send_json_error( $sites->get_error_message() );
			}
			$gsc = array();
			foreach ( $sites as $site ) {
				$gsc[] = array(
					'site'  => $site,
					'match' => SHAMGRCO_Google::gsc_matches_host( $site, $host ),
				);
			}
			$ga4 = $g->ga4_list_properties();
			if ( is_wp_error( $ga4 ) ) {
				self::oauth_log( false, $ga4->get_error_code(), 'list GA4 properties failed', array( 'host' => $host ), $ga4->get_error_message() );
				wp_send_json_error( $ga4->get_error_message() );
			}
			self::store_google_props_snapshot( $host, $gsc, $ga4 );
			$gsc_matches = 0;
			foreach ( $gsc as $row ) {
				if ( ! empty( $row['match'] ) ) {
					++$gsc_matches;
				}
			}
			$ga4_matches = 0;
			foreach ( $ga4 as $row ) {
				if ( ! empty( $row['match'] ) ) {
					++$ga4_matches;
				}
			}
			if ( 0 === $gsc_matches ) {
				self::clear_unmatched_google_properties();
			}
			wp_send_json_success(
				array(
					'host'         => $host,
					'gsc'          => $gsc,
					'ga4'          => $ga4,
					'gsc_matches'  => $gsc_matches,
					'ga4_matches'  => $ga4_matches,
				)
			);
		} finally {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
	}

	public static function ajax_test_cloud() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( ! class_exists( 'SHAMGRCO_Cloud' ) || ! SHAMGRCO_Cloud::enabled() ) {
			wp_send_json_error( __( 'Save a Growth Cloud API key (sgc_…) first.', 'shambix-growth-console' ) );
		}
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::set_activity_override( 'settings' );
		}
		try {
			SHAMGRCO_Cloud::invalidate_account_cache();
			$me = SHAMGRCO_Cloud::account_cached( true );
			if ( is_wp_error( $me ) ) {
				wp_send_json_error( $me->get_error_message() );
			}
			wp_send_json_success( array(
				'ok'      => true,
				'balance' => isset( $me['balance'] ) ? (int) $me['balance'] : null,
				'label'   => isset( $me['label'] ) ? $me['label'] : '',
				'site_id' => isset( $me['site_id'] ) ? $me['site_id'] : '',
				'portal'  => SHAMGRCO_Cloud::portal_credits_url(),
			) );
		} finally {
			if ( class_exists( 'SHAMGRCO_Log' ) ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
	}

	/** Lightweight Cloud status (uses cache unless force=1). */
	public static function ajax_cloud_status() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( ! class_exists( 'SHAMGRCO_Cloud' ) ) {
			wp_send_json_error( __( 'Cloud unavailable', 'shambix-growth-console' ) );
		}
		$force = ! empty( $_POST['force'] );
		$st    = SHAMGRCO_Cloud::ui_status( $force );
		wp_send_json_success( $st );
	}

	/** Recent Cloud credit ledger rows for the header account panel. */
	public static function ajax_cloud_usage() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		if ( ! class_exists( 'SHAMGRCO_Cloud' ) ) {
			wp_send_json_error( __( 'Cloud unavailable', 'shambix-growth-console' ) );
		}
		$force = ! empty( $_POST['force'] );
		$limit = isset( $_POST['limit'] ) ? absint( wp_unslash( $_POST['limit'] ) ) : 5;
		if ( $limit < 1 ) {
			$limit = 5;
		}
		$had = false;
		if ( class_exists( 'SHAMGRCO_Log' ) ) {
			SHAMGRCO_Log::set_activity_override( '' );
			$had = true;
		}
		try {
			$out = SHAMGRCO_Cloud::usage_recent( $limit, $force );
			if ( null === $out ) {
				wp_send_json_success( array( 'events' => array(), 'key_set' => false ) );
			}
			if ( is_wp_error( $out ) ) {
				wp_send_json_error( $out->get_error_message() );
			}
			wp_send_json_success(
				array(
					'events'  => isset( $out['events'] ) ? $out['events'] : array(),
					'key_set' => true,
				)
			);
		} finally {
			if ( $had ) {
				SHAMGRCO_Log::clear_activity_override();
			}
		}
	}

	/**
	 * Compact status line under a Settings section title.
	 *
	 * @param string $state       ok|warn|fail
	 * @param string $label       Short status (e.g. Ready)
	 * @param string $detail      Extra plain text (no HTML)
	 * @param string $id          Optional element id for JS updates
	 * @param string $credits_url Optional portal credits URL; when set, appends Buy credits (new tab)
	 */
	public static function render_section_status( $state, $label, $detail = '', $id = '', $credits_url = '' ) {
		$state = in_array( $state, array( 'ok', 'warn', 'fail' ), true ) ? $state : 'fail';
		$mark  = ( 'ok' === $state ) ? '✓' : ( 'warn' === $state ? '!' : '✗' );
		$attrs = ' class="sgc-section-status is-' . esc_attr( $state ) . '" data-state="' . esc_attr( $state ) . '"';
		if ( $id ) {
			$attrs .= ' id="' . esc_attr( $id ) . '"';
		}
		if ( $credits_url ) {
			$attrs .= ' data-credits-url="' . esc_url( $credits_url ) . '"';
		}
		echo '<p' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs escaped above
		echo '<span class="sgc-section-status-mark" aria-hidden="true">' . esc_html( $mark ) . '</span> ';
		echo '<strong class="sgc-section-status-label">' . esc_html( $label ) . '</strong>';
		if ( $detail ) {
			echo ' <span class="sgc-section-status-detail">' . esc_html( $detail ) . '</span>';
		}
		if ( $credits_url ) {
			echo ' <a class="sgc-section-status-link" href="' . esc_url( $credits_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Buy credits', 'shambix-growth-console' ) . '</a>';
		}
		echo '</p>';
	}

	/* ---------- page ---------- */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( 'SHAMGRCO_Profiles' ) ) {
			SHAMGRCO_Profiles::resolve_request_profile();
		}
		$s     = self::all();
		$p     = self::prefs();
		$sa    = self::google_sa();
		$oauth = self::google_oauth();
		$oauth_on = (bool) $oauth;
		$google_email = self::google_account_email();
		$hatch_on = (bool) $sa;
		$client_ready = (bool) SHAMGRCO_Google::oauth_client_id() && (bool) SHAMGRCO_Google::oauth_redirect_uri();
		$cloud_on = class_exists( 'SHAMGRCO_Cloud' ) && SHAMGRCO_Cloud::enabled();
		$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : '';
		$credits_url = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_credits_url() : $portal;
		$n     = 'shamgrco_settings';
		$field = function ( $k ) use ( $n ) {
			return $n . '[' . $k . ']';
		};
		$pid = class_exists( 'SHAMGRCO_Profiles' ) ? SHAMGRCO_Profiles::current() : '';
		$schema = class_exists( 'SHAMGRCO_Profiles' ) ? (int) get_option( SHAMGRCO_Profiles::SCHEMA_OPT, 0 ) : 0;
		$need_profile = class_exists( 'SHAMGRCO_Profiles' ) && $schema >= 2 && ( ! SHAMGRCO_Profiles::default_id() || ! SHAMGRCO_Profiles::is_ready( SHAMGRCO_Profiles::default_id() ) );
		?>
		<div class="wrap shamgrco-settings">
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_header(); } ?>
			<h1><?php echo esc_html__( 'Growth Console · Settings', 'shambix-growth-console' ); ?></h1>
			<?php if ( $need_profile ) : ?>
				<div class="notice notice-warning"><p><?php
				if ( ! SHAMGRCO_Profiles::default_id() ) {
					echo wp_kses(
						sprintf(
							/* translators: %s: URL to the Profiles admin page */
							__( 'No profile yet. Open <a href="%s">Profiles</a> to create one and run AI profiling before Refresh.', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
						),
						array( 'a' => array( 'href' => true ) )
					);
				} else {
					echo wp_kses(
						sprintf(
							/* translators: %s: URL to edit the default profile */
							__( 'Default profile is not ready. Open <a href="%s">Profiles</a> and run AI Build or Recheck before Refresh.', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( SHAMGRCO_Profiles::default_id() ) ) )
						),
						array( 'a' => array( 'href' => true ) )
					);
				}
				?></p></div>
			<?php endif; ?>
			<?php settings_errors( self::OPT ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'shamgrco' ); ?>
				<?php if ( $pid ) : ?>
					<input type="hidden" name="profile_id" value="<?php echo esc_attr( $pid ); ?>">
				<?php endif; ?>

				<h2 class="title"><?php echo esc_html__( 'Growth Cloud (AI)', 'shambix-growth-console' ); ?></h2>
				<?php
				$cloud_st = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::ui_status() : array( 'connected' => false, 'balance' => null, 'label' => '', 'portal' => $portal, 'error' => '', 'key_set' => false );
				$buy_url  = $credits_url ? $credits_url : ( $portal ? $portal : 'https://growthcloud.shambix.com' );
				if ( ! $cloud_on ) {
					self::render_section_status( 'fail', __( 'Not set up', 'shambix-growth-console' ), __( 'Add a portal API key (sgc_…), Save Changes, then Test.', 'shambix-growth-console' ), 'sgc-cloud-section-status', $buy_url );
					?>
				<div class="notice notice-warning inline sgc-cloud-cta"><p>
					<strong><?php echo esc_html__( 'Connect Growth Cloud to enable AI profiling and analysis.', 'shambix-growth-console' ); ?></strong>
					<?php echo esc_html__( 'Without a site API key, Profiles → Build / Recheck and Dashboard AI advice / Ask will not run.', 'shambix-growth-console' ); ?>
					<a class="button button-primary" href="<?php echo esc_url( $portal ); ?>" target="_blank" rel="noopener" style="margin-left:8px"><?php echo esc_html__( 'Open portal', 'shambix-growth-console' ); ?></a>
					<span class="description" style="margin-left:8px"><?php
					echo wp_kses(
						__( 'Create an account → add this site → copy the <code>sgc_…</code> key → paste below → Save → Test.', 'shambix-growth-console' ),
						array( 'code' => array() )
					);
					?></span>
				</p></div>
					<?php
				} elseif ( ! empty( $cloud_st['connected'] ) ) {
					if ( null !== $cloud_st['balance'] && (int) $cloud_st['balance'] <= 0 ) {
						self::render_section_status( 'warn', __( 'Connected, no credits', 'shambix-growth-console' ), __( 'Buy credits in the portal before AI profiling or analysis.', 'shambix-growth-console' ), 'sgc-cloud-section-status', $buy_url );
					} else {
						$cloud_detail = trim(
							( ! empty( $cloud_st['label'] ) ? $cloud_st['label'] . ' · ' : '' )
							. ( null !== $cloud_st['balance']
								? sprintf(
									/* translators: %d: credit balance */
									__( 'Credits: %d', 'shambix-growth-console' ),
									(int) $cloud_st['balance']
								)
								: __( 'Credits: …', 'shambix-growth-console' ) )
						);
						self::render_section_status( 'ok', __( 'Ready', 'shambix-growth-console' ), $cloud_detail, 'sgc-cloud-section-status', $buy_url );
					}
				} elseif ( ! empty( $cloud_st['error'] ) ) {
					self::render_section_status( 'fail', __( 'Connection problem', 'shambix-growth-console' ), $cloud_st['error'], 'sgc-cloud-section-status', $buy_url );
				} else {
					self::render_section_status( 'warn', __( 'Key saved, not verified', 'shambix-growth-console' ), __( 'Click Test Cloud connection below.', 'shambix-growth-console' ), 'sgc-cloud-section-status', $buy_url );
				}
				?>
				<p><?php
				echo wp_kses(
					sprintf(
						/* translators: %s: URL to Growth Cloud portal Terms */
						__( 'AI runs through Growth Cloud (<a href="%s" target="_blank" rel="noopener">see portal Terms</a>). Credits pay for profile / advice / Ask.', 'shambix-growth-console' ),
						esc_url( class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::legal_url( 'terms' ) : 'https://growthcloud.shambix.com/terms' )
					),
					array(
						'a' => array(
							'href'   => true,
							'target' => true,
							'rel'    => true,
						),
					)
				);
				?><!-- Trends are separate, see DataForSEO below. --></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="sgc-cloud-key"><?php echo esc_html__( 'Growth Cloud API key', 'shambix-growth-console' ); ?></label></th><td>
						<input type="password" id="sgc-cloud-key" name="<?php echo esc_attr( $field( 'cloud_api_key' ) ); ?>" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( self::unwrap( $s['cloud_api_key'] ) ? __( 'Saved, leave blank to keep', 'shambix-growth-console' ) : 'sgc_…' ); ?>">
						<?php if ( self::unwrap( $s['cloud_api_key'] ) ) : ?><label><input type="checkbox" name="<?php echo esc_attr( $field( 'cloud_api_key_clear' ) ); ?>" value="1"> <?php echo esc_html__( 'remove', 'shambix-growth-console' ); ?></label><?php endif; ?>
						<p class="description"><?php
						echo wp_kses(
							sprintf(
								/* translators: %s: URL to the Growth Cloud portal */
								__( 'Get your key from the <a href="%s" target="_blank" rel="noopener">Portal</a>. Paste the key here, <strong>Save Changes</strong>, then test it.', 'shambix-growth-console' ),
								esc_url( $portal ? $portal : 'https://growthcloud.shambix.com' )
							),
							array(
								'a'      => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
								'strong' => array(),
							)
						);
						?>
						<br><small><?php
						echo wp_kses(
							sprintf(
								/* translators: 1: portal URL, 2: mailto link */
								__( 'Always check that you are on the official Growth Cloud portal at <a href="%1$s" target="_blank" rel="noopener">https://growthcloud.shambix.com/</a>. Credits or keys from anywhere else will not be honored; report fraudulent sellers to <a href="mailto:%2$s">%2$s</a>.', 'shambix-growth-console' ),
								esc_url( $portal ? $portal : 'https://growthcloud.shambix.com' ),
								'info@shambix.com'
							),
							array(
								'a' => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
							)
						);
						?></small></p>
						<p>
							<button type="button" class="button" id="sgc-test-cloud"><?php echo esc_html__( 'Test Cloud connection', 'shambix-growth-console' ); ?></button>
							<a class="button" href="<?php echo esc_url( $portal ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Open portal', 'shambix-growth-console' ); ?></a>
							<span id="sgc-cloud-out" class="sgc-out"></span>
						</p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-advice-lang"><?php echo esc_html__( 'Advice language', 'shambix-growth-console' ); ?></label></th><td>
						<?php
						$lang_groups = self::advice_languages();
						$lang_cur    = self::normalize_advice_lang( isset( $s['advice_lang'] ) ? $s['advice_lang'] : 'English' );
						$lang_all    = self::advice_language_choices();
						$lang_label  = isset( $lang_all[ $lang_cur ] ) ? $lang_all[ $lang_cur ] : $lang_cur;
						?>
						<div class="sgc-lang-combo" data-sgc-lang-combo>
							<button type="button" class="sgc-lang-combo-toggle button" id="sgc-advice-lang-toggle" aria-haspopup="listbox" aria-expanded="false" aria-controls="sgc-advice-lang-panel">
								<span class="sgc-lang-combo-label"><?php echo esc_html( $lang_label ); ?></span>
								<span class="sgc-lang-combo-caret" aria-hidden="true">▾</span>
							</button>
							<input type="hidden" name="<?php echo esc_attr( $field( 'advice_lang' ) ); ?>" id="sgc-advice-lang" value="<?php echo esc_attr( $lang_cur ); ?>" />
							<div class="sgc-lang-combo-panel" id="sgc-advice-lang-panel" hidden role="listbox" aria-labelledby="sgc-advice-lang-toggle">
								<label class="screen-reader-text" for="sgc-advice-lang-q"><?php echo esc_html__( 'Search languages', 'shambix-growth-console' ); ?></label>
								<input type="search" class="sgc-lang-combo-q" id="sgc-advice-lang-q" placeholder="<?php echo esc_attr__( 'Search languages…', 'shambix-growth-console' ); ?>" autocomplete="off" />
								<div class="sgc-lang-combo-list" tabindex="-1">
									<div class="sgc-lang-combo-group" data-group="featured">
										<div class="sgc-lang-combo-heading"><?php echo esc_html__( 'Strongest (Anthropic eval)', 'shambix-growth-console' ); ?></div>
										<?php foreach ( $lang_groups['featured'] as $lang_val => $opt_label ) : ?>
											<button type="button" role="option" class="sgc-lang-combo-opt<?php echo $lang_val === $lang_cur ? ' is-selected' : ''; ?>" data-value="<?php echo esc_attr( $lang_val ); ?>" data-label="<?php echo esc_attr( $opt_label ); ?>" aria-selected="<?php echo $lang_val === $lang_cur ? 'true' : 'false'; ?>"><?php echo esc_html( $opt_label ); ?></button>
										<?php endforeach; ?>
									</div>
									<div class="sgc-lang-combo-group" data-group="more">
										<div class="sgc-lang-combo-heading"><?php echo esc_html__( 'More languages', 'shambix-growth-console' ); ?></div>
										<?php foreach ( $lang_groups['more'] as $lang_val => $opt_label ) : ?>
											<button type="button" role="option" class="sgc-lang-combo-opt<?php echo $lang_val === $lang_cur ? ' is-selected' : ''; ?>" data-value="<?php echo esc_attr( $lang_val ); ?>" data-label="<?php echo esc_attr( $opt_label ); ?>" aria-selected="<?php echo $lang_val === $lang_cur ? 'true' : 'false'; ?>"><?php echo esc_html( $opt_label ); ?></button>
										<?php endforeach; ?>
									</div>
									<p class="sgc-lang-combo-empty" hidden><?php echo esc_html__( 'No languages match.', 'shambix-growth-console' ); ?></p>
								</div>
							</div>
						</div>
						<p class="description"><?php
						echo wp_kses(
							sprintf(
								/* translators: %s: Profiles admin URL */
								__( 'Language for AI summaries, the Action plan, and Ask. Admin screens follow your WordPress locale. Site model: <a href="%s">Profiles</a>.', 'shambix-growth-console' ),
								esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) )
							),
							array( 'a' => array( 'href' => true ) )
						);
						echo ' ', esc_html(
							sprintf(
								/* translators: %s: detected site language name */
								__( 'Detected site language: %s.', 'shambix-growth-console' ),
								isset( $lang_all[ self::site_default_advice_lang() ] ) ? $lang_all[ self::site_default_advice_lang() ] : self::site_default_advice_lang()
							)
						);
						?></p>
					</td></tr>
				</table>

				<?php
				$saved_gsc = self::saved_gsc_site();
				$saved_ga4 = '';
				$opt_raw   = get_option( self::OPT, array() );
				if ( is_array( $opt_raw ) && ! empty( $opt_raw['ga4_property'] ) ) {
					$saved_ga4 = (string) $opt_raw['ga4_property'];
				}
				$host_lbl = class_exists( 'SHAMGRCO_Google' ) ? SHAMGRCO_Google::expected_host() : '';
				// Cached property lists: render the selects without calling Google on every Settings load.
				$props_cache = ( self::google_oauth_connected() || self::google_sa() ) ? self::google_props_cached_lists() : null;
				$refresh_props_url = wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_google_refresh_props&return=shamgrco-settings' ), 'shamgrco_google_refresh_props' );
				$needs_reauth = class_exists( 'SHAMGRCO_Google' ) && SHAMGRCO_Google::needs_reauth();
				$no_match     = self::google_no_matching_gsc();
				$test_ok      = self::google_test_ok();
				?>
				<h2 class="title" id="sgc-google"><?php echo esc_html__( 'Google (Search Console + GA4)', 'shambix-growth-console' ); ?></h2>
				<?php
				if ( ! $oauth_on && ! $hatch_on ) {
					if ( ! $client_ready ) {
						self::render_section_status( 'fail', __( 'Not available', 'shambix-growth-console' ), __( 'OAuth client is not configured on this install yet.', 'shambix-growth-console' ), 'sgc-google-section-status' );
					} else {
						self::render_section_status( 'fail', __( 'Not connected', 'shambix-growth-console' ), __( 'Connect with Google using an account that can access this site in Search Console and GA4.', 'shambix-growth-console' ), 'sgc-google-section-status' );
					}
				} elseif ( $needs_reauth ) {
					self::render_section_status( 'fail', __( 'Reconnect required', 'shambix-growth-console' ), __( 'The stored Google token expired or was revoked. Connect with Google again.', 'shambix-growth-console' ), 'sgc-google-section-status' );
				} elseif ( $no_match ) {
					self::render_section_status(
						'fail',
						__( 'No matching properties', 'shambix-growth-console' ),
						sprintf(
							/* translators: %s: site host or "this site" */
							__( 'This Google account has no Search Console property for %s. Disconnect and use another account, or Refresh properties after creating one.', 'shambix-growth-console' ),
							$host_lbl ? $host_lbl : __( 'this site', 'shambix-growth-console' )
						),
						'sgc-google-section-status'
					);
				} elseif ( ! $saved_gsc ) {
					self::render_section_status(
						'warn',
						__( 'Incomplete', 'shambix-growth-console' ),
						$oauth_on
							? __( 'Pick a matching Search Console property (and GA4 if you use it), then Save and Test.', 'shambix-growth-console' )
							: __( 'Pick a matching Search Console property, then Save and Test.', 'shambix-growth-console' ),
						'sgc-google-section-status'
					);
				} elseif ( ! $test_ok ) {
					$t = get_option( 'shamgrco_google_test' );
					$td = ( is_array( $t ) && ! empty( $t['gsc'] ) && empty( $t['gsc_ok'] ) )
						? (string) $t['gsc']
						: __( 'Click Test Google connection to confirm access.', 'shambix-growth-console' );
					self::render_section_status( 'warn', __( 'Not tested yet', 'shambix-growth-console' ), $td, 'sgc-google-section-status' );
				} else {
					$ok_detail = trim(
						( $google_email ? $google_email . ' · ' : '' )
						. $saved_gsc
						. ( $saved_ga4
							? ' · ' . sprintf(
								/* translators: %s: GA4 property ID */
								__( 'GA4 %s', 'shambix-growth-console' ),
								$saved_ga4
							)
							: '' )
					);
					self::render_section_status( 'ok', __( 'Ready', 'shambix-growth-console' ), $ok_detail, 'sgc-google-section-status' );
				}
				?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php echo esc_html__( 'Google account', 'shambix-growth-console' ); ?></th><td>
						<?php if ( $oauth_on ) : ?>
							<p>
								<span class="sgc-badge sgc-badge-ok"><?php echo esc_html__( 'Connected', 'shambix-growth-console' ); ?></span>
								<code><?php echo esc_html( $google_email ? $google_email : __( 'Google account', 'shambix-growth-console' ) ); ?></code>
								<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_google_oauth_disconnect&return=shamgrco-settings' ), 'shamgrco_google_oauth_disconnect' ) ); ?>"><?php echo esc_html__( 'Disconnect', 'shambix-growth-console' ); ?></a>
								<a class="button" href="<?php echo esc_url( $refresh_props_url ); ?>"><?php echo esc_html__( 'Refresh properties', 'shambix-growth-console' ); ?></a>
							</p>
							<p class="description"><?php echo esc_html__( 'Site-wide connection: every admin uses this Google login for Search Console and GA4. Refresh and cron keep working with the stored refresh token.', 'shambix-growth-console' ); ?></p>
						<?php elseif ( $hatch_on ) : ?>
							<p><span class="sgc-badge sgc-badge-ok"><?php echo esc_html__( 'Operator hatch', 'shambix-growth-console' ); ?></span> <code><?php echo esc_html( $sa['client_email'] ); ?></code></p>
							<p class="description"><?php echo esc_html__( 'Quiet service-account hatch. Prefer Connect with Google for normal sites.', 'shambix-growth-console' ); ?></p>
						<?php else : ?>
							<p>
								<?php if ( $client_ready ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_google_oauth_start' ), 'shamgrco_google_oauth_start' ) ); ?>"><?php echo esc_html__( 'Connect with Google', 'shambix-growth-console' ); ?></a>
								<?php else : ?>
									<button type="button" class="button button-primary" disabled><?php echo esc_html__( 'Connect with Google', 'shambix-growth-console' ); ?></button>
									<span class="description"><?php
									echo wp_kses(
										__( 'OAuth client is not configured on this install yet (plugin <code>SHAMGRCO_GOOGLE_CLIENT_ID</code> + Growth Cloud Worker secrets).', 'shambix-growth-console' ),
										array( 'code' => array() )
									);
									?></span>
								<?php endif; ?>
							</p>
							<p class="description"><?php echo esc_html__( 'Sign in with a Google account that can read this site in Search Console and GA4. No service-account JSON paste.', 'shambix-growth-console' ); ?></p>
						<?php endif; ?>
						<?php if ( class_exists( 'SHAMGRCO_Google' ) && SHAMGRCO_Google::needs_reauth() ) : ?>
							<p class="sgc-badge sgc-badge-fail"><?php echo esc_html__( 'Reconnect required: the stored Google token was rejected. Connect with Google again.', 'shambix-growth-console' ); ?></p>
						<?php endif; ?>
					</td></tr>
					<?php if ( $oauth_on || $hatch_on ) : ?>
					<tr><th scope="row"><label for="sgc-gsc-site"><?php echo esc_html__( 'Search Console property', 'shambix-growth-console' ); ?></label></th><td>
						<?php if ( $oauth_on ) : ?>
							<select id="sgc-gsc-site" name="<?php echo esc_attr( $field( 'gsc_site' ) ); ?>" class="regular-text" data-current="<?php echo esc_attr( $saved_gsc ); ?>"<?php echo $props_cache ? ' data-loaded="1"' : ''; ?>>
								<?php
								if ( $props_cache ) {
									echo self::google_props_options_html( 'gsc', $props_cache['gsc'], $saved_gsc, $props_cache['host'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in builder
								} elseif ( $saved_gsc ) {
									// No cached list yet: the saved value stays a real, selected option so Save keeps it while the list loads.
									echo '<option value="' . esc_attr( $saved_gsc ) . '" selected="selected">' . esc_html( $saved_gsc ) . '</option>';
								} else {
									echo '<option value="">' . esc_html__( 'Loading properties…', 'shambix-growth-console' ) . '</option>';
								}
								?>
							</select>
							<button type="button" class="button" id="sgc-google-refresh-props"><?php echo esc_html__( 'Reload list', 'shambix-growth-console' ); ?></button>
							<span class="description" id="sgc-props-cached"><?php
							if ( $props_cache && $props_cache['time'] ) {
								echo esc_html(
									sprintf(
										/* translators: %s: how long ago, e.g. "3 days" */
										__( 'List cached %s ago. Use Reload list after adding a property in Google.', 'shambix-growth-console' ),
										human_time_diff( $props_cache['time'], time() )
									)
								);
							}
							?></span>
							<p class="description" id="sgc-gsc-desc"><?php
							echo wp_kses(
								sprintf(
									/* translators: %s: site host */
									__( 'Only properties matching this site host (<code>%s</code>) can be saved. Domain properties use <code>sc-domain:</code>.', 'shambix-growth-console' ),
									esc_html( $host_lbl )
								),
								array( 'code' => array() )
							);
							?></p>
							<p class="sgc-google-nomatch" id="sgc-google-nomatch" hidden></p>
						<?php else : ?>
							<input type="text" id="sgc-gsc-site" name="<?php echo esc_attr( $field( 'gsc_site' ) ); ?>" value="<?php echo esc_attr( $s['gsc_site'] ); ?>" class="regular-text" placeholder="sc-domain:example.com">
							<p class="description"><?php echo esc_html__( 'Hatch mode: enter the property string manually.', 'shambix-growth-console' ); ?></p>
						<?php endif; ?>
					</td></tr>
					<tr><th scope="row"><label for="sgc-ga4-prop"><?php echo esc_html__( 'GA4 property', 'shambix-growth-console' ); ?></label></th><td>
						<?php if ( $oauth_on ) : ?>
							<select id="sgc-ga4-prop" name="<?php echo esc_attr( $field( 'ga4_property' ) ); ?>" class="regular-text" data-current="<?php echo esc_attr( $saved_ga4 ); ?>"<?php echo $props_cache ? ' data-loaded="1"' : ''; ?>>
								<?php
								if ( $props_cache ) {
									echo self::google_props_options_html( 'ga4', $props_cache['ga4'], $saved_ga4, $props_cache['host'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in builder
								} elseif ( $saved_ga4 ) {
									echo '<option value="' . esc_attr( $saved_ga4 ) . '" selected="selected">' . esc_html( $saved_ga4 ) . '</option>';
								} else {
									echo '<option value="">' . esc_html__( 'Loading properties…', 'shambix-growth-console' ) . '</option>';
								}
								?>
							</select>
							<p class="description" id="sgc-ga4-desc"><?php echo esc_html__( 'Must have a web stream URL matching this site host. Numeric property ID only.', 'shambix-growth-console' ); ?></p>
						<?php else : ?>
							<input type="text" id="sgc-ga4-prop" name="<?php echo esc_attr( $field( 'ga4_property' ) ); ?>" value="<?php echo esc_attr( $s['ga4_property'] ); ?>" class="regular-text" placeholder="123456789">
							<p class="description"><?php echo esc_html__( 'Hatch mode: numeric GA4 property ID.', 'shambix-growth-console' ); ?></p>
						<?php endif; ?>
					</td></tr>
					<?php
					$outcome_blob = self::normalize_ga4_outcome_events( isset( $s['ga4_outcome_events'] ) ? $s['ga4_outcome_events'] : array() );
					$outcome_leads = implode( ', ', $outcome_blob['leads'] );
					$outcome_purch = implode( ', ', $outcome_blob['purchases'] );
					?>
					<?php $is_content_kind = class_exists( 'SHAMGRCO_Profiles' ) && SHAMGRCO_Profiles::is_content_site(); ?>
					<tr><th scope="row"><label for="sgc-ga4-outcome-leads"><?php echo $is_content_kind ? esc_html__( 'GA4 goal events', 'shambix-growth-console' ) : esc_html__( 'GA4 lead events', 'shambix-growth-console' ); ?></label></th><td>
						<input type="text" id="sgc-ga4-outcome-leads" name="<?php echo esc_attr( $field( 'ga4_outcome_leads' ) ); ?>" value="<?php echo esc_attr( $outcome_leads ); ?>" class="large-text" placeholder="<?php echo esc_attr( $is_content_kind ? 'newsletter_signup, sign_up, …' : 'submit_lead_form, mailto_click, …' ); ?>">
						<p class="description"><?php echo $is_content_kind ? esc_html__( 'Exact event names counted as goals (newsletter signups, leads) in the Overview and Tracking. GA4 standard events such as sign_up are only counted if you add them here. Discovered on Refresh; remove a name to stop counting it.', 'shambix-growth-console' ) : esc_html__( 'Exact event names used for Overview lead KPIs and Tracking − on services/catalog sites. Discovered on Refresh; remove a name to stop counting it.', 'shambix-growth-console' ); ?></p>
						<p class="description"><?php echo esc_html__( 'Refresh adds new event names automatically only when they look like a conversion (form submit, lead, email, phone, WhatsApp, signup, booking). Add any other event here yourself.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-ga4-outcome-purchases"><?php echo esc_html__( 'GA4 purchase events', 'shambix-growth-console' ); ?></label></th><td>
						<input type="text" id="sgc-ga4-outcome-purchases" name="<?php echo esc_attr( $field( 'ga4_outcome_purchases' ) ); ?>" value="<?php echo esc_attr( $outcome_purch ); ?>" class="large-text" placeholder="purchase, add_to_cart, …">
						<p class="description"><?php echo esc_html__( 'Exact event names for Overview purchase KPIs and Tracking − on shop sites. Same Refresh discovery and remove-to-suppress behavior.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-site-base"><?php echo esc_html__( 'Canonical site URL', 'shambix-growth-console' ); ?></label></th><td>
						<input type="url" id="sgc-site-base" name="<?php echo esc_attr( $field( 'site_base' ) ); ?>" value="<?php echo esc_attr( $s['site_base'] ); ?>" class="regular-text" <?php echo $oauth_on ? 'readonly' : ''; ?>>
						<p class="description"><?php echo esc_html( $oauth_on ? __( 'Filled from the Search Console property on Save.', 'shambix-growth-console' ) : __( 'As Google indexes it (with or without www). Used to turn GSC URLs into paths.', 'shambix-growth-console' ) ); ?></p>
						<p><button type="button" class="button" id="sgc-test-google"><?php echo esc_html__( 'Test Google connection', 'shambix-growth-console' ); ?></button> <span id="sgc-google-out" class="sgc-out"></span></p>
					</td></tr>
					<?php else : ?>
					<tr><th scope="row"><?php echo esc_html__( 'Properties', 'shambix-growth-console' ); ?></th><td>
						<p class="description"><?php echo esc_html__( 'Connect with Google first, then choose Search Console and GA4 properties here.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<?php endif; ?>
				</table>

				<h2 class="title" id="sgc-trends"><?php echo esc_html__( 'Google Trends & SERP (optional)', 'shambix-growth-console' ); ?></h2>
				<p><?php
				echo wp_kses(
					sprintf(
						/* translators: %s: DataForSEO signup URL */
						__( 'Not required. Opportunity scores already use autocomplete + Search Console. Add <a href="%s" target="_blank" rel="noopener">DataForSEO</a> credentials only if you want a <em>Trend idx</em> column and/or a weekly SERP panel (who Google showed for a few of your searches), billed on your DataForSEO account, not Growth Cloud credits.', 'shambix-growth-console' ),
						esc_url( self::dataforseo_plan_url() )
					),
					array(
						'a'  => array(
							'href'   => true,
							'target' => true,
							'rel'    => true,
						),
						'em' => array(),
					)
				);
				?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="sgc-dfs-login"><?php echo esc_html__( 'DataForSEO login', 'shambix-growth-console' ); ?></label></th><td>
						<input type="text" id="sgc-dfs-login" name="<?php echo esc_attr( $field( 'dfs_login' ) ); ?>" class="regular-text" value="<?php echo esc_attr( $s['dfs_login'] ); ?>" autocomplete="off" placeholder="email@example.com">
					</td></tr>
					<tr><th scope="row"><label for="sgc-dfs-pass"><?php echo esc_html__( 'DataForSEO password', 'shambix-growth-console' ); ?></label></th><td>
						<input type="password" id="sgc-dfs-pass" name="<?php echo esc_attr( $field( 'dfs_password' ) ); ?>" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( self::unwrap( $s['dfs_password'] ) ? __( 'Saved, leave blank to keep', 'shambix-growth-console' ) : __( 'API password', 'shambix-growth-console' ) ); ?>">
						<?php if ( self::unwrap( $s['dfs_password'] ) ) : ?><label><input type="checkbox" name="<?php echo esc_attr( $field( 'dfs_password_clear' ) ); ?>" value="1"> <?php echo esc_html__( 'remove', 'shambix-growth-console' ); ?></label><?php endif; ?>
						<p class="description"><?php echo esc_html__( 'From the DataForSEO dashboard (API access). Stored encrypted. On Refresh: up to 60 keywords missing Trends, plus a weekly SERP snapshot (up to 10 queries) when both fields are set.', 'shambix-growth-console' ); ?></p>
					</td></tr>
				</table>

				<h2 class="title"><?php echo esc_html__( 'Refresh', 'shambix-growth-console' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php echo esc_html__( 'Automatic refresh', 'shambix-growth-console' ); ?></th><td>
						<?php
						$cron_off   = class_exists( 'SHAMGRCO_Jobs' ) && SHAMGRCO_Jobs::wp_cron_disabled();
						$next_cron  = wp_next_scheduled( 'shamgrco_cron_refresh' );
						$last_cron  = (int) get_option( 'shamgrco_last_cron_refresh', 0 );
						$sched_mode = isset( $s['schedule'] ) ? (string) $s['schedule'] : 'off';
						?>
						<select name="<?php echo esc_attr( $field( 'schedule' ) ); ?>"><?php
						foreach (
							array(
								'off'    => __( 'Off (manual only)', 'shambix-growth-console' ),
								'weekly' => __( 'Weekly (Monday 06:00)', 'shambix-growth-console' ),
								'daily'  => __( 'Daily (06:00)', 'shambix-growth-console' ),
							) as $k => $l
						) :
							?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $sched_mode, $k ); ?>><?php echo esc_html( $l ); ?></option><?php
						endforeach;
						?></select>
						<label><input type="checkbox" name="<?php echo esc_attr( $field( 'with_ai_on_schedule' ) ); ?>" value="1" <?php checked( $s['with_ai_on_schedule'] ); ?>> <?php echo esc_html__( 'include AI advice', 'shambix-growth-console' ); ?></label>
						<p class="sgc-cron-status" style="margin:8px 0 4px;">
							<?php if ( $cron_off ) : ?>
								<span class="sgc-badge sgc-badge-fail"><?php echo esc_html__( 'WP-Cron disabled', 'shambix-growth-console' ); ?></span>
								<span class="description" style="margin-left:6px;"><?php echo esc_html__( 'wp-config sets DISABLE_WP_CRON. Growth Console still catches up when an admin opens wp-admin.', 'shambix-growth-console' ); ?></span>
							<?php else : ?>
								<span class="sgc-badge sgc-badge-ok"><?php echo esc_html__( 'WP-Cron enabled', 'shambix-growth-console' ); ?></span>
								<span class="description" style="margin-left:6px;"><?php echo esc_html__( 'WordPress runs due events when someone visits the site or opens wp-admin.', 'shambix-growth-console' ); ?></span>
							<?php endif; ?>
						</p>
						<?php if ( 'off' !== $sched_mode ) : ?>
							<p class="description" style="margin-top:0;">
								<?php
								if ( $next_cron ) {
									echo esc_html(
										sprintf(
											/* translators: %s: next run datetime */
											__( 'Next scheduled run: %s', 'shambix-growth-console' ),
											wp_date( 'D j M Y H:i', $next_cron )
										)
									);
								} else {
									echo esc_html__( 'Next run: not registered yet (Save Changes, or open any admin page to register it).', 'shambix-growth-console' );
								}
								if ( $last_cron ) {
									echo ' · ' . esc_html(
										sprintf(
											/* translators: %s: relative time e.g. "3 hours" */
											__( 'Last scheduled start: %s ago', 'shambix-growth-console' ),
											human_time_diff( $last_cron, time() )
										)
									);
								}
								?>
							</p>
						<?php endif; ?>
						<p class="description"><?php
						echo esc_html__( 'If nobody visited around the scheduled time, the next admin visit starts a catch-up refresh. AI advice needs a Growth Cloud API key and a ready default profile.', 'shambix-growth-console' );
						?></p>
						<details class="sgc-cron-advanced" style="margin-top:6px;">
							<summary><?php echo esc_html__( 'Advanced: real server cron (optional)', 'shambix-growth-console' ); ?></summary>
							<p class="description"><?php
							echo wp_kses(
								sprintf(
									/* translators: %s: wp-cron.php URL */
									__( 'Only needed for fully unattended sites (no admin visits) or when WP-Cron is disabled and you still want runs without opening wp-admin. Have the host hit <code>wp-cron.php</code> every 15 minutes, for example: <code>wget -q -O /dev/null "%s"</code>', 'shambix-growth-console' ),
									esc_html( site_url( 'wp-cron.php' ) )
								),
								array( 'code' => array() )
							);
							?></p>
						</details>
					</td></tr>
					<tr><th scope="row"><?php echo esc_html__( 'Keyword research', 'shambix-growth-console' ); ?></th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( $field( 'kw_enabled' ) ); ?>" value="1" <?php checked( ! empty( $s['kw_enabled'] ) ); ?>> <?php echo esc_html__( 'enabled', 'shambix-growth-console' ); ?></label> · <?php echo esc_html__( 'refresh every', 'shambix-growth-console' ); ?>
						<input type="number" min="14" max="90" name="<?php echo esc_attr( $field( 'kw_refresh_days' ) ); ?>" value="<?php echo (int) max( 14, min( 90, (int) $s['kw_refresh_days'] ) ); ?>" class="small-text"> <?php echo esc_html__( 'days', 'shambix-growth-console' ); ?>
						<p class="description"><?php
						echo wp_kses(
							__( 'On by default. Caches Google + Bing autocomplete (~1,500 requests). GSC positions rematch on every Refresh. Full autocomplete re-runs when older than the interval above, or when you tick <b>+ keywords</b> on the dashboard (e.g. after changing hubs or seeds). Untick Keyword research to skip autocomplete (rematch only).', 'shambix-growth-console' ),
							array( 'b' => array() )
						);
						?></p>
					</td></tr>
					<tr><th scope="row"><?php echo esc_html__( 'Step time budget', 'shambix-growth-console' ); ?></th><td>
						<?php
						$host_php = self::php_max_execution_time();
						$tb_max   = self::time_budget_max();
						$tb_val   = self::clamp_time_budget( (int) $s['time_budget'] );
						$host_lbl = $host_php > 0
							? sprintf(
								/* translators: %d: seconds */
								__( '%ds', 'shambix-growth-console' ),
								$host_php
							)
							: __( 'unlimited / unavailable', 'shambix-growth-console' );
						?>
						<input type="number" min="8" max="<?php echo (int) $tb_max; ?>" name="<?php echo esc_attr( $field( 'time_budget' ) ); ?>" value="<?php echo (int) $tb_val; ?>" class="small-text"> <?php echo esc_html__( 'seconds per request', 'shambix-growth-console' ); ?>
						<span class="description" style="margin-left:.5em;"><?php
						echo wp_kses(
							sprintf(
								/* translators: %s: host PHP max execution time label */
								__( 'Host PHP: <strong>%s</strong>', 'shambix-growth-console' ),
								esc_html( $host_lbl )
							),
							array( 'strong' => array() )
						);
						?></span>
						<p class="description"><?php
						if ( $host_php > 0 && $host_php - 2 < 120 ) {
							echo esc_html(
								sprintf(
									/* translators: 1: max budget seconds, 2: host PHP max execution seconds */
									__( 'Allowed range 8–%1$ds (host PHP %2$ds − 2s headroom). Values above that are lowered on save and at runtime.', 'shambix-growth-console' ),
									$tb_max,
									$host_php
								)
							);
						} elseif ( $host_php > 0 ) {
							echo esc_html(
								sprintf(
									/* translators: 1: max budget seconds, 2: host PHP max execution seconds, 3: max budget seconds again */
									__( 'Allowed range 8–%1$ds (plugin hard max; host PHP reports %2$ds, which is ignored above 120, proxies often time out sooner). Values above %3$ds are lowered on save and at runtime.', 'shambix-growth-console' ),
									$tb_max,
									$host_php,
									$tb_max
								)
							);
						} else {
							echo esc_html__( 'Host PHP limit could not be read (or is unlimited), allowed range 8–120s.', 'shambix-growth-console' );
						}
						echo ' ' . esc_html__( 'AI calls get their own longer timeout.', 'shambix-growth-console' );
						?></p>
					</td></tr>
				</table>

				<h2 class="title"><?php echo esc_html__( 'Dashboard display', 'shambix-growth-console' ); ?></h2>
				<p><?php echo esc_html__( 'How the in-admin dashboard looks and exports. These apply to everyone who opens the dashboard on this site.', 'shambix-growth-console' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="sgc-theme"><?php echo esc_html__( 'Theme', 'shambix-growth-console' ); ?></label></th><td>
						<select id="sgc-theme" name="shamgrco_prefs[theme]">
							<option value="light" <?php selected( $p['theme'], 'light' ); ?>><?php echo esc_html__( 'Light (default)', 'shambix-growth-console' ); ?></option>
							<option value="dark" <?php selected( $p['theme'], 'dark' ); ?>><?php echo esc_html__( 'Dark', 'shambix-growth-console' ); ?></option>
						</select>
						<p class="description"><?php echo esc_html__( 'Starting theme for the dashboard. You can still flip it any time with the ☾ / ☀ button in the plugin header (after the version).', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-delim"><?php echo esc_html__( 'CSV separator', 'shambix-growth-console' ); ?></label></th><td>
						<select id="sgc-delim" name="shamgrco_prefs[csv_delim]">
							<option value=";" <?php selected( $p['csv_delim'], ';' ); ?>><?php echo esc_html__( 'Semicolon ( ; ), Excel in most of Europe', 'shambix-growth-console' ); ?></option>
							<option value="," <?php selected( $p['csv_delim'], ',' ); ?>><?php echo esc_html__( 'Comma ( , ), US Excel / Google Sheets', 'shambix-growth-console' ); ?></option>
						</select>
						<p class="description"><?php
						echo wp_kses(
							__( 'Separator used by <strong>Export CSV</strong> on the Keywords and Action plan tabs (and Activity log export). Files are UTF-8 with a BOM so Excel opens accented text correctly.', 'shambix-growth-console' ),
							array( 'strong' => array() )
						);
						?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-num-format"><?php echo esc_html__( 'Number format', 'shambix-growth-console' ); ?></label></th><td>
						<select id="sgc-num-format" name="shamgrco_prefs[num_format]">
							<option value="eu" <?php selected( $p['num_format'], 'eu' ); ?>><?php echo esc_html__( '1.234,5 (dot thousands, comma decimals)', 'shambix-growth-console' ); ?></option>
							<option value="us" <?php selected( $p['num_format'], 'us' ); ?>><?php echo esc_html__( '1,234.5 (comma thousands, dot decimals)', 'shambix-growth-console' ); ?></option>
						</select>
						<p class="description"><?php echo esc_html__( 'How KPI cards, tables, charts, and the WP admin dashboard widget show numbers. Default uses a comma for decimals.', 'shambix-growth-console' ); ?></p>
					</td></tr>
				</table>

				<?php
				$wp_overrides = self::wp_config_overrides();
				if ( $wp_overrides ) :
					?>
				<h2 class="title"><?php echo esc_html__( 'Operator overrides (wp-config)', 'shambix-growth-console' ); ?></h2>
				<p><?php
				echo wp_kses(
					__( 'These are set in <code>wp-config.php</code> and cannot be changed here. Remove or edit the <code>define()</code> and reload to update.', 'shambix-growth-console' ),
					array( 'code' => array() )
				);
				?></p>
				<table class="form-table" role="presentation">
					<?php foreach ( $wp_overrides as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
						<td>
							<span class="sgc-badge sgc-badge-ok"><?php echo esc_html( $row['value'] ); ?></span>
							<code class="sgc-meta" style="margin-left:8px"><?php echo esc_html( $row['const'] ); ?></code>
							<p class="description"><?php echo esc_html( $row['note'] ); ?></p>
						</td>
					</tr>
					<?php endforeach; ?>
				</table>
				<?php endif; ?>

				<?php submit_button(); ?>
			</form>
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_footer(); } ?>
		</div>
		<?php
	}
}
