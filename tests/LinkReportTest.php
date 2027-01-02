<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\LinkReport\Rules;

test( 'Links are collected as absolute addresses', function () {
	$html = '<a href="/a/?x=1&amp;y=2#top">1</a><a class="b" href=\'../c/\'>2</a><a href="//cdn.com/f">3</a><a href="#x">4</a><a href="mailto:a@b.c">5</a><a href="tel:1">6</a><a href="https://e.com/a/?x=1&y=2">dup</a><a href="d">7</a><!-- wp:navigation-link {"label":"M","url":"https:\/\/e.com\/menu\/"} /-->';
	T::eq(
		array( 'https://e.com/a/?x=1&y=2', 'https://e.com/blog/c/', 'https://cdn.com/f', 'https://e.com/blog/post/d', 'https://e.com/menu/' ),
		Rules::links( $html, 'https://e.com/blog/post/' )
	);
	T::eq( 'https://e.com/?p=2', Rules::absolute( '?p=2', 'https://e.com' ) );
	T::eq( '', Rules::absolute( 'javascript:void(0)', 'https://e.com/' ) );
} );

test( 'Link verdicts', function () {
	T::eq( 'ok', Rules::verdict( 200, 0 ) );
	T::eq( 'broken', Rules::verdict( 404, 1 ) );
	T::eq( 'unknown', Rules::verdict( 0, 1 ), 'first failure may be temporary' );
	T::eq( 'broken', Rules::verdict( 0, 2 ) );
	T::eq( 'broken', Rules::verdict( 503, 3 ) );
	foreach ( array( 401, 403, 429, 999 ) as $status ) {
		T::eq( 'unknown', Rules::verdict( $status, 9 ), (string) $status );
	}
	T::true( Rules::same_site( 'https://www.e.com/x', 'http://e.com/' ) );
} );
