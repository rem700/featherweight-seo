<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Import\Importer;
use Featherweight\SEO\Modules\Import\Variables;

test( 'Variables from other plugins become ours', function () {
	T::eq( '%title% %sep% %sitename%', Variables::convert( '%%title%% %%sep%% %%sitename%%', 'yoast' ) );
	T::eq( '%title% %tagline%', Variables::convert( '%%title%% %%primary_category%% %%sitedesc%%', 'yoast' ), 'unknown dropped' );
	T::eq( '%title% | %sitename%', Variables::convert( '%title% | %sitename%', 'rankmath' ) );
	T::eq( '%searchphrase%', Variables::convert( '%search_query%', 'rankmath' ) );
	T::eq( '%title% %sep% %sitename%', Variables::convert( '#post_title #separator_sa #site_title', 'aioseo' ) );
	T::eq( 'Buy %title% now', Variables::convert( 'Buy %%post_title%% now', 'seopress' ) );
	T::eq( 'Plain text', Variables::convert( 'Plain text', 'yoast' ) );
	T::eq( '', Variables::convert( '', 'yoast' ) );
} );

test( 'Import merge keeps existing values unless overwriting', function () {
	$existing = array( 'title' => 'Mine', 'description' => '', 'canonical' => '', 'noindex' => false, 'nofollow' => false );
	$incoming = array( 'title' => 'Theirs', 'description' => 'Desc', 'canonical' => '', 'noindex' => true, 'nofollow' => false );

	list( $merged, $changed ) = Importer::merge( $existing, $incoming, false );
	T::eq( 'Mine', $merged['title'], 'kept' );
	T::eq( 'Desc', $merged['description'] );
	T::eq( true, $merged['noindex'] );
	T::eq( array( 'description', 'noindex' ), $changed );

	list( $merged, $changed ) = Importer::merge( $existing, $incoming, true );
	T::eq( 'Theirs', $merged['title'], 'overwritten' );
	T::eq( array( 'title', 'description', 'noindex' ), $changed );

	list( , $changed ) = Importer::merge( $merged, $incoming, false );
	T::eq( array(), $changed, 'second run changes nothing' );
} );

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $fallback = false ) {
		return $GLOBALS['fwseo_test_options'][ $name ] ?? $fallback;
	}
}

test( 'Yoast term data is read from wpseo_taxonomy_meta', function () {
	$GLOBALS['fwseo_test_options']['wpseo_taxonomy_meta'] = array(
		'category' => array(
			12 => array( 'wpseo_title' => '%%term_title%% %%sep%% %%sitename%%', 'wpseo_desc' => 'Roses', 'wpseo_noindex' => 'noindex' ),
			3  => array( 'wpseo_desc' => 'Tulips', 'wpseo_noindex' => 'default' ),
		),
		'post_tag' => array( 7 => array( 'wpseo_canonical' => 'https://example.com/x/' ) ),
	);
	$yoast = new \Featherweight\SEO\Modules\Import\Sources\Yoast();
	T::eq( array( 3, 7, 12 ), $yoast->term_ids( 0, 10 ), 'sorted across taxonomies' );
	T::eq( array( 12 ), $yoast->term_ids( 7, 10 ), 'after' );
	T::eq( array( 3 ), $yoast->term_ids( 0, 1 ), 'limit' );
	$terms = $yoast->terms( array( 3, 12 ) );
	T::eq( '%title% %sep% %sitename%', $terms[12]['title'] );
	T::eq( true, $terms[12]['noindex'] );
	T::eq( false, $terms[3]['noindex'], 'default is not noindex' );
	T::eq( 'Tulips', $terms[3]['description'] );
} );
