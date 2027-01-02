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

test( 'Focus keywords: the first one is the main one', function () {
	T::eq( array( 'rose care', 'roses' ), Featherweight\SEO\Modules\Import\Sources\MetaSource::keywords( ' rose care, roses,, ' ) );
	T::eq( array(), Featherweight\SEO\Modules\Import\Sources\MetaSource::keywords( '' ) );
} );

test( 'Noindex rules for whole kinds of pages are read', function () {
	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
		}
	}
	$yoast = Featherweight\SEO\Modules\Import\Sources\Yoast::noindex( array( 'noindex-author-wpseo' => true, 'noindex-archive-wpseo' => false, 'noindex-author-noposts-wpseo' => true, 'noindex-post' => false, 'noindex-book' => true, 'noindex-tax-post_tag' => true, 'noindex-ptarchive-book' => true, 'title-book' => 'x' ) );
	T::eq( array( 'noindex_author' => true, 'noindex_date' => false, 'noindex_types' => array( 'book', 'post_tag', 'archive:book' ) ), $yoast );

	$rm = Featherweight\SEO\Modules\Import\Sources\RankMath::noindex( array( 'author_custom_robots' => 'on', 'author_robots' => array( 'noindex' ), 'date_archive_robots' => array( 'index' ), 'noindex_archive_subpages' => 'on', 'pt_book_custom_robots' => 'on', 'pt_book_robots' => array( 'noindex' ), 'pt_post_custom_robots' => 'off', 'pt_post_robots' => array( 'noindex' ), 'tax_post_tag_custom_robots' => 'on', 'tax_post_tag_robots' => array( 'noindex', 'nofollow' ) ) );
	T::eq( array( 'noindex_author' => true, 'noindex_date' => false, 'noindex_paged' => true, 'noindex_types' => array( 'book', 'archive:book', 'post_tag' ) ), $rm );

	$sp = Featherweight\SEO\Modules\Import\Sources\Seopress::noindex( array( 'seopress_titles_archives_date_noindex' => '1', 'seopress_titles_single_titles' => array( 'page' => array( 'title' => 'x' ), 'book' => array( 'noindex' => '1' ) ), 'seopress_titles_tax_titles' => array( 'post_tag' => array( 'noindex' => '1' ) ), 'seopress_titles_archive_titles' => array( 'book' => array( 'noindex' => '1' ) ) ) );
	T::eq( array( 'noindex_author' => false, 'noindex_date' => true, 'noindex_paged' => false, 'noindex_types' => array( 'book', 'post_tag', 'archive:book' ) ), $sp );
	T::eq( array(), Featherweight\SEO\Modules\Import\Sources\Seopress::noindex( array() ) );

	$robots = static fn( bool $default, bool $noindex ): array => array( 'show' => true, 'advanced' => array( 'robotsMeta' => array( 'default' => $default, 'noindex' => $noindex ) ) );
	$ai     = Featherweight\SEO\Modules\Import\Sources\Aioseo::noindex(
		array( 'searchAppearance' => array( 'archives' => array( 'author' => array( 'show' => false ), 'date' => $robots( true, true ) ), 'advanced' => array( 'globalRobotsMeta' => array( 'default' => true, 'noindexPaginated' => true ) ) ) ),
		array( 'searchAppearance' => array( 'postTypes' => array( 'post' => $robots( true, true ), 'book' => $robots( false, true ) ), 'taxonomies' => array( 'post_tag' => array( 'show' => false ) ) ) )
	);
	T::eq( array( 'noindex_author' => true, 'noindex_date' => false, 'noindex_types' => array( 'book', 'post_tag' ) ), $ai );
} );
