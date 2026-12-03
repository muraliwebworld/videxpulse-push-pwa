<?php
/**
 * Fired when the plugin is uninstalled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'vxp_pwa_settings' );
delete_option( 'vxp_pwa_version' );
delete_transient( 'vxp_pwa_sw_cache' );
delete_post_meta_by_key( '_vxp_pwa_send_on_publish' );
delete_post_meta_by_key( '_vxp_pwa_pushed_at' );
