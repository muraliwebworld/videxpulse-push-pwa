<?php
/**
 * Automatic and per-post push notifications on WordPress post publish.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VXP_PWA_Post_Hooks {

	/**
	 * Track posts already pushed in the current PHP request to prevent duplicates.
	 *
	 * @var array<int, bool>
	 */
	private static array $sent_in_request = array();

	/**
	 * Register post publish & metabox hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 20, 2 );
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
		$settings     = vxp_pwa_get_settings();
		$is_published = ( 'publish' === $post->post_status );
		$saved        = get_post_meta( $post->ID, '_vxp_pwa_send_on_publish', true );

		if ( $is_published ) {
			$checked = ( '1' === (string) $saved );
		} else {
			$checked = '' !== $saved ? ( '1' === (string) $saved ) : ! empty( $settings['auto_push_on_publish'] );
		}

		$saved_topic  = (string) get_post_meta( $post->ID, '_vxp_pwa_post_topic', true );

		wp_nonce_field( 'vxp_pwa_post_meta_action', 'vxp_pwa_post_meta_nonce' );
		?>
		<label>
			<input type="checkbox" name="vxp_pwa_send_on_publish" value="1" <?php checked( $checked ); ?> />
			<?php esc_html_e( 'Send push notification when published', 'videxpulse-push-pwa' ); ?>
		</label>
		<p class="description" style="margin-top:6px;">
			<?php esc_html_e( 'Enabled by default for new posts and automatically unchecked after publish. Check this box before clicking Update to notify subscribers about post updates.', 'videxpulse-push-pwa' ); ?>
		</p>
		<p style="margin-top:8px;">
			<label for="vxp-pwa-post-topic" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Target Topic (Optional)', 'videxpulse-push-pwa' ); ?></label>
			<input id="vxp-pwa-post-topic" type="text" name="vxp_pwa_post_topic" class="widefat" value="<?php echo esc_attr( $saved_topic ); ?>" placeholder="announcements" />
			<span class="description"><?php esc_html_e( 'Leave blank to broadcast to all subscribers, or enter a topic name.', 'videxpulse-push-pwa' ); ?></span>
		</p>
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
	 * Persist metabox preference and send update notifications when checked on published posts.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save_meta_box( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['vxp_pwa_post_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vxp_pwa_post_meta_nonce'] ) ), 'vxp_pwa_post_meta_action' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$send_checked = isset( $_POST['vxp_pwa_send_on_publish'] );
		$post_topic   = isset( $_POST['vxp_pwa_post_topic'] ) ? sanitize_text_field( trim( wp_unslash( $_POST['vxp_pwa_post_topic'] ) ) ) : '';
		update_post_meta( $post_id, '_vxp_pwa_post_topic', $post_topic );

		if ( 'publish' === $post->post_status ) {
			if ( $send_checked && empty( self::$sent_in_request[ $post_id ] ) ) {
				self::dispatch_post_push( $post );
			}
			// Always reset to unchecked once published/updated so future edits require opt-in.
			update_post_meta( $post_id, '_vxp_pwa_send_on_publish', '0' );
			return;
		}

		update_post_meta( $post_id, '_vxp_pwa_send_on_publish', $send_checked ? '1' : '0' );
	}

	/**
	 * Trigger broadcast notification when a post transitions to 'publish' for the first time.
	 */
	public static function on_transition_post_status( string $new_status, string $old_status, WP_Post $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		if ( ! empty( self::$sent_in_request[ $post->ID ] ) ) {
			return;
		}

		$settings   = vxp_pwa_get_settings();
		$post_types = (array) $settings['post_types'];
		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		if ( isset( $_POST['vxp_pwa_post_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vxp_pwa_post_meta_nonce'] ) ), 'vxp_pwa_post_meta_action' ) ) {
			$should = isset( $_POST['vxp_pwa_send_on_publish'] );
		} else {
			$meta_pref = get_post_meta( $post->ID, '_vxp_pwa_send_on_publish', true );
			$should    = '' !== $meta_pref ? ( '1' === (string) $meta_pref ) : ! empty( $settings['auto_push_on_publish'] );
		}

		if ( $should ) {
			self::dispatch_post_push( $post );
		}

		// Reset checkbox state after publishing so subsequent edits start unchecked.
		update_post_meta( $post->ID, '_vxp_pwa_send_on_publish', '0' );
	}

	/**
	 * Build and send the push notification payload for a published or updated post.
	 */
	private static function dispatch_post_push( WP_Post $post ): void {
		if ( ! VXP_PWA_Api_Client::is_configured() ) {
			return;
		}

		$settings   = vxp_pwa_get_settings();
		$post_types = (array) $settings['post_types'];
		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		self::$sent_in_request[ $post->ID ] = true;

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

		$post_topic = trim( (string) get_post_meta( $post->ID, '_vxp_pwa_post_topic', true ) );
		$payload    = array(
			'audienceType'  => '' !== $post_topic ? 'topic' : 'broadcast',
			'audienceValue' => '' !== $post_topic ? $post_topic : '',
			'title'         => mb_substr( trim( $title ) ? trim( $title ) : $post_title, 0, 140 ),
			'body'          => mb_substr( trim( $body ) ? trim( $body ) : $post_title, 0, 240 ),
			'clickUrl'      => get_permalink( $post->ID ),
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
