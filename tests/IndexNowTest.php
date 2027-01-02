<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\IndexNow\Submission;

test( 'IndexNow request body keeps only own addresses', function () {
	$key  = str_repeat( 'a1', 16 );
	$body = Submission::body( array( 'https://e.com/blog/a/', 'https://e.com/blog/a/', 'https://e.com/other/', 'https://evil.com/' ), $key, 'https://e.com/blog/' );
	T::eq( array( 'host' => 'e.com', 'key' => $key, 'keyLocation' => "https://e.com/blog/$key.txt", 'urlList' => array( 'https://e.com/blog/a/' ) ), $body );
	T::eq( null, Submission::body( array( 'https://evil.com/' ), $key, 'https://e.com/' ) );
	T::eq( $key, Submission::requested_key( "/blog/$key.txt?x", 'https://e.com/blog/' ) );
	T::eq( '', Submission::requested_key( '/robots.txt', 'https://e.com/' ) );
	T::eq( array( true, true, true, false, false ), array_map( array( Submission::class, 'should_retry' ), array( 0, 429, 503, 200, 403 ) ) );
} );
