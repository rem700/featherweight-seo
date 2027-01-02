<?php
/**
 * Runs the integration tests inside a real WordPress with its database.
 *
 * Usage: WP_ROOT=/path/to/wordpress php tests/integration/run.php
 * The plugin must be in wp-content/plugins/featherweight-seo. Use a
 * throwaway site: the tests create content and change settings.
 *
 * @package Featherweight\SEO
 */

$root = rtrim( (string) getenv( 'WP_ROOT' ), '/' );
if ( '' === $root || ! is_file( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Set WP_ROOT to a WordPress install.\n" );
	exit( 2 );
}
$_SERVER += array(
	'HTTP_HOST'       => 'example.org',
	'REQUEST_METHOD'  => 'GET',
	'REQUEST_URI'     => '/',
	'SERVER_PROTOCOL' => 'HTTP/1.1',
);

require dirname( __DIR__ ) . '/helpers.php';

// Any notice, warning or deprecation is a failure, wherever it happens.
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
set_error_handler(
	static function ( int $level, string $message, string $file, int $line ): bool {
		if ( str_contains( $file, 'featherweight-seo' ) || str_contains( $message, 'featherweight' ) ) {
			T::$failed[] = T::$current . ": $message @ $file:$line";
		}
		return false;
	}
);

$plugin = 'featherweight-seo/featherweight-seo.php';
if ( ! is_plugin_active( $plugin ) ) {
	$result = activate_plugin( $plugin );
	if ( is_wp_error( $result ) ) {
		fwrite( STDERR, $result->get_error_message() . "\n" );
		exit( 2 );
	}
	// Start again so that the plugin loads before "init", as on a real site.
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ), $status );
	exit( $status );
}

/** @template T of object @param class-string<T> $id @return T */
function fwseo_service( string $id ): object {
	return \Featherweight\SEO\Plugin::instance()->container()->get( $id );
}

/** Load a front-end page into the main query and return what wp_head prints. */
function fwseo_head( string $url ): string {
	$_SERVER['REQUEST_URI'] = (string) preg_replace( '#^https?://[^/]+#', '', $url );
	$_GET                   = array();
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $_GET );
	$GLOBALS['wp_query']     = new WP_Query();
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['wp']           = new WP();
	$GLOBALS['wp']->parse_request();
	$GLOBALS['wp']->query_posts();
	$GLOBALS['wp']->handle_404();
	$GLOBALS['wp']->register_globals();
	\Featherweight\SEO\Plugin::instance()->container()->forget( \Featherweight\SEO\Support\Context::class );
	ob_start();
	wp_head();
	return '<title>' . wp_get_document_title() . '</title>' . ob_get_clean();
}

function fwseo_graph( string $html ): array {
	preg_match( '#class="fwseo-schema">(.*?)</script>#s', $html, $m );
	return json_decode( $m[1] ?? '{}', true )['@graph'] ?? array();
}

function fwseo_post( array $args = array() ): int {
	return (int) wp_insert_post(
		array_merge(
			array(
				'post_title'   => 'Rose care ' . wp_generate_password( 6, false ),
				'post_content' => 'How to water roses.',
				'post_status'  => 'publish',
			),
			$args
		)
	);
}

wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) )[0] );
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
create_initial_taxonomies(); // Adds the category and tag rules for the new structure.
flush_rewrite_rules( false );

foreach ( glob( __DIR__ . '/*Test.php' ) as $file ) {
	require $file;
}
T::finish();
