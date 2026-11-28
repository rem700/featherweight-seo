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
