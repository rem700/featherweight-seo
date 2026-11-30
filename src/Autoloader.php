<?php
/**
 * PSR-4 autoloader for the plugin namespace.
 *
 * Classes are loaded only when first used, so a disabled module never
 * touches the filesystem.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	public const PREFIX = 'Featherweight\\SEO\\';

	private static string $base_dir = '';

	public static function register( string $base_dir ): void {
		self::$base_dir = rtrim( $base_dir, '/' ) . '/';
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$file     = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
}
