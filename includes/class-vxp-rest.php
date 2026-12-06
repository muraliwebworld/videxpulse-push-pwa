<?php
/**
 * REST endpoint for minting short-lived Videxpulse SDK publish tokens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VXP_PWA_REST {

	/**
	 * Register WordPress REST API hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register /wp-json/videxpulse/v1/token route.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'videxpulse/v1',
			'/token',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_publish_token' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Mint and return only the short-lived publish token (never expose secret_key).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_publish_token() {
		$settings = vxp_pwa_get_settings();
		if ( empty( $settings['enable_web_push'] ) && empty( $settings['enable_pwa'] ) ) {
			return new WP_Error( 'vxp_disabled', __( 'Web push and PWA are disabled on this site.', 'videxpulse-push-pwa' ), array( 'status' => 403 ) );
		}

		$result = VXP_PWA_Api_Client::mint_sdk_token( 'web', array( 'register', 'topic' ) );
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array( 'status' => 502 )
			);
		}

		$publish_token = isset( $result['publishToken'] )
			? (string) $result['publishToken']
			: ( isset( $result['token'] ) ? (string) $result['token'] : '' );

		return rest_ensure_response(
			array(
				'baseUrl'          => VXP_PWA_Api_Client::base_url(),
				'appId'            => (string) $settings['app_id'],
				'publishToken'     => $publish_token,
				'token'            => $publish_token,
				'expiresInSeconds' => isset( $result['expiresInSeconds'] ) ? (int) $result['expiresInSeconds'] : 7200,
			)
		);
	}
}
