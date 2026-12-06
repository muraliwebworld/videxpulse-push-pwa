<?php
/**
 * Frontend script enqueuing and root-scoped Service Worker (/videxpulse-push-sw.js).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VXP_PWA_Frontend {

	/**
	 * Register frontend hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_service_worker' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_scripts' ) );
	}

	/**
	 * Add root rewrite rule for /videxpulse-push-sw.js.
	 */
	public static function add_rewrite_rules(): void {
		add_rewrite_rule( '^videxpulse-push-sw\.js$', 'index.php?vxp_pwa_sw=1', 'top' );
	}

	/**
	 * Register custom query var for Service Worker routing.
	 *
	 * @param array<string> $vars Query vars.
	 * @return array<string>
	 */
	public static function register_query_vars( array $vars ): array {
		$vars[] = 'vxp_pwa_sw';
		return $vars;
	}

	/**
	 * Serve /videxpulse-push-sw.js at root scope.
	 */
	public static function maybe_serve_service_worker(): void {
		$is_sw = '1' === (string) get_query_var( 'vxp_pwa_sw' );
		if ( ! $is_sw && isset( $_SERVER['REQUEST_URI'] ) ) {
			$req_path = (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
			$is_sw    = '/videxpulse-push-sw.js' === $req_path;
		}

		if ( ! $is_sw ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: /' );
		header( 'Cache-Control: no-cache, must-revalidate' );

		echo VXP_PWA_Api_Client::fetch_service_worker_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JavaScript Service Worker payload
		exit;
	}

	/**
	 * Enqueue local bundled Videxpulse SDK initializer on frontend pages.
	 */
	public static function enqueue_frontend_scripts(): void {
		$settings = vxp_pwa_get_settings();
		if ( empty( $settings['app_id'] ) ) {
			return;
		}
		if ( empty( $settings['enable_web_push'] ) && empty( $settings['enable_pwa'] ) ) {
			return;
		}

		wp_enqueue_script(
			'vxp-pwa-frontend',
			VXP_PWA_PLUGIN_URL . 'assets/js/frontend-init.js',
			array(),
			VXP_PWA_VERSION,
			true
		);

		$raw_topics     = isset( $settings['default_topics'] ) ? (string) $settings['default_topics'] : '';
		$default_topics = array_values( array_filter( array_map( 'trim', explode( ',', $raw_topics ) ) ) );

		wp_localize_script(
			'vxp-pwa-frontend',
			'vxpPwaConfig',
			array(
				'sdkModuleUrl'  => esc_url_raw( VXP_PWA_PLUGIN_URL . 'assets/js/videxpulse-web-sdk.js?ver=' . VXP_PWA_VERSION ),
				'baseUrl'       => esc_url_raw( VXP_PWA_Api_Client::base_url() ),
				'appId'         => (string) $settings['app_id'],
				'swUrl'         => esc_url_raw( home_url( '/videxpulse-push-sw.js' ) ),
				'tokenUrl'      => esc_url_raw( rest_url( 'videxpulse/v1/token' ) ),
				'userId'        => is_user_logged_in() ? (string) get_current_user_id() : '',
				'defaultTopics' => $default_topics,
			)
		);
	}
}
