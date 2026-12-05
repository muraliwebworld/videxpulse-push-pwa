<?php
/**
 * Server-side HTTP client for Videxpulse APIs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VXP_PWA_Api_Client {

	/**
	 * Normalize base URL without trailing slash.
	 */
	public static function base_url(): string {
		$settings = vxp_pwa_get_settings();
		$url      = untrailingslashit( (string) $settings['base_url'] );
		return $url ? $url : 'https://videxpulse.cloud';
	}

	/**
	 * Check whether required Videxpulse credentials are configured.
	 */
	public static function is_configured(): bool {
		$settings = vxp_pwa_get_settings();
		return ! empty( $settings['app_id'] ) && ! empty( $settings['api_key'] ) && ! empty( $settings['secret_key'] );
	}

	/**
	 * Send a POST JSON request with credential headers, preserving method & headers across 301/302/307/308 redirects.
	 *
	 * @param string               $endpoint Target URL.
	 * @param array<string, mixed> $payload  JSON body.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param int                  $timeout  Request timeout in seconds.
	 * @return array|WP_Error
	 */
	private static function post_json( string $endpoint, array $payload, array $settings, int $timeout = 12 ) {
		$args = array(
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'Content-Type'            => 'application/json',
				'x-videxpulse-api-key'    => trim( (string) $settings['api_key'] ),
				'x-videxpulse-secret-key' => trim( (string) $settings['secret_key'] ),
			),
			'body'        => wp_json_encode( $payload ),
		);

		$response = wp_remote_post( $endpoint, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) ) {
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( '' !== $location ) {
				$response = wp_remote_post( $location, $args );
			}
		}

		return $response;
	}

	/**
	 * Mint a short-lived SDK publish token server-side.
	 *
	 * @param string        $platform     Target platform ('web').
	 * @param array<string> $capabilities Allowed capabilities.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function mint_sdk_token( string $platform = 'web', array $capabilities = array( 'register' ) ) {
		$settings = vxp_pwa_get_settings();
		if ( ! self::is_configured() ) {
			return new WP_Error( 'vxp_not_configured', __( 'Videxpulse App ID, API Key, and Secret Key are required.', 'videxpulse-push-pwa' ) );
		}

		$endpoint = sprintf( '%s/api/apps/%s/sdk-token', self::base_url(), rawurlencode( (string) $settings['app_id'] ) );
		$response = self::post_json(
			$endpoint,
			array(
				'platform'     => $platform,
				'capabilities' => array_values( $capabilities ),
			),
			$settings,
			12
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = is_array( $body ) && ! empty( $body['error'] )
				? (string) $body['error']
				: __( 'Unable to connect to Videxpulse API.', 'videxpulse-push-pwa' );
			return new WP_Error( 'vxp_api_error', $msg, array( 'status' => $code ) );
		}

		return $body;
	}

	/**
	 * Send a push notification via Videxpulse REST API.
	 *
	 * @param array<string, mixed> $payload Notification payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function send_notification( array $payload ) {
		$settings = vxp_pwa_get_settings();
		if ( ! self::is_configured() ) {
			return new WP_Error( 'vxp_not_configured', __( 'Videxpulse credentials are not configured.', 'videxpulse-push-pwa' ) );
		}

		$endpoint = sprintf( '%s/api/v1/notifications', self::base_url() );
		$response = self::post_json( $endpoint, $payload, $settings, 15 );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = is_array( $body ) && ! empty( $body['error'] )
				? (string) $body['error']
				: __( 'Failed to queue push notification on Videxpulse.', 'videxpulse-push-pwa' );
			return new WP_Error( 'vxp_push_error', $msg, array( 'status' => $code ) );
		}

		return is_array( $body ) ? $body : array( 'ok' => true );
	}

	/**
	 * Fetch the combined Push + PWA Service Worker script for this app.
	 */
	public static function fetch_service_worker_script(): string {
		$cached = get_transient( 'vxp_pwa_sw_cache' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$settings = vxp_pwa_get_settings();
		if ( ! empty( $settings['app_id'] ) ) {
			$sw_endpoint = sprintf( '%s/api/apps/%s/pwa-sw.js', self::base_url(), rawurlencode( (string) $settings['app_id'] ) );
			$response    = wp_remote_get( $sw_endpoint, array( 'timeout' => 10 ) );
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$script = (string) wp_remote_retrieve_body( $response );
				if ( '' !== trim( $script ) ) {
					set_transient( 'vxp_pwa_sw_cache', $script, 5 * MINUTE_IN_SECONDS );
					return $script;
				}
			}
		}

		// Safe built-in fallback Service Worker for Push + Click handling.
		return "self.addEventListener('push', function(event) {\n"
			. "  var data = {};\n"
			. "  try { data = event.data ? event.data.json() : {}; } catch (e) {}\n"
			. "  event.waitUntil(self.registration.showNotification(data.title || 'Notification', {\n"
			. "    body: data.body || '',\n"
			. "    icon: data.imageUrl || undefined,\n"
			. "    data: data\n"
			. "  }));\n"
			. "});\n"
			. "self.addEventListener('notificationclick', function(event) {\n"
			. "  event.notification.close();\n"
			. "  var targetUrl = (event.notification && event.notification.data && event.notification.data.clickUrl) || '/';\n"
			. "  event.waitUntil(self.clients.openWindow(targetUrl));\n"
			. "});\n";
	}
}
