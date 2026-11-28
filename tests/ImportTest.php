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
