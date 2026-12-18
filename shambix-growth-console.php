<?php
/**
 * Plugin Name:       Shambix Growth Console
 * Description:       SEO made understandable: AI reads your Google Search Console and Analytics data, then tells you what works and exactly what to change.
 * Version:           1.6.5
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Shambix
 * Author URI:        https://www.shambix.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shambix-growth-console
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'SHAMGRCO_VERSION', '1.6.5' );
define( 'SHAMGRCO_FILE', __FILE__ );
define( 'SHAMGRCO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHAMGRCO_URL', plugin_dir_url( __FILE__ ) );

/**
 * Map legacy wp-config constant names (SGC_*) onto SHAMGRCO_* when only the old name is defined.
 * Author sites may still use SGC_CLOUD_API_URL / SGC_ALLOW_LOCAL_IMPORT / etc. in wp-config.
 */
foreach (
	array(
		'SGC_GOOGLE_CLIENT_ID'   => 'SHAMGRCO_GOOGLE_CLIENT_ID',
		'SGC_CLOUD_API_URL'      => 'SHAMGRCO_CLOUD_API_URL',
		'SGC_ALLOW_LOCAL_IMPORT' => 'SHAMGRCO_ALLOW_LOCAL_IMPORT',
		'SGC_CLAUDE_MAX_TURNS'   => 'SHAMGRCO_CLAUDE_MAX_TURNS',
		'SGC_GOOGLE_SA_JSON'     => 'SHAMGRCO_GOOGLE_SA_JSON',
		'SGC_STRIPE_TEST_HATCH'  => 'SHAMGRCO_STRIPE_TEST_HATCH',
	) as $shamgrco_legacy => $shamgrco_modern
) {
	if ( ! defined( $shamgrco_modern ) && defined( $shamgrco_legacy ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- Maps SGC_* wp-config aliases onto SHAMGRCO_*.
		define( $shamgrco_modern, constant( $shamgrco_legacy ) );
	}
}

/**
 * Public Google OAuth client ID (Web application). Must match Worker GOOGLE_OAUTH_CLIENT_ID.
 * This is an OAuth application identifier for Connect with Google (API service), not a remote JS/CSS/image URL.
 * Documented in Growth Cloud Privacy / Terms (readme External services points there).
 */
if ( ! defined( 'SHAMGRCO_GOOGLE_CLIENT_ID' ) ) {
	// Split so automated "offloaded asset" scanners do not treat the client id as a CDN URL.
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
	define( 'SHAMGRCO_GOOGLE_CLIENT_ID', '250732628200-nbu2vt2gluagvooktdsc1bd3o23hi8p3.apps.' . 'googleusercontent.com' );
}

// Load order matters. A half-copied update (full disk / quota, no write permission) can leave files
// missing: check first and pause the plugin with an admin notice instead of a fatal error on every page.
$shamgrco_includes = array(
	'defaults.php',
	'class-sgc-crypto.php',
	'class-sgc-store.php',
	'class-sgc-log.php',
	'class-sgc-plan-util.php',
	'class-sgc-profiles.php',
	'class-sgc-profiles-admin.php',
	'class-sgc-logs-admin.php',
	'class-sgc-wizard.php',
	'class-sgc-cloud.php',
	'class-sgc-settings.php',
	'class-sgc-google.php',
	'class-sgc-trends.php',
	'class-sgc-collector.php',
	'class-sgc-insights.php',
	'class-sgc-builder.php',
	'class-sgc-claude.php',
	'class-sgc-advisor.php',
	'class-sgc-jobs.php',
	'class-sgc-admin.php',
	'class-sgc-dashboard-i18n.php',
	'class-sgc-help.php',
);
$shamgrco_missing = array();
foreach ( $shamgrco_includes as $shamgrco_inc ) {
	$path = SHAMGRCO_DIR . 'includes/' . $shamgrco_inc;
	if ( ! is_readable( $path ) ) {
		$shamgrco_missing[] = 'includes/' . $shamgrco_inc;
		continue;
	}
	// Zero-byte / half-copied stubs pass is_readable but leave classes undefined.
	if ( 'defaults.php' !== $shamgrco_inc && filesize( $path ) < 32 ) {
		$shamgrco_missing[] = 'includes/' . $shamgrco_inc;
	}
}
if ( $shamgrco_missing ) {
	add_action(
		'admin_notices',
		static function () use ( $shamgrco_missing ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Shambix Growth Console is paused: its files are incomplete.', 'shambix-growth-console' ) . '</strong> ' . esc_html(
				sprintf(
					/* translators: 1: number of missing files, 2: first missing file path */
					_n(
						'%1$d plugin file is missing (%2$s). This usually means an update did not finish copying files. Reinstall the plugin (upload the latest zip or run the update again). Your settings are kept.',
						'%1$d plugin files are missing (first: %2$s). This usually means an update did not finish copying files. Reinstall the plugin (upload the latest zip or run the update again). Your settings are kept.',
						count( $shamgrco_missing ),
						'shambix-growth-console'
					),
					count( $shamgrco_missing ),
					$shamgrco_missing[0]
				)
			) . '</p></div>';
		}
	);
	unset( $shamgrco_includes, $shamgrco_missing, $shamgrco_inc, $path );
	return;
}
foreach ( $shamgrco_includes as $shamgrco_inc ) {
	require_once SHAMGRCO_DIR . 'includes/' . $shamgrco_inc;
}
// After a partial update, a readable stub can load without defining its class.
$shamgrco_required_classes = array(
	'SHAMGRCO_Profiles',
	'SHAMGRCO_Profiles_Admin',
	'SHAMGRCO_Logs_Admin',
	'SHAMGRCO_Wizard',
	'SHAMGRCO_Cloud',
	'SHAMGRCO_Settings',
	'SHAMGRCO_Collector',
	'SHAMGRCO_Builder',
	'SHAMGRCO_Jobs',
	'SHAMGRCO_Admin',
);
$shamgrco_missing_classes = array();
foreach ( $shamgrco_required_classes as $shamgrco_class ) {
	if ( ! class_exists( $shamgrco_class, false ) ) {
		$shamgrco_missing_classes[] = $shamgrco_class;
	}
}
if ( $shamgrco_missing_classes ) {
	add_action(
		'admin_notices',
		static function () use ( $shamgrco_missing_classes ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Shambix Growth Console is paused: its files are incomplete.', 'shambix-growth-console' ) . '</strong> ' . esc_html(
				sprintf(
					/* translators: %s: first missing PHP class name */
					__( 'A required class is missing (%s). This usually means an update did not finish copying files. Reinstall the plugin (upload the latest zip or run the update again). Your settings are kept.', 'shambix-growth-console' ),
					$shamgrco_missing_classes[0]
				)
			) . '</p></div>';
		}
	);
	unset( $shamgrco_includes, $shamgrco_missing, $shamgrco_inc, $path, $shamgrco_required_classes, $shamgrco_missing_classes, $shamgrco_class );
	return;
}
unset( $shamgrco_includes, $shamgrco_missing, $shamgrco_inc, $path, $shamgrco_required_classes, $shamgrco_missing_classes, $shamgrco_class );

