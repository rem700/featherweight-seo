<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Links\Keywords;

test( 'Keyword tokens drop short words, stopwords and case', function () {
	T::eq( array( 'garden', 'tomatoes', 'garden' ), Keywords::tokens( 'The Garden: with tomatoes, and a GARDEN' ) );
	T::eq( array( 'томаты' ), Keywords::tokens( 'сад томаты' ), 'unicode, 4+ letters' );
} );

test( 'Keyword extraction weights title words', function () {
	$k = Keywords::extract( 'Growing tomatoes', 'Water the garden daily. The garden needs sun. Garden soil matters. 2026 2026 2026' );
	T::eq( array( 'growing', 'tomatoes', 'garden' ), array_slice( array_keys( $k ), 0, 3 ), 'ties keep title order' );
	T::eq( 3, $k['tomatoes'] );
	T::eq( 3, $k['garden'] );
	T::true( ! isset( $k['2026'] ), 'numbers ignored' );
} );

test( 'Keyword scoring prefers title matches', function () {
	$k = array( 'tomatoes' => 3, 'garden' => 2 );
	$a = Keywords::score( $k, 'Tomatoes in pots' );
	$b = Keywords::score( $k, 'Something else', 'A note about tomatoes' );
	$c = Keywords::score( $k, 'Unrelated' );
	T::eq( 9, $a['score'] );
	T::eq( array( 'tomatoes' ), $a['matched'] );
	T::eq( 3, $b['score'] );
	T::eq( 0, $c['score'] );
} );

test( 'Linked URLs are extracted and normalised', function () {
	$html = '<p><a href="https://Example.com/a/#top">A</a> <a class="x" href=\'http://example.com/b\'>B</a> <a name="n">no href</a></p>';
	T::eq( array( '//example.com/a', '//example.com/b' ), Keywords::linked_urls( $html ) );
	T::eq( '//example.com/a', Keywords::clean_url( 'https://example.com/a/' ) );
} );
