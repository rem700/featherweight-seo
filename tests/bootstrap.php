<?php
/**
 * Minimal test bootstrap: just enough WordPress stand-ins to exercise the
 * pure parts of the plugin without a WordPress install.
 *
 * @package Featherweight\SEO
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'FWSEO_DIR', dirname( __DIR__ ) . '/' );

require __DIR__ . '/helpers.php';
require FWSEO_DIR . 'src/Autoloader.php';
\Featherweight\SEO\Autoloader::register( FWSEO_DIR . 'src/' );

function __( $text, $domain = 'default' ) {
	return $text;
}
function do_action( $hook, ...$args ) {
}
function get_option( $name, $fallback = false ) {
	return $GLOBALS['fwseo_test_options'][ $name ] ?? $fallback;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['fwseo_test_options'][ $name ] = $value;
	$GLOBALS['fwseo_test_option_writes']    = ( $GLOBALS['fwseo_test_option_writes'] ?? 0 ) + 1;
	return true;
}
function get_transient( $name ) {
	return $GLOBALS['fwseo_test_transients'][ $name ] ?? false;
}
function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['fwseo_test_transients'][ $name ] = $value;
	return true;
}
function delete_transient( $name ) {
	unset( $GLOBALS['fwseo_test_transients'][ $name ] );
	return true;
}
function current_time( $type, $gmt = false ) {
	return '2026-11-30 10:00:00';
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function wp_json_encode( $data, $flags = 0, $depth = 512 ) {
	return json_encode( $data, $flags, $depth );
}
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	return trim( strip_tags( $text ) );
}
function remove_accents( $text ) {
	return strtr( $text, array( 'é' => 'e', 'á' => 'a', 'ő' => 'o', 'ö' => 'o', 'ü' => 'u' ) );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $text ) {
	return esc_attr( $text );
}
function esc_attr__( $text, $domain = 'default' ) {
	return esc_attr( $text );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $url ) {
	return (string) $url;
}

/** Parent for database fakes, so they can be injected where wpdb is expected. */
class wpdb {
	public $prefix = 'wp_';
}
