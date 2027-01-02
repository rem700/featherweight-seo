<?php
/**
 * The plugin a site moves away from: is it active, and may we switch it off?
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import;

use Calmora\SEO\Modules\Import\Sources\Source;

defined( 'ABSPATH' ) || exit;

final class OldPlugin {

	/**
	 * Active plugin files of the source and its add-ons on this site. Plugins
	 * activated for a whole network are left out: other sites may need them.
	 *
	 * @return string[]
	 */
	public static function active_files( Source $source ): array {
		return self::match( (array) get_option( 'active_plugins', array() ), $source->folders() );
	}

	public static function network_active( Source $source ): bool {
		return is_multisite() && array() !== self::match( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ), $source->folders() );
	}

	/**
	 * @param array<mixed> $files   Plugin files such as "wordpress-seo/wp-seo.php".
	 * @param string[]     $folders
	 * @return string[]
	 */
	public static function match( array $files, array $folders ): array {
		$found = array();
		foreach ( $files as $file ) {
			if ( in_array( strtok( str_replace( '\\', '/', (string) $file ), '/' ), $folders, true ) ) {
				$found[] = (string) $file;
			}
		}
		return $found;
	}

	/** Active plugins first, otherwise in the given order. */
	public static function compare( Source $a, Source $b ): int {
		return (int) ( array() !== self::active_files( $b ) ) <=> (int) ( array() !== self::active_files( $a ) );
	}

	/**
	 * Deactivate the plugin with its add-ons. Nothing is deleted.
	 *
	 * @return bool False when it was not active here or is still active.
	 */
	public static function deactivate( Source $source ): bool {
		$files = self::active_files( $source );
		if ( ! $files ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		deactivate_plugins( $files, false, false );
		return array() === self::active_files( $source );
	}
}
