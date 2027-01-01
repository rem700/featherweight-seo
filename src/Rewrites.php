<?php
/**
 * Rebuilds rewrite rules when another SEO plugin is switched on or off.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class Rewrites {

	/** Set when rewrite rules must be rebuilt on the next request. */
	public const FLUSH_OPTION = 'fwseo_flush_rewrites';

	/**
	 * Plugin directories of SEO plugins that replace or disable core sitemaps.
	 */
	public const SEO_PLUGINS = array(
		'wordpress-seo',
		'wordpress-seo-premium',
		'seo-by-rank-math',
		'seo-by-rank-math-pro',
		'all-in-one-seo-pack',
		'all-in-one-seo-pack-pro',
		'wp-seopress',
		'wp-seopress-pro',
		'autodescription',
		'slim-seo',
	);

	public static function is_seo_plugin( string $plugin ): bool {
		return in_array( strtok( str_replace( '\\', '/', $plugin ), '/' ), self::SEO_PLUGINS, true );
	}

	public function register(): void {
		// Another SEO plugin switching on or off changes the sitemap rewrite rules.
		add_action( 'wp_loaded', array( $this, 'maybe_flush' ) );
	}

	/**
	 * Ask for the rewrite rules to be rebuilt on the next request.
	 */
	public function refresh(): void {
		update_option( self::FLUSH_OPTION, '', true );
	}

	/**
	 * Rebuild rewrite rules once the set of active SEO plugins differs from
	 * the one they were last built for. Watching activation hooks was not
	 * enough: after Rank Math was deactivated its "*-sitemap.xml" rules (which
	 * also match wp-sitemap.xml) stayed stored and every core sitemap was a
	 * 404. Comparing on each request also covers WP-CLI, deleted plugin
	 * folders and anything else that skips those hooks. It costs one
	 * autoloaded option read.
	 */
	public function maybe_flush(): void {
		$state = self::seo_plugin_state();
		if ( get_option( self::FLUSH_OPTION, null ) !== $state ) {
			update_option( self::FLUSH_OPTION, $state, true );
			flush_rewrite_rules( false );
		}
	}

	/** Forget our state and let WordPress rebuild the rules without us. */
	public function reset(): void {
		delete_option( self::FLUSH_OPTION );
		delete_option( 'rewrite_rules' ); // We add no rules of our own, so WordPress can rebuild them any time.
	}

	/**
	 * Active SEO plugins as a stable string, e.g. "on|seo-by-rank-math".
	 *
	 * @param string[]|null $active Plugin basenames; read from the database when null.
	 */
	public static function seo_plugin_state( ?array $active = null ): string {
		if ( null === $active ) {
			$active = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
		}
		$found = array();
		foreach ( $active as $plugin ) {
			if ( self::is_seo_plugin( (string) $plugin ) ) {
				$found[] = strtok( str_replace( '\\', '/', (string) $plugin ), '/' );
			}
		}
		$found = array_unique( $found );
		sort( $found );
		return 'on|' . implode( ',', $found );
	}
}
