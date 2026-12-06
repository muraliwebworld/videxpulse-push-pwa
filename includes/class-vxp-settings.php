<?php
/**
 * WordPress Admin Settings Page for Videxpulse Push & PWA.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VXP_PWA_Settings {

	/**
	 * Register admin hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_vxp_pwa_test_connection', array( __CLASS__, 'handle_test_connection' ) );
		add_action( 'admin_post_vxp_pwa_test_push', array( __CLASS__, 'handle_test_push' ) );
	}

	/**
	 * Register top-level Videxpulse admin sidebar menu.
	 */
	public static function add_menu_page(): void {
		add_menu_page(
			__( 'Videxpulse Push & PWA', 'videxpulse-push-pwa' ),
			__( 'Videxpulse', 'videxpulse-push-pwa' ),
			'manage_options',
			'videxpulse-push-pwa',
			array( __CLASS__, 'render_page' ),
			'dashicons-megaphone',
			58
		);
	}

	/**
	 * Enqueue admin CSS only on our settings page.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_videxpulse-push-pwa' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'vxp-pwa-admin',
			VXP_PWA_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			VXP_PWA_VERSION
		);
	}

	/**
	 * Register option & sanitization callback.
	 */
	public static function register_settings(): void {
		register_setting(
			'vxp_pwa_options_group',
			VXP_PWA_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => vxp_pwa_get_settings(),
			)
		);
	}

	/**
	 * Sanitize and validate all plugin settings.
	 *
	 * @param array<string, mixed> $input Raw form input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ): array {
		$existing = vxp_pwa_get_settings();
		$raw      = is_array( $input ) ? $input : array();

		$base_url = isset( $raw['base_url'] ) ? esc_url_raw( trim( (string) $raw['base_url'] ), array( 'https', 'http' ) ) : $existing['base_url'];
		if ( '' === $base_url ) {
			$base_url = 'https://videxpulse.cloud';
		}

		$secret_input = isset( $raw['secret_key'] ) ? trim( sanitize_text_field( (string) $raw['secret_key'] ) ) : '';
		$secret_key   = '' !== $secret_input ? $secret_input : (string) $existing['secret_key'];

		$allowed_types = get_post_types( array( 'public' => true ), 'names' );
		$raw_types     = isset( $raw['post_types'] ) && is_array( $raw['post_types'] ) ? $raw['post_types'] : array();
		$post_types    = array();
		foreach ( $raw_types as $pt ) {
			$key = sanitize_key( (string) $pt );
			if ( isset( $allowed_types[ $key ] ) ) {
				$post_types[] = $key;
			}
		}
		if ( empty( $post_types ) ) {
			$post_types = array( 'post' );
		}

		// Clear cached Service Worker when settings change.
		delete_transient( 'vxp_pwa_sw_cache' );

		return array(
			'base_url'             => untrailingslashit( $base_url ),
			'app_id'               => isset( $raw['app_id'] ) ? sanitize_text_field( trim( (string) $raw['app_id'] ) ) : '',
			'api_key'              => isset( $raw['api_key'] ) ? sanitize_text_field( trim( (string) $raw['api_key'] ) ) : '',
			'secret_key'           => $secret_key,
			'enable_web_push'      => ! empty( $raw['enable_web_push'] ) ? 1 : 0,
			'enable_pwa'           => ! empty( $raw['enable_pwa'] ) ? 1 : 0,
			'auto_push_on_publish' => ! empty( $raw['auto_push_on_publish'] ) ? 1 : 0,
			'post_types'           => $post_types,
			'title_template'       => isset( $raw['title_template'] ) ? sanitize_text_field( (string) $raw['title_template'] ) : '{post_title}',
			'body_template'        => isset( $raw['body_template'] ) ? sanitize_text_field( (string) $raw['body_template'] ) : '{post_excerpt}',
			'default_topics'       => isset( $raw['default_topics'] ) ? sanitize_text_field( trim( (string) $raw['default_topics'] ) ) : '',
		);
	}

	/**
	 * Handle Test Connection button.
	 */
	public static function handle_test_connection(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'videxpulse-push-pwa' ), 403 );
		}
		check_admin_referer( 'vxp_pwa_test_connection_action', 'vxp_pwa_nonce' );

		$result = VXP_PWA_Api_Client::mint_sdk_token( 'web', array( 'register' ) );
		if ( is_wp_error( $result ) ) {
			self::redirect_with_notice( 'error', $result->get_error_message() );
		}

		self::redirect_with_notice( 'success', __( 'Connected to Videxpulse successfully! Short-lived SDK token verified.', 'videxpulse-push-pwa' ) );
	}

	/**
	 * Handle Send Test Broadcast button.
	 */
	public static function handle_test_push(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'videxpulse-push-pwa' ), 403 );
		}
		check_admin_referer( 'vxp_pwa_test_push_action', 'vxp_pwa_nonce' );

		$title = isset( $_POST['test_title'] ) ? sanitize_text_field( wp_unslash( $_POST['test_title'] ) ) : '';
		$body  = isset( $_POST['test_body'] ) ? sanitize_text_field( wp_unslash( $_POST['test_body'] ) ) : '';
		$url   = isset( $_POST['test_url'] ) ? esc_url_raw( wp_unslash( $_POST['test_url'] ) ) : home_url( '/' );

		if ( '' === $title || '' === $body ) {
			self::redirect_with_notice( 'error', __( 'Test notification title and body are required.', 'videxpulse-push-pwa' ) );
		}

		$res = VXP_PWA_Api_Client::send_notification(
			array(
				'audienceType' => 'broadcast',
				'title'        => $title,
				'body'         => $body,
				'clickUrl'     => $url ? $url : home_url( '/' ),
			)
		);

		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}

		self::redirect_with_notice( 'success', __( 'Test broadcast notification queued on Videxpulse!', 'videxpulse-push-pwa' ) );
	}

	/**
	 * Redirect back to settings page with a transient notice.
	 */
	private static function redirect_with_notice( string $type, string $message ): void {
		set_transient(
			'vxp_pwa_admin_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=videxpulse-push-pwa' ) );
		exit;
	}

	/**
	 * Render the Settings UI.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = vxp_pwa_get_settings();
		$has_secret = ! empty( $settings['secret_key'] );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$notice     = get_transient( 'vxp_pwa_admin_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'vxp_pwa_admin_notice_' . get_current_user_id() );
		}
		?>
		<div class="wrap vxp-pwa-wrap">
			<h1><?php esc_html_e( 'Videxpulse Push & PWA Settings', 'videxpulse-push-pwa' ); ?></h1>

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( (string) $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="vxp-pwa-card">
				<h2><?php esc_html_e( 'Connection & Credentials', 'videxpulse-push-pwa' ); ?></h2>
				<p>
					<?php esc_html_e( 'Copy your App ID, API Key, and Secret Key from your Videxpulse Dashboard (Quickstart & API or App Settings).', 'videxpulse-push-pwa' ); ?>
					<span class="vxp-pwa-badge <?php echo VXP_PWA_Api_Client::is_configured() ? 'vxp-pwa-badge-ok' : 'vxp-pwa-badge-pending'; ?>">
						<?php echo VXP_PWA_Api_Client::is_configured() ? esc_html__( 'Configured', 'videxpulse-push-pwa' ) : esc_html__( 'Setup Required', 'videxpulse-push-pwa' ); ?>
					</span>
				</p>

				<form method="post" action="options.php">
					<?php settings_fields( 'vxp_pwa_options_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="vxp-base-url"><?php esc_html_e( 'Videxpulse Server URL', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-base-url" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[base_url]" type="url" class="regular-text" value="<?php echo esc_attr( (string) $settings['base_url'] ); ?>" required />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-app-id"><?php esc_html_e( 'App ID', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-app-id" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[app_id]" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['app_id'] ); ?>" placeholder="app_..." required />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-api-key"><?php esc_html_e( 'API Key', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-api-key" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[api_key]" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['api_key'] ); ?>" placeholder="vpkey_..." required />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-secret-key"><?php esc_html_e( 'Secret Key', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-secret-key" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[secret_key]" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has_secret ? esc_attr__( 'Saved (leave blank to keep current)', 'videxpulse-push-pwa' ) : esc_attr__( 'vpsec_...', 'videxpulse-push-pwa' ); ?>" />
								<p class="description"><?php esc_html_e( 'Stored strictly on your WordPress server and never exposed to site visitors.', 'videxpulse-push-pwa' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Frontend Features', 'videxpulse-push-pwa' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[enable_web_push]" value="1" <?php checked( ! empty( $settings['enable_web_push'] ) ); ?> />
									<?php esc_html_e( 'Enable Web Push Opt-In Bell & Prompt', 'videxpulse-push-pwa' ); ?>
								</label><br />
								<label>
									<input type="checkbox" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[enable_pwa]" value="1" <?php checked( ! empty( $settings['enable_pwa'] ) ); ?> />
									<?php esc_html_e( 'Enable Progressive Web App (PWA) Manifest, Offline Cache & Install Prompt (configured in Videxpulse Dashboard)', 'videxpulse-push-pwa' ); ?>
								</label>
								<p class="description">
									<?php
									printf(
										/* translators: %s: Service worker URL */
										esc_html__( 'Service Worker URL: %s', 'videxpulse-push-pwa' ),
										'<code>' . esc_html( home_url( '/videxpulse-push-sw.js' ) ) . '</code>'
									);
									?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Auto-Push on Post Publish', 'videxpulse-push-pwa' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[auto_push_on_publish]" value="1" <?php checked( ! empty( $settings['auto_push_on_publish'] ) ); ?> />
									<?php esc_html_e( 'Automatically send a broadcast push notification when a post is published', 'videxpulse-push-pwa' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Note: For new posts, the "Send push notification when published" checkbox in the post editor is enabled by default. Once the post is published, that checkbox is automatically disabled/unchecked. When updating an already-published post, check that box in the post editor if you want to send a push notification for the update.', 'videxpulse-push-pwa' ); ?>
								</p>
								<p style="margin-top:8px;"><strong><?php esc_html_e( 'Enabled Post Types:', 'videxpulse-push-pwa' ); ?></strong></p>
								<?php foreach ( $post_types as $pt_obj ) : ?>
									<?php
									if ( 'attachment' === $pt_obj->name ) {
										continue;
									}
									$checked = in_array( $pt_obj->name, (array) $settings['post_types'], true );
									?>
									<label style="margin-right:12px;">
										<input type="checkbox" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[post_types][]" value="<?php echo esc_attr( $pt_obj->name ); ?>" <?php checked( $checked ); ?> />
										<?php echo esc_html( $pt_obj->labels->singular_name ); ?>
									</label>
								<?php endforeach; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-title-tpl"><?php esc_html_e( 'Notification Title Template', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-title-tpl" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[title_template]" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['title_template'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Supports {post_title} and {site_name}.', 'videxpulse-push-pwa' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-body-tpl"><?php esc_html_e( 'Notification Body Template', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-body-tpl" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[body_template]" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['body_template'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Supports {post_excerpt}, {post_title}, and {site_name}.', 'videxpulse-push-pwa' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-default-topics"><?php esc_html_e( 'Default Visitor Topics (Optional)', 'videxpulse-push-pwa' ); ?></label></th>
							<td>
								<input id="vxp-default-topics" name="<?php echo esc_attr( VXP_PWA_OPTION_KEY ); ?>[default_topics]" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['default_topics'] ); ?>" placeholder="announcements, breaking-news" />
								<p class="description"><?php esc_html_e( 'Comma-separated topic names to automatically subscribe new visitors to (supports standard & custom topics).', 'videxpulse-push-pwa' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Settings', 'videxpulse-push-pwa' ) ); ?>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;">
					<input type="hidden" name="action" value="vxp_pwa_test_connection" />
					<?php wp_nonce_field( 'vxp_pwa_test_connection_action', 'vxp_pwa_nonce' ); ?>
					<?php submit_button( __( 'Test Connection', 'videxpulse-push-pwa' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<div class="vxp-pwa-card">
				<h2><?php esc_html_e( 'Send Test Broadcast Notification', 'videxpulse-push-pwa' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="vxp_pwa_test_push" />
					<?php wp_nonce_field( 'vxp_pwa_test_push_action', 'vxp_pwa_nonce' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="vxp-test-title"><?php esc_html_e( 'Title', 'videxpulse-push-pwa' ); ?></label></th>
							<td><input id="vxp-test-title" name="test_title" type="text" class="regular-text" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-test-body"><?php esc_html_e( 'Message', 'videxpulse-push-pwa' ); ?></label></th>
							<td><input id="vxp-test-body" name="test_body" type="text" class="regular-text" value="<?php esc_attr_e( 'Test push notification from WordPress!', 'videxpulse-push-pwa' ); ?>" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="vxp-test-url"><?php esc_html_e( 'Click URL', 'videxpulse-push-pwa' ); ?></label></th>
							<td><input id="vxp-test-url" name="test_url" type="url" class="regular-text" value="<?php echo esc_attr( home_url( '/' ) ); ?>" /></td>
						</tr>
					</table>
					<?php submit_button( __( 'Send Test Broadcast', 'videxpulse-push-pwa' ), 'secondary' ); ?>
				</form>
			</div>
		</div>
		<?php
	}
}
