<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Redirects\Path;

test( 'Redirect path normalisation', function () {
	T::eq( '/old-post', Path::normalize( 'https://example.com/Old-Post/?utm=1#x' ) );
	T::eq( '/old-post', Path::normalize( 'old-post/' ), 'no leading slash' );
	T::eq( '/', Path::normalize( 'https://example.com' ), 'home' );
	T::eq( '/old', Path::normalize( '/blog/old/', '/blog/' ), 'subdirectory stripped' );
	T::eq( '/', Path::normalize( '/blog/', '/blog/' ), 'subdirectory home' );
	T::eq( '/blogger', Path::normalize( '/blogger', '/blog/' ), 'prefix lookalike kept' );
	T::eq( '/привет', Path::normalize( '/%D0%9F%D1%80%D0%B8%D0%B2%D0%B5%D1%82/' ), 'decoded and lowercased' );
} );

test( 'Redirect loop detection', function () {
	T::true( Path::is_loop( '/a', 'https://example.com/a/', 'https://example.com/' ), 'same path' );
	T::true( Path::is_loop( '/a', '/A', 'https://example.com/' ), 'case' );
	T::true( ! Path::is_loop( '/a', '/b', 'https://example.com/' ), 'different path' );
	T::true( ! Path::is_loop( '/a', 'https://other.com/a', 'https://example.com/' ), 'other domain' );
} );

test( 'Redirect codes', function () {
	T::eq( 302, Path::valid_code( 302 ) );
	T::eq( 410, Path::valid_code( 410 ) );
	T::eq( 301, Path::valid_code( 200 ), 'unknown falls back to 301' );
} );
