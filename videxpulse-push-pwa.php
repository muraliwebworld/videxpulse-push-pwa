<?php
/**
 * Plugin Name:       Videxpulse Push & PWA
 * Plugin URI:        https://videxpulse.cloud/docs
 * Description:       Add web push notifications and Progressive Web App features to your WordPress site using Videxpulse.
 * Version:           1.0.4
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Muralidharan Ramasamy
 * Author URI:        https://videxpulse.cloud
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       videxpulse-push-pwa
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VXP_PWA_VERSION', '1.0.4' );
define( 'VXP_PWA_PLUGIN_FILE', __FILE__ );
define( 'VXP_PWA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VXP_PWA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'VXP_PWA_OPTION_KEY', 'vxp_pwa_settings' );

require_once VXP_PWA_PLUGIN_DIR . 'includes/class-vxp-api-client.php';
require_once VXP_PWA_PLUGIN_DIR . 'includes/class-vxp-rest.php';
require_once VXP_PWA_PLUGIN_DIR . 'includes/class-vxp-settings.php';
require_once VXP_PWA_PLUGIN_DIR . 'includes/class-vxp-frontend.php';
require_once VXP_PWA_PLUGIN_DIR . 'includes/class-vxp-post-hooks.php';

/**
 * Return merged plugin settings with safe defaults.
 *
 * @return array<string, mixed>
 */
function vxp_pwa_get_settings(): array {
	$defaults = array(
		'base_url'             => 'https://videxpulse.cloud',
		'app_id'               => '',
		'api_key'              => '',
		'secret_key'           => '',
		'enable_web_push'      => 1,
		'enable_pwa'           => 1,
		'auto_push_on_publish' => 1,
		'post_types'           => array( 'post' ),
		'title_template'       => '{post_title}',
		'body_template'        => '{post_excerpt}',
		'default_topics'       => '',
	);

	$saved = get_option( VXP_PWA_OPTION_KEY, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	return wp_parse_args( $saved, $defaults );
}

/**
 * Plugin activation: register service worker rewrite rule and flush permalinks.
 */
function vxp_pwa_activate(): void {
	VXP_PWA_Frontend::add_rewrite_rules();
	flush_rewrite_rules();
	update_option( 'vxp_pwa_version', VXP_PWA_VERSION );
}
register_activation_hook( __FILE__, 'vxp_pwa_activate' );

/**
 * Plugin deactivation: flush rewrite rules cleanly.
 */
function vxp_pwa_deactivate(): void {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'vxp_pwa_deactivate' );

/**
 * Initialize plugin modules.
 */
function vxp_pwa_init(): void {
	load_plugin_textdomain( 'videxpulse-push-pwa', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	VXP_PWA_REST::init();
	VXP_PWA_Frontend::init();
	VXP_PWA_Post_Hooks::init();

	if ( is_admin() ) {
		VXP_PWA_Settings::init();
	}
}
add_action( 'plugins_loaded', 'vxp_pwa_init' );
