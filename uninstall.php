<?php
/**
 * Uninstall script — removes all plugin data when the plugin is deleted.
 *
 * @package Supple_Spam_Shield_CF7
 * @since   1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sscf7_options' );
delete_option( 'sscf7_spam_log' );

// Also clean up legacy cf7as_ options in case migration didn't run.
delete_option( 'cf7as_options' );
delete_option( 'cf7as_spam_log' );

// Clean up rate-limiting transients.
global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall cleanup.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		'%sscf7_rate_%',
		'%_transient_sscf7_rate_%',
		'%cf7as_rate_%',
		'%_transient_cf7as_rate_%'
	)
);
