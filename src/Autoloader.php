<?php
/**
 * PSR-4 autoloader for the plugin namespace.
 *
 * Classes are loaded only when first used, so a disabled module never
 * touches the filesystem.
 *
 * @package Featherweight\SEO
 */

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	const PREFIX = 'Featherweight\\SEO\\';

	/** @var string */
	private static $base_dir = '';

	public static function register( string $base_dir ): void {
		self::$base_dir = rtrim( $base_dir, '/' ) . '/';
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class ): void {
		if ( 0 !== strpos( $class, self::PREFIX ) ) {
			return;
		}
		$relative = substr( $class, strlen( self::PREFIX ) );
		$file     = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
}
