<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Import\Importer;
use Featherweight\SEO\Modules\Languages\Alternates;
use Featherweight\SEO\Modules\Meta\MetaModule;
use Featherweight\SEO\Modules\Sitemap\SitemapModule;

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}

test( 'hreflang cleanup drops noindex URLs and adds x-default', function () {
	$in = array(
		'hu' => 'https://example.hu/',
		'ru' => 'https://example.hu/ru/',
	);
	T::eq( array( 'hu' => 'https://example.hu/', 'ru' => 'https://example.hu/ru/', 'x-default' => 'https://example.hu/' ), Alternates::hreflangs( $in, array(), 'https://example.hu' ) );
	T::eq( array(), Alternates::hreflangs( $in, array( 'http://example.hu/ru' ), '' ), 'one language left: print nothing' );
	T::eq( $in, Alternates::hreflangs( $in, array(), '' ), 'no x-default given' );
	T::eq( $in, Alternates::hreflangs( $in, array(), 'https://other.example/' ), 'x-default must be one of the alternates' );
	$with = $in + array( 'x-default' => 'https://example.hu/ru/' );
	T::eq( $with, Alternates::hreflangs( $with, array(), 'https://example.hu/' ), 'keeps the plugin x-default' );
} );

test( 'og:locale:alternate values', function () {
	T::eq( 'ru_RU', Alternates::og_locale( 'ru-ru' ) );
	T::eq( 'hu_HU', Alternates::og_locale( 'hu' ) );
	T::eq( 'en_GB', Alternates::og_locale( 'en_GB' ) );
	T::eq( '', Alternates::og_locale( '' ) );
	T::eq( array( 'ru_RU' ), Alternates::og_locales( array( 'hu_HU', 'ru_RU', 'ru-RU' ), 'hu_HU' ) );

	$html = MetaModule::render( array( 'og_title' => 'X', 'locale' => 'hu_HU', 'locale_alternates' => array( 'ru_RU' ) ) );
	T::true( false !== strpos( $html, '<meta property="og:locale:alternate" content="ru_RU" />' ) );
} );

test( 'Old sitemap addresses are recognised', function () {
	foreach ( array( '/sitemap_index.xml', '/sitemap.xml', '/post-sitemap.xml', '/page-sitemap2.xml', '/post_tag-sitemap.xml', '/ru/sitemap_index.xml', '/sureforms_form-sitemap.xml' ) as $path ) {
		T::true( SitemapModule::is_legacy_sitemap( $path ), $path );
	}
	foreach ( array( '/wp-sitemap.xml', '/wp-sitemap-posts-post-1.xml', '/sitemap.xsl', '/my-sitemap-page/', '/' ) as $path ) {
		T::true( ! SitemapModule::is_legacy_sitemap( $path ), $path );
	}
} );

test( 'Open Graph fields: own values win, import keeps existing ones', function () {
	$html = MetaModule::render( array( 'og_title' => 'Share me', 'description' => 'Meta', 'og_description' => 'Social' ) );
	T::true( false !== strpos( $html, 'og:description" content="Social"' ) );
	T::true( false !== strpos( $html, 'name="description" content="Meta"' ) );

	list( $merged, $changed ) = Importer::merge(
		array( 'og_title' => 'Mine', 'og_image' => '' ),
		array( 'og_title' => 'Theirs', 'og_image' => 'https://example.hu/a.jpg' ),
		false
	);
	T::eq( array( 'og_image' ), $changed );
	T::eq( 'Mine', $merged['og_title'] );
	T::eq( 'https://example.hu/a.jpg', $merged['og_image'] );
} );
