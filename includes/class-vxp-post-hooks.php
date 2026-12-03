<?php
/**
 * Automatic and per-post push notifications on WordPress post publish.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VXP_PWA_Post_Hooks {

	/**
	 * Register post publish & metabox hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition_post_status' ), 10, 3 );
	}

	/**
	 * Add Videxpulse Push metabox on enabled post types.
	 */
	public static function register_meta_box(): void {
		$settings   = vxp_pwa_get_settings();
		$post_types = (array) $settings['post_types'];
		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'vxp-pwa-post-metabox',
				__( 'Videxpulse Push Notification', 'videxpulse-push-pwa' ),
				array( __CLASS__, 'render_meta_box' ),
				(string) $post_type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render metabox checkbox with nonce.
	 */
	public static function render_meta_box( WP_Post $post ): void {
		$settings = vxp_pwa_get_settings();
		$saved    = get_post_meta( $post->ID, '_vxp_pwa_send_on_publish', true );
		$checked  = '' !== $saved ? ( '1' === (string) $saved ) : ! empty( $settings['auto_push_on_publish'] );

		wp_nonce_field( 'vxp_pwa_post_meta_action', 'vxp_pwa_post_meta_nonce' );
		?>
		<label>
			<input type="checkbox" name="vxp_pwa_send_on_publish" value="1" <?php checked( $checked ); ?> />
			<?php esc_html_e( 'Send push notification when published', 'videxpulse-push-pwa' ); ?>
		</label>
		<?php
		$pushed_at = get_post_meta( $post->ID, '_vxp_pwa_pushed_at', true );
		if ( $pushed_at ) {
			echo '<p class="description" style="margin-top:6px;">' . esc_html(
				sprintf(
					/* translators: %s: timestamp */
					__( 'Last pushed: %s', 'videxpulse-push-pwa' ),
					(string) $pushed_at
				)
			) . '</p>';
		}
	}

	/**
	 * Persist metabox preference securely.
	 */
	public static function save_meta_box( int $post_id ): void {
		if ( ! isset( $_POST['vxp_pwa_post_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vxp_pwa_post_meta_nonce'] ) ), 'vxp_pwa_post_meta_action' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$send = isset( $_POST['vxp_pwa_send_on_publish'] ) ? '1' : '0';
		update_post_meta( $post_id, '_vxp_pwa_send_on_publish', $send );
	}

	/**
	 * Trigger broadcast notification when post transitions to 'publish' for the first time.
	 */
	public static function on_transition_post_status( string $new_status, string $old_status, WP_Post $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		if ( ! VXP_PWA_Api_Client::is_configured() ) {
			return;
		}

		$settings   = vxp_pwa_get_settings();
		$post_types = (array) $settings['post_types'];
		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		$meta_pref = get_post_meta( $post->ID, '_vxp_pwa_send_on_publish', true );
		$should    = '' !== $meta_pref ? ( '1' === (string) $meta_pref ) : ! empty( $settings['auto_push_on_publish'] );
		if ( ! $should ) {
			return;
		}

		$site_name  = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$post_title = wp_strip_all_tags( get_the_title( $post->ID ) );
		$excerpt    = has_excerpt( $post->ID )
			? wp_strip_all_tags( get_the_excerpt( $post->ID ) )
			: wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 24, '...' );

		$replacements = array(
			'{post_title}'   => $post_title,
			'{post_excerpt}' => $excerpt ? $excerpt : $post_title,
			'{site_name}'    => $site_name,
		);

		$title = strtr( (string) $settings['title_template'], $replacements );
		$body  = strtr( (string) $settings['body_template'], $replacements );

		$payload = array(
			'audienceType' => 'broadcast',
			'title'        => mb_substr( trim( $title ) ? trim( $title ) : $post_title, 0, 140 ),
			'body'         => mb_substr( trim( $body ) ? trim( $body ) : $post_title, 0, 240 ),
			'clickUrl'     => get_permalink( $post->ID ),
		);

		$thumb = get_the_post_thumbnail_url( $post->ID, 'large' );
		if ( $thumb ) {
			$payload['imageUrl'] = esc_url_raw( (string) $thumb );
		}

		$res = VXP_PWA_Api_Client::send_notification( $payload );
		if ( ! is_wp_error( $res ) ) {
			update_post_meta( $post->ID, '_vxp_pwa_pushed_at', current_time( 'mysql' ) );
		}
	}
}
