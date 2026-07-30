<?php
/**
 * Remove Divi Insta Module for Graph API data when the plugin is deleted.
 *
 * @package KODiviInstaModuleForGraphAPI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ko_divi_insta_graph_settings' );
delete_option( 'ko_divi_insta_graph_health' );
wp_clear_scheduled_hook( 'ko_divi_insta_graph_daily_health_check' );

global $wpdb;

$transient_like         = $wpdb->esc_like( '_transient_ko_divi_insta_graph_' ) . '%';
$transient_timeout_like = $wpdb->esc_like( '_transient_timeout_ko_divi_insta_graph_' ) . '%';

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$transient_like,
		$transient_timeout_like
	)
);
