<?php
/**
 * Removes all plugin data when the plugin is deleted from the Plugins screen.
 *
 * @package Featherweight\SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'fwseo_settings' );
delete_option( 'fwseo_noindex_ids' );
delete_transient( 'fwseo_llms_txt' );
delete_post_meta_by_key( '_fwseo' );
delete_option( 'fwseo_noindex_terms' );
delete_metadata( 'term', 0, '_fwseo', '', true );
delete_option( 'fwseo_redirects_db' );
delete_option( 'fwseo_flush_rewrites' );
wp_clear_scheduled_hook( 'fwseo_prune_404' );

global $wpdb;
// Per-user import progress (fwseo_import_job_<user id>).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_fwseo\\_import\\_job\\_%' OR option_name LIKE '\\_transient\\_timeout\\_fwseo\\_import\\_job\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fwseo_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fwseo_404" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
