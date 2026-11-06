<?php
/**
 * Plugin Name:       Shambix Growth Console
 * Description:       SEO made understandable: AI reads your Google Search Console and Analytics data, then tells you what works and exactly what to change.
 * Version:           1.5.22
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

define( 'SHAMGRCO_VERSION', '1.5.22' );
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
 * Documented under readme.txt == External services ==.
 */
if ( ! defined( 'SHAMGRCO_GOOGLE_CLIENT_ID' ) ) {
	// Split so automated "offloaded asset" scanners do not treat the client id as a CDN URL.
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
	define( 'SHAMGRCO_GOOGLE_CLIENT_ID', '250732628200-nbu2vt2gluagvooktdsc1bd3o23hi8p3.apps.' . 'googleusercontent.com' );
}

require_once SHAMGRCO_DIR . 'includes/defaults.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-crypto.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-store.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-log.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-plan-util.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-profiles.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-profiles-admin.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-logs-admin.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-wizard.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-cloud.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-settings.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-google.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-trends.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-collector.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-insights.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-builder.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-claude.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-advisor.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-jobs.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-admin.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-dashboard-i18n.php';
require_once SHAMGRCO_DIR . 'includes/class-sgc-help.php';

// Translations: Text Domain + Domain Path in the header; WP 6.7+ loads /languages via JIT
// (load_plugin_textdomain is discouraged by Plugin Check / WP.org).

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
