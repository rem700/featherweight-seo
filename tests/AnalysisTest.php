<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Analysis\Analyzer;
use Featherweight\SEO\Modules\Analysis\Keyphrase;

function fwseo_statuses( array $page ): array {
	$checks = Analyzer::check(
		$page + array(
			'keyword'     => '',
			'title'       => '',
			'description' => '',
			'slug'        => '',
			'content'     => '',
			'home_url'    => 'https://example.com/',
		)
	);
	return array_column( $checks, 'status', 'id' );
}

test( 'Keyphrase matches inflected words but not different ones', function () {
	T::true( Keyphrase::in_text( 'személyi edző', 'Keress személyi edzőt Budapesten' ), 'Hungarian accusative' );
	T::true( Keyphrase::in_text( 'букет троянд', 'Замовити букети з троянд' ), 'Ukrainian plural' );
	T::true( ! Keyphrase::in_text( 'personal trainer', 'Personality traits' ), 'different words' );
	T::true( ! Keyphrase::in_text( 'seo', 'Seoul guide' ), 'short words match exactly' );
	T::true( ! Keyphrase::in_text( '2026', '2027' ), 'numbers match exactly' );
	T::true( ! Keyphrase::in_text( '', 'text' ), 'empty phrase' );
	T::eq( 2, Keyphrase::count( 'garden soil', Keyphrase::words( 'Garden soil and garden soils. Soil in a garden.' ) ) );
} );

test( 'Page analysis passes a well written page', function () {
	$filler = str_repeat( 'word ', 180 );
	$s      = fwseo_statuses(
		array(
			'keyword'     => 'garden soil',
			'title'       => 'Garden soil: how to choose the right one',
			'description' => 'Garden soil explained: what it is made of, how to test it at home and which kind suits vegetables, flowers and lawns best.',
			'slug'        => 'garden-soil',
			'content'     => '<!-- wp:paragraph --><p>Garden soil matters. ' . $filler . '</p><!-- /wp:paragraph --><h2>Testing garden soil</h2><p>' . $filler . '<a href="/pots/">Pots</a> <a href="https://other.org/">Source</a></p><img src="a.jpg" alt="Garden soil in a hand">',
		)
	);
	T::eq( array(), array_filter( $s, static fn( $v ) => 'good' !== $v ) );
	T::eq( 14, count( $s ) );
} );

test( 'Page analysis reports problems', function () {
	$s = fwseo_statuses(
		array(
			'keyword' => 'garden soil, compost',
			'title'   => 'Home',
			'slug'    => 'about-us',
			'content' => '<h1>Hi</h1><h4>Sub</h4><p>Short text.</p><img src="a.jpg" alt=""><img src="b.jpg" alt="" role="presentation"><a href="mailto:a@b.c">m</a><a href="#x">x</a>',
		)
	);
	foreach ( array( 'keyword_title', 'keyword_density', 'description_length', 'text_length', 'image_alt' ) as $id ) {
		T::eq( 'bad', $s[ $id ], $id );
	}
	foreach ( array( 'keyword_slug', 'keyword_extra_1', 'title_length', 'h1', 'heading_order', 'links_internal', 'links_external' ) as $id ) {
		T::eq( 'warn', $s[ $id ], $id );
	}
} );

test( 'Page analysis edge cases', function () {
	T::true( ! isset( fwseo_statuses( array( 'keyword' => 'букет', 'slug' => 'buket' ) )['keyword_slug'] ), 'transliterated slug is not judged' );
	T::eq( 'good', fwseo_statuses( array( 'keyword' => 'személyi edző', 'slug' => 'szemelyi-edzo' ) )['keyword_slug'], 'accents in slug' );
	T::eq( 'warn', fwseo_statuses( array() )['keyword'], 'no keyword, no content' );
	T::eq( 'bad', fwseo_statuses( array( 'keyword' => 'soil', 'content' => str_repeat( 'soil word ', 20 ) ) )['keyword_density'], 'stuffing' );
	T::eq( 'good', fwseo_statuses( array( 'content' => '<a href="https://www.example.com/a">a</a>' ) )['links_internal'], 'www is the same site' );
} );
