<?php
/**
 * Deleting the plugin removes its settings, statistics table, transients and scheduled task on every site, unless
 * a site chose "Keep settings and statistics".
 *
 * @package MXAST
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function mxast_uninstall_site() : void {
	global $wpdb;
	wp_clear_scheduled_hook( 'mxast_daily' );
	$settings = get_option( 'mxast_settings' );
	if ( is_array( $settings ) && ! empty( $settings['keep_data'] ) ) {
		return;
	}
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mxast_events, {$wpdb->prefix}mxast_daily" ); // phpcs:ignore WordPress.DB -- Own tables.
	delete_option( 'mxast_settings' );
	delete_option( 'mxast_db_version' );
	// With a persistent object cache transients live there (all expire within an hour): the known ones are deleted.
	foreach ( [ 'mxast_rate', 'mxast_products' ] as $mxast_transient ) {
		delete_transient( $mxast_transient );
	}
	// In the database: every transient of this plugin (caches, rate counter, notices).
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_mxast\_%' OR option_name LIKE '\_transient\_timeout\_mxast\_%'" ); // phpcs:ignore WordPress.DB -- Own transients.
}

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $mxast_site ) {
		switch_to_blog( $mxast_site );
		mxast_uninstall_site();
		restore_current_blog();
	}
} else {
	mxast_uninstall_site();
}
