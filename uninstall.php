<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// A half-copied install may lack this file: still delete the options below instead of failing.
if ( is_readable( __DIR__ . '/includes/class-sgc-store.php' ) ) {
	require_once __DIR__ . '/includes/class-sgc-store.php';
	SHAMGRCO_Store::wipe();
}
foreach ( array(
	'shamgrco_settings', 'shamgrco_prefs', 'shamgrco_job', 'shamgrco_plan', 'shamgrco_plan_done', 'shamgrco_plan_ignored', 'shamgrco_ai_report', 'shamgrco_ai_history',
	'shamgrco_store_token', 'shamgrco_last_built', 'shamgrco_last_refresh', 'shamgrco_last_cron_refresh', 'shamgrco_last_ai', 'shamgrco_last_rebuild', 'shamgrco_last_ask', 'shamgrco_last_profile', 'shamgrco_job_durations',
	'shamgrco_default_advice_lang', 'shamgrco_schema', 'shamgrco_profile_default', 'shamgrco_google_test', 'shamgrco_google_props', 'shamgrco_google_reauth', 'shamgrco_google_oauth', 'shamgrco_cloud_attest', 'shamgrco_unslash_repaired',
	'shamgrco_cleared_claude_key_opt', 'shamgrco_migrated_claude_model_55', 'shamgrco_migrated_google_oauth_opt', 'shamgrco_cleared_google_sa_opt',
	// Leftover one-shot flags from retired prefix rename (safe to delete if present).
	'shamgrco_prefix_migrated_v1', 'shamgrco_prefix_migrated_v2', 'shamgrco_cron_healed_v1',
) as $shamgrco_option ) {
	delete_option( $shamgrco_option );
}
// Clear cached Google access tokens and OAuth start transients (shamgrco_gtok_*, shamgrco_goauth_*).
global $wpdb;
if ( isset( $wpdb ) && $wpdb ) {
	$shamgrco_like = $wpdb->esc_like( '_transient_shamgrco_gtok_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of prefixed transients
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $shamgrco_like, $wpdb->esc_like( '_transient_timeout_shamgrco_gtok_' ) . '%' ) );
	$shamgrco_like2 = $wpdb->esc_like( '_transient_shamgrco_goauth_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of prefixed transients
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $shamgrco_like2, $wpdb->esc_like( '_transient_timeout_shamgrco_goauth_' ) . '%' ) );
}
delete_transient( 'shamgrco_cron_catchup_lock' );
wp_clear_scheduled_hook( 'shamgrco_cron_refresh' );
wp_clear_scheduled_hook( 'shamgrco_cron_step' );
