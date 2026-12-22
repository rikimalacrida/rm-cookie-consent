<?php
/**
 * Uninstall: removes every trace of the plugin, only when the site owner asked for it
 * (Advanced tab: "Delete settings, consent log and snapshots when the plugin is deleted").
 *
 * @package RM\CookieConsent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$rm_cc_settings = get_option( 'rm_cc_settings', array() );
if ( empty( $rm_cc_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall cleanup of the plugin's own tables and options.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rm_cc_log" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rm_cc_snapshots" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'rm\\_cc\\_%' OR option_name LIKE '\\_transient\\_rm\\_cc\\_%' OR option_name LIKE '\\_transient\\_timeout\\_rm\\_cc\\_%'" );
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'rm\\_cc\\_%'" );
// phpcs:enable

wp_clear_scheduled_hook( 'rm_cc_purge_log' );
wp_cache_flush();
