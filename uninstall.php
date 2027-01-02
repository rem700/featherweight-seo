<?php
/**
 * Removes all plugin data when the plugin is deleted from the Plugins screen.
 * On multisite every site of the network is cleaned, not only the current one.
 *
 * @package Calmora\SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the plugin's options, meta, transients, cron and tables from the current site.
 */
function fwseo_uninstall_site(): void {
	global $wpdb;

	foreach ( array( 'fwseo_settings', 'fwseo_noindex_ids', 'fwseo_noindex_terms', 'fwseo_redirects_db', 'fwseo_flush_rewrites', 'fwseo_import_offer', 'fwseo_import_done', 'fwseo_robots_txt', 'fwseo_htaccess_backup', 'fwseo_links_db', 'fwseo_links_state', 'fwseo_indexnow_key', 'fwseo_indexnow_queue', 'fwseo_indexnow_log', 'fwseo_search_accounts', 'fwseo_search_report' ) as $option ) {
		delete_option( $option );
	}
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'fwseo_location'" ) as $location ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The post type is not registered here.
		wp_delete_post( (int) $location, true );
	}
	delete_post_meta_by_key( '_fwseo_page_location' );
	delete_post_meta_by_key( '_fwseo' );
	delete_metadata( 'term', 0, '_fwseo', '', true );
	wp_clear_scheduled_hook( 'fwseo_prune_404' );
	wp_unschedule_hook( 'fwseo_indexnow_send' );
	wp_clear_scheduled_hook( 'fwseo_check_links' );
	wp_clear_scheduled_hook( 'fwseo_search_stats' );

	// Every transient of ours: llms.txt, import progress, link suggestions, 404 log count.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_fwseo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_fwseo\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fwseo_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fwseo_links" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fwseo_404" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $fwseo_site_id ) {
		switch_to_blog( (int) $fwseo_site_id );
		fwseo_uninstall_site();
		restore_current_blog();
	}
} else {
	fwseo_uninstall_site();
}
