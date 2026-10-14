<?php
/**
 * Growth Console → Logs admin page.
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Logs_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_action( 'admin_post_shamgrco_logs_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_shamgrco_logs_delete', array( __CLASS__, 'delete' ) );
		add_action( 'wp_ajax_shamgrco_log_get', array( __CLASS__, 'ajax_get' ) );
	}

	public static function menu() {
		add_submenu_page(
			'shamgrco',
			__( 'Growth Console Logs', 'shambix-growth-console' ),
			__( 'Logs', 'shambix-growth-console' ),
			'manage_options',
			'shamgrco-logs',
			array( __CLASS__, 'render' )
		);
	}

	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_logs_export' );
		SHAMGRCO_Log::export_csv();
	}

	public static function delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed', 'shambix-growth-console' ), 403 );
		}
		check_admin_referer( 'shamgrco_logs_delete' );
		SHAMGRCO_Log::delete_all();
		set_transient( 'shamgrco_notice_' . get_current_user_id(), __( 'All API logs deleted.', 'shambix-growth-console' ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=shamgrco-logs' ) );
		exit;
	}

	public static function ajax_get() {
		check_ajax_referer( 'shamgrco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$e  = SHAMGRCO_Log::get( $id );
		if ( ! $e ) {
			wp_send_json_error( 'not found', 404 );
		}
		wp_send_json_success( $e );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only log filters; capability-gated
		$channel  = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '';
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$activity = isset( $_GET['activity'] ) ? sanitize_key( wp_unslash( $_GET['activity'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$ok_only  = null;
		if ( 'ok' === $status ) {
			$ok_only = true;
		} elseif ( 'fail' === $status ) {
			$ok_only = false;
		}
		$entries = SHAMGRCO_Log::list_entries( 300, $channel, $ok_only, $activity );
		$base    = admin_url( 'admin.php?page=shamgrco-logs' );
		$act_labels = array(
			'refresh'   => __( 'Refresh', 'shambix-growth-console' ),
			'profiling' => __( 'Profiling', 'shambix-growth-console' ),
			'analyzing' => __( 'Analyzing', 'shambix-growth-console' ),
			'asking'    => __( 'Ask', 'shambix-growth-console' ),
			'rebuild'   => __( 'Rebuild', 'shambix-growth-console' ),
			'settings'  => __( 'Settings', 'shambix-growth-console' ),
		);
		?>
		<div class="wrap sgc-wrap shamgrco-logs">
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_header(); } ?>
			<h1><?php esc_html_e( 'Growth Console · Logs', 'shambix-growth-console' ); ?></h1>
			<p><?php
			echo esc_html(
				sprintf(
					/* translators: 1: retention days, 2: max log entries */
					__( 'API calls (AI, Search Console, GA4, Growth Cloud, Google auth), dashboard Jobs (Refresh, profile, AI), and site HTTP fetches. Secrets are redacted. Auto-pruned after %1$d days (max %2$d entries).', 'shambix-growth-console' ),
					(int) SHAMGRCO_Log::RETENTION_DAYS,
					(int) SHAMGRCO_Log::MAX_ENTRIES
				)
			);
			?></p>
			<p class="shamgrco-logs-actions">
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shamgrco_logs_export' ), 'shamgrco_logs_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'shambix-growth-console' ); ?></a>
				<span class="description"><?php
				echo wp_kses(
					sprintf(
						/* translators: %s: Settings admin URL */
						__( 'Uses the CSV delimiter from <a href="%s">Settings</a> (comma or semicolon). Arrays are exported as JSON text.', 'shambix-growth-console' ),
						esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
					),
					array( 'a' => array( 'href' => true ) )
				);
				?></span>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete all API logs?', 'shambix-growth-console' ) ); ?>');">
					<input type="hidden" name="action" value="shamgrco_logs_delete"><?php wp_nonce_field( 'shamgrco_logs_delete' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Delete all logs', 'shambix-growth-console' ); ?></button>
				</form>
			</p>
			<p class="shamgrco-logs-filters">
				<?php esc_html_e( 'Filter:', 'shambix-growth-console' ); ?>
				<a href="<?php echo esc_url( $base ); ?>" class="<?php echo ! $channel && ! $status && ! $activity ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'status', 'fail', $base ) ); ?>" class="<?php echo 'fail' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'Failed', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'status', 'ok', $base ) ); ?>" class="<?php echo 'ok' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'Success', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'claude', $base ) ); ?>" class="<?php echo 'claude' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'AI', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'gsc', $base ) ); ?>" class="<?php echo 'gsc' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'GSC', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'ga4', $base ) ); ?>" class="<?php echo 'ga4' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'GA4', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'cloud', $base ) ); ?>" class="<?php echo 'cloud' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'Cloud', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'google', $base ) ); ?>" class="<?php echo 'google' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'Google auth', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'job', $base ) ); ?>" class="<?php echo 'job' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'Jobs', 'shambix-growth-console' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'channel', 'http', $base ) ); ?>" class="<?php echo 'http' === $channel ? 'current' : ''; ?>"><?php esc_html_e( 'Site HTTP', 'shambix-growth-console' ); ?></a>
			</p>
			<p class="shamgrco-logs-filters">
				<?php esc_html_e( 'Activity:', 'shambix-growth-console' ); ?>
				<a href="<?php echo esc_url( remove_query_arg( 'activity', $base ) ); ?>" class="<?php echo ! $activity ? 'current' : ''; ?>"><?php esc_html_e( 'Any', 'shambix-growth-console' ); ?></a><?php
				foreach ( $act_labels as $ak => $al ) :
					?> · <a href="<?php echo esc_url( add_query_arg( 'activity', $ak, $base ) ); ?>" class="<?php echo $activity === $ak ? 'current' : ''; ?>"><?php echo esc_html( $al ); ?></a><?php
				endforeach;
				?>
			</p>
			<table class="widefat striped shamgrco-logs-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'When (UTC)', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Status', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Channel', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Activity', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Code', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Summary', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Profile', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'ms', 'shambix-growth-console' ); ?></th>
						<th><?php esc_html_e( 'Detail', 'shambix-growth-console' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $entries ) : ?>
					<tr><td colspan="9"><?php esc_html_e( 'No API calls logged yet. Run Refresh, Test Google, Test Cloud, or Ask AI.', 'shambix-growth-console' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $entries as $e ) : ?>
					<tr>
						<td><code><?php echo esc_html( isset( $e['ts'] ) ? str_replace( 'T', ' ', rtrim( $e['ts'], 'Z' ) ) : '' ); ?></code></td>
						<td><?php echo ! empty( $e['ok'] )
							? '<span class="sgc-badge sgc-badge-ok">' . esc_html__( 'success', 'shambix-growth-console' ) . '</span>'
							: '<span class="sgc-badge sgc-badge-fail">' . esc_html__( 'failed', 'shambix-growth-console' ) . '</span>'; ?></td>
						<td><code><?php echo esc_html( $e['channel'] ); ?></code></td>
						<td><?php
							$act = isset( $e['activity'] ) ? (string) $e['activity'] : '';
							echo $act
								? '<code>' . esc_html( isset( $act_labels[ $act ] ) ? $act_labels[ $act ] : $act ) . '</code>'
								: '-';
						?></td>
						<td><code><?php echo esc_html( $e['code'] ); ?></code></td>
						<td><?php echo esc_html( $e['summary'] ); ?></td>
						<td><?php echo $e['profile'] ? '<code>' . esc_html( $e['profile'] ) . '</code>' : '-'; ?></td>
						<td><?php echo $e['ms'] ? (int) $e['ms'] : '-'; ?></td>
						<td><button type="button" class="button-link sgc-log-detail" data-id="<?php echo esc_attr( $e['id'] ); ?>"><?php esc_html_e( 'View', 'shambix-growth-console' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<div id="sgc-log-modal" class="sgc-log-modal" hidden>
				<div class="sgc-log-modal-backdrop" data-close="1"></div>
				<div class="sgc-log-modal-panel" role="dialog" aria-modal="true" aria-labelledby="sgc-log-modal-title">
					<div class="sgc-log-modal-h">
						<strong id="sgc-log-modal-title"><?php esc_html_e( 'Log detail', 'shambix-growth-console' ); ?></strong>
						<button type="button" class="button-link" data-close="1"><?php esc_html_e( 'Close', 'shambix-growth-console' ); ?></button>
					</div>
					<div id="sgc-log-modal-body" class="sgc-log-modal-body"><p class="sgc-meta"><?php esc_html_e( 'Loading…', 'shambix-growth-console' ); ?></p></div>
				</div>
			</div>
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_footer(); } ?>
		</div>
		<?php
	}
}
