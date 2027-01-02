<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\ServerFiles\Files;
use Featherweight\SEO\Options;

/** Change settings for one callback. */
function fwseo_with_options( array $values, callable $fn ): void {
	$options = fwseo_service( Options::class );
	$old     = get_option( Options::OPTION );
	update_option( Options::OPTION, array_merge( $options->all(), $values ) );
	$options->flush_cache();
	try {
		$fn();
	} finally {
		false === $old ? delete_option( Options::OPTION ) : update_option( Options::OPTION, $old );
		$options->flush_cache();
	}
}

test( 'Sections hidden by a rule are noindex and leave the sitemap', function () {
	$tag = wp_insert_term( 'Tag ' . wp_rand(), 'post_tag' )['term_id'];
	wp_set_post_terms( fwseo_post(), array( $tag ), 'post_tag' );
	T::true( ! str_contains( fwseo_head( get_term_link( $tag ) ), 'noindex' ), 'indexed by default' );
	fwseo_with_options(
		array( 'noindex_types' => array( 'post_tag' ) ),
		function () use ( $tag ) {
			T::true( str_contains( fwseo_head( get_term_link( $tag ) ), 'noindex' ), 'noindex' );
			T::true( ! isset( apply_filters( 'wp_sitemaps_taxonomies', array( 'post_tag' => 1, 'category' => 1 ) )['post_tag'] ), 'sitemap' );
		}
	);
} );

test( 'Custom robots.txt keeps the sitemap lines', function () {
	update_option( Files::ROBOTS_OPTION, "User-agent: *\nDisallow: /private/" );
	$robots = apply_filters( 'robots_txt', "User-agent: *\nDisallow: /wp-admin/\n", true );
	delete_option( Files::ROBOTS_OPTION );
	T::true( str_starts_with( $robots, "User-agent: *\nDisallow: /private/" ) && ! str_contains( $robots, 'wp-admin' ), 'custom rules' );
	T::true( str_contains( $robots, 'image-sitemap.xml' ), 'sitemap line' );
} );

test( '.htaccess is restored when the site breaks', function () {
	$path     = Files::path( '.htaccess' );
	$original = is_file( $path ) ? file_get_contents( $path ) : null;
	file_put_contents( $path, "# old\n" );
	$http = static function () use ( $path ) {
		$bad = str_contains( (string) file_get_contents( $path ), 'Broken' );
		return array( 'headers' => array(), 'body' => '', 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $bad ? 500 : 200, 'message' => '' ) );
	};
	add_filter( 'pre_http_request', $http );
	T::eq( 'reverted', Files::save_htaccess( 'Broken rule' ) );
	T::eq( "# old\n", file_get_contents( $path ), 'old file is back' );
	T::eq( 'saved', Files::save_htaccess( "# new\r\n<IfModule x>\r\n</IfModule>" ) );
	T::eq( "# new\n<IfModule x>\n</IfModule>\n", file_get_contents( $path ) );
	T::eq( "# old\n", Files::backup()['text'] ?? '' );
	T::eq( 'unchanged', Files::save_htaccess( "# new\n<IfModule x>\n</IfModule>" ) );
	remove_filter( 'pre_http_request', $http );

	$down = static fn () => new WP_Error( 'down' );
	add_filter( 'pre_http_request', $down );
	T::eq( 'unchecked', Files::save_htaccess( '# other' ) );
	remove_filter( 'pre_http_request', $down );
	T::true( str_starts_with( (string) file_get_contents( $path ), '# new' ), 'not written when it cannot be checked' );
	null === $original ? unlink( $path ) : file_put_contents( $path, $original );
	delete_option( Files::BACKUP_OPTION );
} );