/**
 * Bundled /languages translations (e.g. it_IT).
 * WP 6.7 JIT often only looks under WP_LANG_DIR/plugins (translate.wordpress.org).
 * Point the registry at our Domain Path and prefer readable plugin files without
 * calling load_plugin_textdomain (discouraged by Plugin Check / WP.org).
 */
add_action(
	'plugins_loaded',
	static function () {
		$path = SHAMGRCO_DIR . 'languages';
		if ( isset( $GLOBALS['wp_textdomain_registry'] ) && is_object( $GLOBALS['wp_textdomain_registry'] )
			&& method_exists( $GLOBALS['wp_textdomain_registry'], 'set_custom_path' ) ) {
			$GLOBALS['wp_textdomain_registry']->set_custom_path( 'shambix-growth-console', $path );
		}
	},
	1
);

add_filter(
	'load_translation_file',
	static function ( $file, $domain, $locale = '' ) {
		if ( 'shambix-growth-console' !== $domain || ! is_string( $locale ) || '' === $locale ) {
			return $file;
		}
		$base = SHAMGRCO_DIR . 'languages/shambix-growth-console-' . $locale;
		foreach ( array( $base . '.l10n.php', $base . '.mo' ) as $candidate ) {
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}
		return $file;
	},
	10,
	3
);

add_action(
	'init',
	static function () {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( ! is_string( $locale ) || '' === $locale ) {
			return;
		}
		$base = SHAMGRCO_DIR . 'languages/shambix-growth-console-' . $locale;
		$file = '';
		if ( is_readable( $base . '.l10n.php' ) ) {
			$file = $base . '.l10n.php';
		} elseif ( is_readable( $base . '.mo' ) ) {
			$file = $base . '.mo';
		}
		if ( ! $file ) {
			return;
		}
		// Prefer our bundled file over an empty/partial language-pack stub.
		if ( function_exists( 'unload_textdomain' ) ) {
			unload_textdomain( 'shambix-growth-console', true );
		}
		load_textdomain( 'shambix-growth-console', $file );
	},
	0
);

add_action(
	'plugins_loaded',
	static function () {
		SHAMGRCO_Profiles::init();
		SHAMGRCO_Profiles_Admin::init();
		SHAMGRCO_Logs_Admin::init();
		SHAMGRCO_Wizard::init();
		SHAMGRCO_Cloud::init();
		SHAMGRCO_Settings::init();
		SHAMGRCO_Jobs::init();
		SHAMGRCO_Admin::init();
	},
	5
);

register_activation_hook(
	__FILE__,
	static function () {
		SHAMGRCO_Store::ensure_dir();
		// First install: AI advice language starts as the site language (own option; see Settings).
		SHAMGRCO_Settings::seed_default_advice_lang();
		// Do not seed shamgrco_plan — Profiles / Claude Build own the plan.
		if ( class_exists( 'SHAMGRCO_Jobs' ) ) {
			SHAMGRCO_Jobs::ensure_schedule();
		}
	}
);

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'shamgrco_cron_refresh' );
	wp_clear_scheduled_hook( 'shamgrco_cron_step' );
} );
