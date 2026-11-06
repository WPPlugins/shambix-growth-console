<?php
/**
 * Profiles submenu: list + edit site-model (moved off Settings).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Profiles_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
	}

	public static function menu() {
		add_submenu_page(
			'shamgrco',
			__( 'Growth Console Profiles', 'shambix-growth-console' ),
			__( 'Profiles', 'shambix-growth-console' ),
			'manage_options',
			'shamgrco-profiles',
			array( __CLASS__, 'render' )
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Admin pages must not be cached (WP Engine / Cloudflare often cache aggressively).
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Pragma: no-cache' );
		}
		$edit = isset( $_GET['edit'] ) ? SHAMGRCO_Profiles::sanitize_id( sanitize_text_field( wp_unslash( $_GET['edit'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only edit screen routing; capability-gated
		if ( $edit && SHAMGRCO_Profiles::exists( $edit ) ) {
			self::render_edit( $edit );
			return;
		}
		self::render_list();
	}

	/**
	 * Colored status pill for list + edit screens.
	 *
	 * @param string $status draft|needs_claude_check|ready|empty
	 * @return string HTML
	 */
	public static function status_badge( $status ) {
		$status = (string) $status;
		$map    = array(
			'ready'              => array( 'ok', __( 'Ready', 'shambix-growth-console' ) ),
			'draft'              => array( 'fail', __( 'Draft', 'shambix-growth-console' ) ),
			'needs_claude_check' => array( 'warn', __( 'Needs AI check', 'shambix-growth-console' ) ),
		);
		if ( isset( $map[ $status ] ) ) {
			list( $cls, $label ) = $map[ $status ];
		} else {
			$cls   = 'fail';
			$label = $status ? $status : __( 'Not ready', 'shambix-growth-console' );
		}
		return '<span class="sgc-badge sgc-badge-' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</span>';
	}

	public static function render_list() {
		settings_errors( 'shamgrco_profiles' );
		$stored = get_transient( SHAMGRCO_Profiles::settings_errors_transient_key() );
		if ( is_array( $stored ) ) {
			foreach ( $stored as $e ) {
				add_settings_error( $e['setting'], $e['code'], $e['message'], $e['type'] );
			}
			delete_transient( SHAMGRCO_Profiles::settings_errors_transient_key() );
			settings_errors( 'shamgrco_profiles' );
		}
		$profiles = SHAMGRCO_Profiles::list_all();
		$default  = SHAMGRCO_Profiles::default_id();
		?>
		<div class="wrap shamgrco-profiles">
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_header(); } ?>
			<h1><?php esc_html_e( 'Growth Console · Profiles', 'shambix-growth-console' ); ?></h1>
			<p><?php
			echo wp_kses(
				sprintf(
					/* translators: %s: Settings admin URL */
					__( 'A <b>profile</b> is one site model for this install (business context, owner constraints, KPI test exclusions, hubs, pages to audit, milestones) plus its Action plan and Refresh/AI data. Enable as many as you need; set one as <b>default</b> for the dashboard and automatic refresh. API keys and connections stay in <a href="%s">Settings</a>.', 'shambix-growth-console' ),
					esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
				),
				array(
					'b' => array(),
					'a' => array( 'href' => true ),
				)
			);
			?></p>
			<?php if ( ! SHAMGRCO_Settings::ai_ready() ) :
				$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : '';
				?>
				<div class="notice notice-error inline"><p>
					<strong><?php esc_html_e( 'Connect Growth Cloud before AI profiling.', 'shambix-growth-console' ); ?></strong>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: Settings admin URL */
							__( 'Add a site API key in <a href="%s">Settings</a>', 'shambix-growth-console' ),
							esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
						),
						array( 'a' => array( 'href' => true ) )
					);
					?>
					<?php if ( $portal ) : ?>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: Growth Cloud portal URL */
								__( 'or <a href="%s" target="_blank" rel="noopener">open the portal</a> to create one', 'shambix-growth-console' ),
								esc_url( $portal )
							),
							array(
								'a' => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
							)
						);
						?>
					<?php endif; ?>
					. <?php esc_html_e( 'Build / Recheck will stay disabled until then.', 'shambix-growth-console' ); ?>
				</p></div>
			<?php endif; ?>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Profile id', 'shambix-growth-console' ); ?></th>
					<th><?php esc_html_e( 'Display name', 'shambix-growth-console' ); ?></th>
					<th><?php esc_html_e( 'Status', 'shambix-growth-console' ); ?></th>
					<th><?php esc_html_e( 'Enabled', 'shambix-growth-console' ); ?></th>
					<th><?php esc_html_e( 'Default', 'shambix-growth-console' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'shambix-growth-console' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $profiles ) : ?>
					<tr><td colspan="6"><?php
					echo wp_kses(
						__( 'No profiles yet. Create one below or import a <code>.json</code> export.', 'shambix-growth-console' ),
						array( 'code' => array() )
					);
					?></td></tr>
				<?php endif; ?>
				<?php foreach ( $profiles as $p ) :
					$st = isset( $p['profile_status'] ) ? $p['profile_status'] : '';
					$pid = isset( $p['id'] ) ? $p['id'] : '';
					?>
					<tr>
						<td><code class="sgc-profile-id"><?php echo esc_html( $pid ); ?></code></td>
						<td><?php echo esc_html( isset( $p['name'] ) ? $p['name'] : $pid ); ?></td>
						<td><?php echo self::status_badge( $st ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper ?></td>
						<td><?php echo ! empty( $p['enabled'] ) ? esc_html__( 'yes', 'shambix-growth-console' ) : esc_html__( 'no', 'shambix-growth-console' ); ?></td>
						<td><?php echo ( $pid === $default ) ? '★' : ''; ?></td>
						<td>
							<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=shamgrco-profiles&edit=' . rawurlencode( $pid ) ) ); ?>"><?php esc_html_e( 'Edit', 'shambix-growth-console' ); ?></a> ·
							<form method="post" style="display:inline"><?php wp_nonce_field( 'shamgrco_profiles' ); ?>
								<input type="hidden" name="profile_id" value="<?php echo esc_attr( $pid ); ?>">
								<?php if ( $pid !== $default ) : ?>
									<button class="button-link" name="shamgrco_profile_action" value="set_default"><?php esc_html_e( 'Set default', 'shambix-growth-console' ); ?></button> ·
								<?php endif; ?>
								<button class="button-link" name="shamgrco_profile_action" value="<?php echo ! empty( $p['enabled'] ) ? 'disable' : 'enable'; ?>"><?php echo ! empty( $p['enabled'] ) ? esc_html__( 'Disable', 'shambix-growth-console' ) : esc_html__( 'Enable', 'shambix-growth-console' ); ?></button> ·
								<button class="button-link" name="shamgrco_profile_action" value="duplicate"><?php esc_html_e( 'Duplicate', 'shambix-growth-console' ); ?></button> ·
								<a class="button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=shamgrco_profile_export&profile=' . rawurlencode( $pid ) ), 'shamgrco_admin', 'nonce' ) ); ?>"><?php esc_html_e( 'Export', 'shambix-growth-console' ); ?></a> ·
								<button class="button-link" name="shamgrco_profile_action" value="delete" onclick="return confirm('<?php echo esc_js( sprintf(
									/* translators: %s: profile id */
									__( 'Delete profile %s?', 'shambix-growth-console' ),
									$pid
								) ); ?>');"><?php esc_html_e( 'Delete', 'shambix-growth-console' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" style="margin-top:1em"><?php wp_nonce_field( 'shamgrco_profiles' ); ?>
				<input type="text" name="profile_id" placeholder="<?php echo esc_attr__( 'id (e.g. blog)', 'shambix-growth-console' ); ?>" pattern="[a-z0-9_-]+" required>
				<input type="text" name="profile_name" placeholder="<?php echo esc_attr__( 'Display name', 'shambix-growth-console' ); ?>">
				<button class="button" name="shamgrco_profile_action" value="create"><?php esc_html_e( 'Create profile', 'shambix-growth-console' ); ?></button>
			</form>
			<form method="post" enctype="multipart/form-data" style="margin-top:1em"><?php wp_nonce_field( 'shamgrco_profiles' ); ?>
				<input type="file" name="profile_file" accept=".json,application/json" required>
				<button class="button" name="shamgrco_profile_action" value="import"><?php esc_html_e( 'Import profile', 'shambix-growth-console' ); ?></button>
				<span class="description"><?php esc_html_e( 'Forces AI recheck before Refresh.', 'shambix-growth-console' ); ?></span>
			</form>
			<p style="margin-top:1em">
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=shamgrco_profile_export_blank' ), 'shamgrco_admin', 'nonce' ) ); ?>"><?php esc_html_e( 'Download blank template', 'shambix-growth-console' ); ?></a>
				<span class="description"><?php esc_html_e( 'Empty profile JSON you can fill offline, then Import.', 'shambix-growth-console' ); ?></span>
			</p>
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_footer(); } ?>
		</div>
		<?php
	}

	public static function render_edit( $id ) {
		SHAMGRCO_Profiles::set_current( $id );
		$stored = get_transient( SHAMGRCO_Profiles::settings_errors_transient_key() );
		if ( is_array( $stored ) ) {
			foreach ( $stored as $e ) {
				add_settings_error( $e['setting'], $e['code'], $e['message'], $e['type'] );
			}
			delete_transient( SHAMGRCO_Profiles::settings_errors_transient_key() );
		}
		// Sticky flash: peek only (cleared on dismiss / next save / next AI publish).
		$flash = SHAMGRCO_Profiles::get_edit_flash( $id );
		$meta  = SHAMGRCO_Profiles::read_meta( $id );
		$model = SHAMGRCO_Profiles::read_model( $id );
		$fields = SHAMGRCO_Profiles::settings_fields_from_model( $model ? $model : SHAMGRCO_Profiles::empty_model() );
		foreach ( array( 'hubs_json', 'modifiers_json', 'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo' ) as $k ) {
			$bad = get_transient( 'shamgrco_invalid_' . $k . '_' . get_current_user_id() );
			if ( false !== $bad ) {
				$fields[ $k ] = $bad;
			}
		}
		$status = isset( $meta['profile_status'] ) ? (string) $meta['profile_status'] : '';
		$job    = class_exists( 'SHAMGRCO_Jobs' ) ? SHAMGRCO_Jobs::public_job( SHAMGRCO_Jobs::current() ) : null;
		?>
		<div class="wrap shamgrco-profiles sgc-profile-edit">
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_header(); } ?>
			<?php
			// Import / duplicate notices stay inside the wrap (below brand header), not in #wpbody-content.
			settings_errors( 'shamgrco_profiles' );
			?>
			<div id="sgc-profile-flash-host" data-profile-id="<?php echo esc_attr( $id ); ?>" data-has-php-flash="<?php echo is_array( $flash ) ? '1' : '0'; ?>">
			<?php
			if ( is_array( $flash ) ) {
				self::render_edit_flash( $flash );
			}
			?>
			</div>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=shamgrco-profiles' ) ); ?>">&larr; <?php esc_html_e( 'All profiles', 'shambix-growth-console' ); ?></a></p>
			<?php
			$st         = isset( $meta['profile_status'] ) ? $meta['profile_status'] : '';
			$can_build  = ( 'draft' === $st || 'ready' === $st || '' === $st );
			$can_check  = ( 'needs_claude_check' === $st || 'ready' === $st );
			$ai_ready   = SHAMGRCO_Settings::ai_ready();
			?>
			<div class="sgc-profile-edit-head">
				<div class="sgc-profile-edit-head-l">
					<h1><?php
					echo esc_html(
						sprintf(
							/* translators: %s: profile display name */
							__( 'Edit profile · %s', 'shambix-growth-console' ),
							$meta['name']
						)
					);
					?> <code><?php echo esc_html( $id ); ?></code></h1>
					<p class="sgc-profile-status"><?php esc_html_e( 'Status:', 'shambix-growth-console' ); ?> <?php echo self::status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper ?>
						<?php if ( ! SHAMGRCO_Profiles::is_ready( $id ) ) : ?>
							<span class="sgc-meta"><?php esc_html_e( 'AI profiling required before Refresh.', 'shambix-growth-console' ); ?></span>
						<?php endif; ?>
					</p>
				</div>
				<div class="sgc-profile-edit-head-r">
					<span class="sgc-profile-ai-label"><?php esc_html_e( 'AI profiling', 'shambix-growth-console' ); ?></span>
					<p class="sgc-profile-ai-actions">
						<button type="button" class="button button-primary" data-job="profile" data-mode="build" data-profile-id="<?php echo esc_attr( $id ); ?>" <?php disabled( ! $ai_ready || ! $can_build ); ?>><?php esc_html_e( 'Build with AI', 'shambix-growth-console' ); ?></button>
						<button type="button" class="button" data-job="profile" data-mode="check" data-profile-id="<?php echo esc_attr( $id ); ?>" <?php disabled( ! $ai_ready || ! $can_check ); ?>><?php esc_html_e( 'Recheck with AI', 'shambix-growth-console' ); ?></button>
					</p>
					<?php if ( ! $ai_ready ) :
						$portal = class_exists( 'SHAMGRCO_Cloud' ) ? SHAMGRCO_Cloud::portal_url() : '';
						?>
						<p class="description"><?php
						if ( $portal ) {
							echo wp_kses(
								sprintf(
									/* translators: 1: Settings admin URL, 2: Growth Cloud portal URL */
									__( 'Connect a Growth Cloud key in <a href="%1$s">Settings</a> or the <a href="%2$s" target="_blank" rel="noopener">portal</a> first.', 'shambix-growth-console' ),
									esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) ),
									esc_url( $portal )
								),
								array(
									'a' => array(
										'href'   => true,
										'target' => true,
										'rel'    => true,
									),
								)
							);
						} else {
							echo wp_kses(
								sprintf(
									/* translators: %s: Settings admin URL */
									__( 'Connect a Growth Cloud key in <a href="%s">Settings</a> first.', 'shambix-growth-console' ),
									esc_url( admin_url( 'admin.php?page=shamgrco-settings' ) )
								),
								array( 'a' => array( 'href' => true ) )
							);
						}
						?></p>
					<?php elseif ( 'needs_claude_check' === $st ) : ?>
						<p class="description"><?php esc_html_e( 'Structural changes need AI Recheck before Refresh.', 'shambix-growth-console' ); ?></p>
					<?php elseif ( 'draft' === $st || '' === $st ) : ?>
						<p class="description"><?php esc_html_e( 'Run Build with AI to create the site model.', 'shambix-growth-console' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<?php self::render_job_chrome( $id, $job ); ?>

			<form method="post"><?php wp_nonce_field( 'shamgrco_profiles' ); ?>
				<input type="hidden" name="shamgrco_profile_action" value="save_model">
				<input type="hidden" name="profile_id" value="<?php echo esc_attr( $id ); ?>">
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Display name', 'shambix-growth-console' ); ?></th><td>
						<input type="text" name="profile_name" value="<?php echo esc_attr( $meta['name'] ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'Label in the Profiles list and the dashboard profile switcher. Not shown to visitors.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-ctx"><?php esc_html_e( 'Business context', 'shambix-growth-console' ); ?></label></th><td>
						<textarea id="sgc-ctx" name="context" rows="6" class="large-text"><?php echo esc_textarea( $fields['context'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Short brief the AI reads on every Advice / Recheck run: who you are, who you sell to, what you offer, and what “success” means on this site.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-owner-constraints"><?php esc_html_e( 'Owner constraints', 'shambix-growth-console' ); ?></label></th><td>
						<textarea id="sgc-owner-constraints" name="owner_constraints" rows="4" class="large-text" placeholder="<?php echo esc_attr__( 'e.g. Do not change page titles. English stays global (no city stuffing). Contact is email-first.', 'shambix-growth-console' ); ?>"><?php echo esc_textarea( isset( $fields['owner_constraints'] ) ? $fields['owner_constraints'] : '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Standing rules the AI must follow on every Advice run (in addition to Ignore reasons on the Action plan). One rule per line is fine. Does not require AI Recheck.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-peer-sites"><?php esc_html_e( 'Sites like yours', 'shambix-growth-console' ); ?></label></th><td>
						<textarea id="sgc-peer-sites" name="peer_sites_text" rows="4" class="large-text" placeholder="<?php echo esc_attr__( 'example-agency.com | Similar service firm in our market', 'shambix-growth-console' ); ?>"><?php echo esc_textarea( isset( $fields['peer_sites_text'] ) ? $fields['peer_sites_text'] : '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Optional context only (0-10). One domain per line; add " | why" after the host if useful. Prefer empty if nothing fits. No ranks. Safe to edit; no AI Recheck.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sgc-site-kind"><?php esc_html_e( 'Site kind', 'shambix-growth-console' ); ?></label></th><td>
						<?php $sk = isset( $fields['site_kind'] ) ? $fields['site_kind'] : 'services'; ?>
						<select id="sgc-site-kind" name="site_kind">
							<option value="services" <?php selected( $sk, 'services' ); ?>><?php esc_html_e( 'Services / leads', 'shambix-growth-console' ); ?></option>
							<option value="shop" <?php selected( $sk, 'shop' ); ?>><?php esc_html_e( 'Shop / ecommerce', 'shambix-growth-console' ); ?></option>
							<option value="content" <?php selected( $sk, 'content' ); ?>><?php esc_html_e( 'Blog / editorial', 'shambix-growth-console' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'How the dashboard measures success. Services = enquiry / lead KPIs on service landings. Shop / ecommerce = product-category hubs (purchase KPIs unless catalog mode is on). AI Build/Recheck can set this. Switching the label alone is safe; run AI Recheck then Refresh so hubs and keyword seeds match.', 'shambix-growth-console' );  echo ' ', esc_html__( 'Blog / editorial = categories become topic hubs; success is reach, engaged visits and signups (not leads).', 'shambix-growth-console' ); ?></p>
						<?php
						$cm = ! empty( $fields['catalog_mode'] );
						if ( SHAMGRCO_Plan_Util::show_catalog_mode_field( class_exists( 'WooCommerce' ), $cm, $sk ) ) :
							?>
						<p style="margin-top:0.75em">
							<label for="sgc-catalog-mode">
								<input type="checkbox" id="sgc-catalog-mode" name="catalog_mode" value="1" <?php checked( $cm ); ?> />
								<?php esc_html_e( 'WooCommerce catalog mode (products shown, no cart / checkout / payments)', 'shambix-growth-console' ); ?>
							</label>
						</p>
						<p class="description" id="sgc-catalog-mode-help"><?php esc_html_e( 'Use when Woo products / categories are primary but there is no online cart/checkout. Checking this sets Site kind to Shop / ecommerce: category hubs stay, outcome KPI = leads / inquiries (not purchases). For a real cart shop, leave this unchecked. Choosing Services clears catalog mode (incidental Woo on a services site should not use catalog mode).', 'shambix-growth-console' ); ?></p>
						<?php endif; ?>
					</td></tr>
				</table>

				<?php
				$adv = self::advanced_profiling_visibility( $meta, $model ? $model : array() );
				if ( ! empty( $adv['show'] ) ) :
					?>
				<details class="sgc-advanced-profiling"<?php echo ! empty( $adv['open'] ) ? ' open' : ''; ?>>
					<summary class="sgc-advanced-profiling-sum">
						<span class="sgc-advanced-profiling-title"><?php esc_html_e( 'Advanced Profiling', 'shambix-growth-console' ); ?> <span class="description">(<?php esc_html_e( 'expert users only', 'shambix-growth-console' ); ?>)</span></span>
						<span class="sgc-advanced-profiling-hint sgc-meta"><?php echo ! empty( $adv['open'] ) ? esc_html__( 'Click to collapse', 'shambix-growth-console' ) : esc_html__( 'Click to expand hubs, regexes, milestones', 'shambix-growth-console' ); ?></span>
					</summary>
					<div class="sgc-advanced-profiling-body">
				<div class="notice notice-info inline" style="margin:1em 0"><p>
					<strong><?php esc_html_e( 'Advanced fields', 'shambix-growth-console' ); ?></strong>
					<?php esc_html_e( 'Money hubs, modifiers, and regexes are normally filled by AI Build/Recheck. Edit by hand only if you know JSON / regex. Invalid values are rejected on Save and kept in the form so you can fix them.', 'shambix-growth-console' ); ?>
				</p></div>

				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Money hubs (JSON)', 'shambix-growth-console' ); ?></th><td>
						<textarea name="hubs_json" rows="14" class="large-text code" spellcheck="false"><?php echo esc_textarea( $fields['hubs_json'] ); ?></textarea>
						<p class="description"><?php
						echo wp_kses(
							__( 'A <b>hub</b> is one offer line the dashboard tracks as money (e.g. a service landing, a top product category, or a blog category). Include a name, its page URLs, and search phrases people use. Keep a <code>home</code> hub for home and contact. Prefer AI Build/Recheck over hand-edits.', 'shambix-growth-console' ),
							array( 'b' => array(), 'code' => array() )
						);
						?></p>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Keyword modifiers (JSON)', 'shambix-growth-console' ); ?></th><td>
						<textarea name="modifiers_json" rows="4" class="large-text code" spellcheck="false"><?php echo esc_textarea( $fields['modifiers_json'] ); ?></textarea>
						<p class="description"><?php
						echo wp_kses(
							__( 'Extra words Refresh appends to every hub seed when building keyword ideas (services: <code> cost</code>; shop: <code> buy</code>; catalog: <code> quote</code>). More modifiers = more keywords and a slower Refresh. Valid JSON keyed by language codes in use, e.g. <code>{"en":[" cost"],"it":[" costo"]}</code> or monolingual <code>{"de":[" kosten"]}</code>.', 'shambix-growth-console' ),
							array( 'code' => array() )
						);
						?></p>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Pages to audit', 'shambix-growth-console' ); ?></th><td>
						<textarea name="audit_pages" rows="5" class="large-text code"><?php echo esc_textarea( $fields['audit_pages'] ); ?></textarea>
						<p class="description"><?php
						echo wp_kses(
							__( 'Paths Refresh scrapes for on-page checks (title, headings, thin copy). One path per line, e.g. <code>/</code>, <code>/contact/</code>. Not the same as hubs: Dashboard <em>Watch this page</em> adds a path here without creating a money hub.', 'shambix-growth-console' ),
							array( 'code' => array(), 'em' => array() )
						);
						?></p>
					</td></tr>
					<?php
					$regex_fields = array(
						'brand' => array(
							'label' => __( 'Brand', 'shambix-growth-console' ),
							'desc'  => __( 'Matches searches that mention your brand name, so brand traffic is split from demand. Leave empty if unsure.', 'shambix-growth-console' ),
						),
						'hobby' => array(
							'label' => __( 'Hobbyist', 'shambix-growth-console' ),
							'desc'  => __( 'Matches how-to or enthusiast searches that rarely convert. Leave empty if unsure.', 'shambix-growth-console' ),
						),
						'buyer' => array(
							'label' => __( 'Buyer-intent', 'shambix-growth-console' ),
							'desc'  => __( 'Matches hire, quote, or buy-intent searches for your kind of site. Leave empty if unsure.', 'shambix-growth-console' ),
						),
						'geo'   => array(
							'label' => __( 'Geo', 'shambix-growth-console' ),
							'desc'  => __( 'Matches place names and local searches (city, region, near me). Leave empty for worldwide targeting.', 'shambix-growth-console' ),
						),
					);
					foreach ( $regex_fields as $k => $rf ) :
						?>
					<tr><th scope="row"><?php
					echo esc_html(
						sprintf(
							/* translators: %s: regex category label (Brand, Hobbyist, etc.) */
							__( '%s (regex)', 'shambix-growth-console' ),
							$rf['label']
						)
					);
					?></th><td>
						<input type="text" name="regex_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $fields[ 'regex_' . $k ] ); ?>" class="large-text code" spellcheck="false">
						<p class="description"><?php echo esc_html( $rf['desc'] ); ?></p>
					</td></tr>
					<?php endforeach; ?>
					<tr><th scope="row"><?php esc_html_e( 'Chart milestones', 'shambix-growth-console' ); ?></th><td>
						<textarea name="milestones" rows="4" class="large-text code"><?php echo esc_textarea( $fields['milestones'] ); ?></textarea>
						<p class="description"><?php
						echo wp_kses(
							__( 'Dates marked as dashed lines on Overview charts (launches, redesigns). One per line: <code>YYYY-MM-DD | label</code>. Safe to edit; no AI Recheck.', 'shambix-growth-console' ),
							array( 'code' => array() )
						);
						?></p>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Change to evaluate', 'shambix-growth-console' ); ?></th><td>
						<input type="date" name="change_date" value="<?php echo esc_attr( $fields['change_date'] ); ?>">
						<p class="description"><?php esc_html_e( 'Anchor date for Overview before/after charts. First Refresh sets it (plus a Growth Console Activated milestone) if empty. Safe to edit; no AI Recheck.', 'shambix-growth-console' ); ?></p>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Shipped', 'shambix-growth-console' ); ?></th><td><p class="description"><?php
					echo wp_kses(
						__( 'Log of work you marked <b>Done</b> on Recommended Action Plan or the Action plan tab. Read-only here.', 'shambix-growth-console' ),
						array( 'b' => array() )
					);
					?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Reset', 'shambix-growth-console' ); ?></th><td>
						<label><input type="checkbox" name="reset_config" value="1"> <?php esc_html_e( 'Reset site model + context to empty stubs on save', 'shambix-growth-console' ); ?></label>
						<p class="description"><?php esc_html_e( 'Wipes hubs, modifiers, regexes, and context for this profile. You will need AI Build again.', 'shambix-growth-console' ); ?></p>
					</td></tr>
				</table>
					</div>
				</details>
					<?php
					// Hidden fields so Save still posts the current model when Advanced is hidden (new empty draft).
				else :
					foreach ( array( 'hubs_json', 'modifiers_json', 'audit_pages', 'regex_brand', 'regex_hobby', 'regex_buyer', 'regex_geo', 'milestones', 'change_date' ) as $hk ) :
						?>
				<input type="hidden" name="<?php echo esc_attr( $hk ); ?>" value="<?php echo esc_attr( isset( $fields[ $hk ] ) ? $fields[ $hk ] : '' ); ?>">
						<?php
					endforeach;
				endif;
				?>
				<?php submit_button( __( 'Save profile', 'shambix-growth-console' ) ); ?>
			</form>

			<?php
			$kpi_adj_rows         = SHAMGRCO_Profiles::get_kpi_adjustments( $id );
			$kpi_adj_kind_default = SHAMGRCO_Profiles::is_purchase_site( $id ) ? 'purchases' : 'leads';
			?>
			<div id="sgc-kpi-adj" class="sgc-kpi-adj" data-profile-id="<?php echo esc_attr( $id ); ?>" data-rows="<?php echo esc_attr( wp_json_encode( $kpi_adj_rows ) ); ?>">
				<hr>
				<h2><?php esc_html_e( 'KPI test exclusions', 'shambix-growth-console' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Subtract owner test leads or purchases from Overview and the WordPress dashboard widget when the date range overlaps the KPI window. Optional event names and page paths limit the subtract to matching GA4 rows. Saved separately; stays Ready and rebuilds the dashboard (no AI Recheck).', 'shambix-growth-console' ); ?></p>
				<table class="widefat striped sgc-kpi-adj-table" style="max-width:1100px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Type', 'shambix-growth-console' ); ?></th>
							<th><?php esc_html_e( 'From', 'shambix-growth-console' ); ?></th>
							<th><?php esc_html_e( 'To', 'shambix-growth-console' ); ?></th>
							<th><?php esc_html_e( 'Count', 'shambix-growth-console' ); ?></th>
							<th><?php esc_html_e( 'Events', 'shambix-growth-console' ); ?></th>
							<th><?php esc_html_e( 'Pages', 'shambix-growth-console' ); ?></th>
							<th><?php esc_html_e( 'Reason', 'shambix-growth-console' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody class="sgc-kpi-adj-body"></tbody>
				</table>
				<p class="sgc-kpi-adj-empty description"<?php echo $kpi_adj_rows ? ' hidden' : ''; ?>><?php esc_html_e( 'No exclusions yet.', 'shambix-growth-console' ); ?></p>
				<div class="sgc-kpi-adj-add" style="margin:1em 0;display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
					<p style="margin:0">
						<label for="sgc-kpi-adj-kind"><?php esc_html_e( 'Type', 'shambix-growth-console' ); ?></label><br>
						<select id="sgc-kpi-adj-kind">
							<option value="leads" <?php selected( $kpi_adj_kind_default, 'leads' ); ?>><?php esc_html_e( 'Leads', 'shambix-growth-console' ); ?></option>
							<option value="purchases" <?php selected( $kpi_adj_kind_default, 'purchases' ); ?>><?php esc_html_e( 'Purchases', 'shambix-growth-console' ); ?></option>
						</select>
					</p>
					<p style="margin:0">
						<label for="sgc-kpi-adj-from"><?php esc_html_e( 'From', 'shambix-growth-console' ); ?></label><br>
						<input type="date" id="sgc-kpi-adj-from">
					</p>
					<p style="margin:0">
						<label for="sgc-kpi-adj-to"><?php esc_html_e( 'To', 'shambix-growth-console' ); ?></label><br>
						<input type="date" id="sgc-kpi-adj-to">
					</p>
					<p style="margin:0">
						<label for="sgc-kpi-adj-count"><?php esc_html_e( 'Count', 'shambix-growth-console' ); ?></label><br>
						<input type="number" id="sgc-kpi-adj-count" min="1" max="100000" value="1" style="width:5em">
					</p>
					<p style="margin:0;flex:1;min-width:180px">
						<label for="sgc-kpi-adj-events"><?php esc_html_e( 'Events', 'shambix-growth-console' ); ?></label><br>
						<input type="text" id="sgc-kpi-adj-events" class="regular-text" maxlength="400" placeholder="<?php echo esc_attr__( 'optional, comma-separated', 'shambix-growth-console' ); ?>">
					</p>
					<p style="margin:0;flex:1;min-width:180px">
						<label for="sgc-kpi-adj-pages"><?php esc_html_e( 'Pages', 'shambix-growth-console' ); ?></label><br>
						<input type="text" id="sgc-kpi-adj-pages" class="regular-text" maxlength="400" placeholder="<?php echo esc_attr__( 'optional, comma-separated paths', 'shambix-growth-console' ); ?>">
					</p>
					<p style="margin:0;flex:1;min-width:160px">
						<label for="sgc-kpi-adj-reason"><?php esc_html_e( 'Reason', 'shambix-growth-console' ); ?></label><br>
						<input type="text" id="sgc-kpi-adj-reason" class="regular-text" maxlength="200" placeholder="<?php echo esc_attr__( 'e.g. Own test form submits', 'shambix-growth-console' ); ?>">
					</p>
					<p style="margin:0">
						<button type="button" class="button" id="sgc-kpi-adj-add-btn"><?php esc_html_e( 'Add', 'shambix-growth-console' ); ?></button>
						<button type="button" class="button" id="sgc-kpi-adj-cancel-btn" hidden><?php esc_html_e( 'Cancel', 'shambix-growth-console' ); ?></button>
					</p>
				</div>
				<p>
					<button type="button" class="button button-primary" id="sgc-kpi-adj-save"><?php esc_html_e( 'Save exclusions', 'shambix-growth-console' ); ?></button>
					<span class="sgc-kpi-adj-status description" style="margin-left:8px" aria-live="polite"></span>
				</p>
			</div>

			<hr>
			<h2><?php esc_html_e( 'Import / Export', 'shambix-growth-console' ); ?></h2>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=shamgrco_profile_export&profile=' . rawurlencode( $id ) ), 'shamgrco_admin', 'nonce' ) ); ?>"><?php esc_html_e( 'Export', 'shambix-growth-console' ); ?></a>
			</p>
			<form method="post" enctype="multipart/form-data" class="sgc-profile-import" style="margin-top:0.5em"><?php wp_nonce_field( 'shamgrco_profiles' ); ?>
				<input type="hidden" name="profile_id" value="<?php echo esc_attr( $id ); ?>">
				<button class="button" name="shamgrco_profile_action" value="import_overwrite"><?php esc_html_e( 'Import overwrite this profile', 'shambix-growth-console' ); ?></button>
				<input type="file" name="profile_file" accept=".json,application/json" required>
			</form>
			<?php if ( class_exists( 'SHAMGRCO_Admin' ) ) { SHAMGRCO_Admin::brand_footer(); } ?>
		</div>
		<?php
	}

	/**
	 * Success / failure banner after AI Build/Recheck or Save.
	 * Custom markup (not WP .notice / .is-dismissible): survives "hide admin notices" plugins
	 * and does not auto-close. Cleared only via dismiss → shamgrco_dismiss_profile_flash.
	 *
	 * @param array $flash Payload from SHAMGRCO_Profiles::set_edit_flash().
	 */
	private static function render_edit_flash( $flash ) {
		$ok     = ! empty( $flash['ok'] );
		$source = isset( $flash['source'] ) ? (string) $flash['source'] : '';
		$mod    = $ok ? 'is-ok' : 'is-err';
		echo '<div class="sgc-profile-flash ' . esc_attr( $mod ) . '" data-sgc-flash="1" role="status">';
		echo '<button type="button" class="sgc-profile-flash-dismiss" aria-label="' . esc_attr__( 'Dismiss this notice.', 'shambix-growth-console' ) . '"><span aria-hidden="true">&times;</span></button>';
		echo '<p class="sgc-profile-flash-title">';
		if ( ! $ok ) {
			$err = isset( $flash['error'] ) ? (string) $flash['error'] : __( 'Something went wrong.', 'shambix-growth-console' );
			if ( 'ai_check' === $source ) {
				echo esc_html(
					sprintf(
						/* translators: %s: error message */
						__( 'AI Recheck failed: %s', 'shambix-growth-console' ),
						$err
					)
				);
			} elseif ( 'ai_build' === $source ) {
				echo esc_html(
					sprintf(
						/* translators: %s: error message */
						__( 'AI Build failed: %s', 'shambix-growth-console' ),
						$err
					)
				);
			} else {
				echo esc_html(
					sprintf(
						/* translators: %s: error message */
						__( 'Save failed: %s', 'shambix-growth-console' ),
						$err
					)
				);
			}
			echo '</p></div>';
			return;
		}

		if ( 'ai_check' === $source ) {
			echo esc_html__( 'AI Recheck saved the profile.', 'shambix-growth-console' );
		} elseif ( 'ai_build' === $source ) {
			echo esc_html__( 'AI Build saved the profile.', 'shambix-growth-console' );
		} else {
			echo esc_html__( 'Profile saved.', 'shambix-growth-console' );
		}
		echo '</p>';

		$summary = isset( $flash['summary'] ) ? trim( (string) $flash['summary'] ) : '';
		if ( '' !== $summary ) {
			echo '<p class="sgc-profile-flash-summary">' . esc_html( $summary ) . '</p>';
		}

		$existing = ! empty( $flash['existing'] );
		$sections = isset( $flash['sections'] ) && is_array( $flash['sections'] ) ? array_filter( array_map( 'strval', $flash['sections'] ) ) : array();
		$hubs_after  = isset( $flash['hubs_after'] ) && is_array( $flash['hubs_after'] ) ? array_map( 'strval', $flash['hubs_after'] ) : array();
		$hubs_added  = isset( $flash['hubs_added'] ) && is_array( $flash['hubs_added'] ) ? array_filter( array_map( 'strval', $flash['hubs_added'] ) ) : array();
		$hubs_removed = isset( $flash['hubs_removed'] ) && is_array( $flash['hubs_removed'] ) ? array_filter( array_map( 'strval', $flash['hubs_removed'] ) ) : array();
		if ( $hubs_after || $hubs_added || $hubs_removed ) {
			echo '<p><strong>' . esc_html__( 'Money hubs now:', 'shambix-growth-console' ) . '</strong> ';
			echo $hubs_after ? esc_html( implode( ', ', $hubs_after ) ) : esc_html__( '(none)', 'shambix-growth-console' );
			echo '</p>';
			if ( $hubs_removed ) {
				echo '<p>' . esc_html__( 'Removed hubs:', 'shambix-growth-console' ) . ' ' . esc_html( implode( ', ', $hubs_removed ) ) . '</p>';
			}
			if ( $hubs_added ) {
				echo '<p>' . esc_html__( 'Added hubs:', 'shambix-growth-console' ) . ' ' . esc_html( implode( ', ', $hubs_added ) ) . '</p>';
			}
		}
		if ( $existing && $sections ) {
			echo '<p><strong>' . esc_html__( 'Updated sections:', 'shambix-growth-console' ) . '</strong></p><ul class="ul-disc">';
			foreach ( $sections as $label ) {
				echo '<li>' . esc_html( $label ) . '</li>';
			}
			echo '</ul>';
		} elseif ( $existing && ! $sections && ! $hubs_added && ! $hubs_removed && '' === $summary ) {
			echo '<p>' . esc_html__( 'No field changes (model already matched).', 'shambix-growth-console' ) . '</p>';
		}

		if ( ! empty( $flash['paths_refresh'] ) ) {
			echo '<p>' . esc_html__( 'Hub paths or audit pages changed: run Refresh data to update the URL map.', 'shambix-growth-console' ) . '</p>';
		}
		$notes = isset( $flash['notes'] ) && is_array( $flash['notes'] ) ? $flash['notes'] : array();
		foreach ( $notes as $note ) {
			$note = (string) $note;
			if ( '' !== $note ) {
				echo '<p>' . esc_html( $note ) . '</p>';
			}
		}
		echo '</div>';
	}

	/**
	 * Whether to show Advanced Profiling, and whether it starts expanded.
	 * New drafts: hidden. Import/duplicate (until ready): shown open. Built / existing: shown collapsed.
	 *
	 * @param array $meta  Profile meta.
	 * @param array $model Profile model (unused; kept for call-site clarity).
	 * @return array{show:bool,open:bool}
	 */
	private static function advanced_profiling_visibility( $meta, $model = array() ) {
		unset( $model );
		$meta   = is_array( $meta ) ? $meta : array();
		$source = isset( $meta['profile_source'] ) ? sanitize_key( (string) $meta['profile_source'] ) : '';
		$status = isset( $meta['profile_status'] ) ? (string) $meta['profile_status'] : '';
		$from_json = in_array( $source, array( 'import', 'duplicate' ), true );

		// Imported / duplicated JSON: reveal expert fields expanded until the profile is ready.
		if ( $from_json && 'ready' !== $status ) {
			return array( 'show' => true, 'open' => true );
		}

		// Fresh create / reset: hide until AI Build (or an import above).
		if ( 'draft' === $status || '' === $status ) {
			return array( 'show' => false, 'open' => false );
		}

		return array( 'show' => true, 'open' => false );
	}

	private static function render_job_chrome( $id, $job ) {
		?>
		<div id="sgc-job" class="sgc-job" <?php echo ( $job && in_array( $job['status'], array( 'running', 'waiting_user' ), true ) ) ? '' : 'hidden'; ?>>
			<div class="sgc-job-h"><strong id="sgc-job-title"><?php esc_html_e( 'Working…', 'shambix-growth-console' ); ?></strong> <span id="sgc-job-step" class="sgc-meta"></span>
				<span class="sgc-job-actions"><button type="button" class="button-link" id="sgc-job-log-toggle"><?php esc_html_e( 'log', 'shambix-growth-console' ); ?></button> · <button type="button" class="button-link" id="sgc-job-cancel"><?php esc_html_e( 'cancel', 'shambix-growth-console' ); ?></button> · <button type="button" class="button-link" id="sgc-job-close"><?php esc_html_e( 'close', 'shambix-growth-console' ); ?></button></span></div>
			<p id="sgc-job-eta" class="sgc-meta sgc-job-eta" hidden></p>
			<div class="sgc-progress"><span id="sgc-job-bar"></span></div>
			<pre id="sgc-job-log" hidden></pre>
			<?php
			if ( class_exists( 'SHAMGRCO_Admin' ) ) {
				SHAMGRCO_Admin::render_job_ask_panel();
			}
			?>
			<div id="sgc-profile-log" class="sgc-ask-log"></div>
		</div>
		<?php
	}
}
