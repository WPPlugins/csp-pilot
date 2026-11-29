<?php
/**
 * Removes all plugin data: table, options (also the scan result, the network defaults), transients, cron job.
 *
 * @package CspPilot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the data of the current site.
 *
 * @return void
 */
function cspp_uninstall_site() {
	global $wpdb;

	// Table name comes from the prefix, not from user input.
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'cspp_reports' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared

	delete_option( 'cspp_settings' );
	delete_option( 'cspp_db_version' );
	delete_option( 'cspp_selftest' );
	delete_option( 'cspp_scan' );
	delete_option( 'cspp_cap_hit' );

	// Rate-limit counters and other short-lived values.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			'DELETE FROM ' . $wpdb->options . ' WHERE option_name LIKE %s OR option_name LIKE %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->esc_like( '_transient_cspp_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_cspp_' ) . '%'
		)
	);

	wp_clear_scheduled_hook( 'cspp_daily_cleanup' );
}

if ( is_multisite() ) {
	delete_site_option( 'cspp_network_defaults' );
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $cspp_site_id ) {
		switch_to_blog( (int) $cspp_site_id );
		cspp_uninstall_site();
		restore_current_blog();
	}
} else {
	cspp_uninstall_site();
}
