<?php
/**
 * Minimal test bootstrap: just enough WordPress stand-ins to exercise the
 * pure parts of the plugin without a WordPress install.
 *
 * @package Featherweight\SEO
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'FWSEO_DIR', dirname( __DIR__ ) . '/' );

require FWSEO_DIR . 'src/Autoloader.php';
\Featherweight\SEO\Autoloader::register( FWSEO_DIR . 'src/' );

function __( $text, $domain = 'default' ) {
	return $text;
}
function do_action( $hook, ...$args ) {
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $url ) {
	return (string) $url;
}

/** Tiny assertion helpers. */
final class T {
	public static $passed = 0;
	public static $failed = array();
	public static $current = '';

	public static function eq( $expected, $actual, string $msg = '' ): void {
		if ( $expected === $actual ) {
			self::$passed++;
			return;
		}
		self::$failed[] = sprintf(
			"%s%s\n    expected: %s\n    actual:   %s",
			self::$current,
			$msg ? " ($msg)" : '',
			var_export( $expected, true ),
			var_export( $actual, true )
		);
	}

	public static function true( $cond, string $msg = '' ): void {
		self::eq( true, (bool) $cond, $msg );
	}
}

function test( string $name, callable $fn ): void {
	T::$current = $name;
	try {
		$fn();
	} catch ( \Throwable $e ) {
		T::$failed[] = $name . ': ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
	}
}
