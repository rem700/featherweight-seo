<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Images\AltText;
use Featherweight\SEO\Modules\Images\ImageSitemap;

test( 'Readable names from files, nothing from camera names', function () {
	T::eq( 'red garden roses', AltText::readable( '/uploads/2026/red-garden_roses-1024x768.jpg' ) );
	T::eq( 'Személyi edző Budapest', AltText::readable( 'Személyi-edző-Budapest-scaled.webp' ) );
	T::eq( 'personal training at home', AltText::readable( 'personal-training-at-home.jpg' ) );
	foreach ( array( 'IMG_1234.jpg', 'DSC0042', 'PXL_20260101_120000.jpg', 'WhatsApp Image 2026-01-02 at 10.11.12.jpeg', 'Screenshot 2026-01-02', 'a3f9c2d1e4b5a6f7.png', '12345.jpg', 'image-1 (2).png', '' ) as $name ) {
		T::eq( '', AltText::readable( $name ), $name );
	}
} );

test( 'Alt and title are filled only where missing', function () {
	T::eq( '<img alt="A &quot;b&quot;" src="x.jpg" />', AltText::fill_tag( '<img src="x.jpg" alt="" />', 'A "b"', '' ) );
	T::eq( '<img alt="A" src="x.jpg">', AltText::fill_tag( '<img src="x.jpg">', 'A', '' ) );
	T::eq( '<img alt="A" src="x.jpg">', AltText::fill_tag( '<img src="x.jpg" alt>', 'A', '' ) );
	T::eq( '<img title="T" src="x.jpg" alt="Kept">', AltText::fill_tag( '<img src="x.jpg" alt="Kept">', 'A', 'T' ) );
	T::eq( '<img alt="A" data-alt="" src="x.jpg">', AltText::fill_tag( '<img data-alt="" src="x.jpg">', 'A', '' ) );
	$decorative = '<img src="x.jpg" alt="" role="presentation">';
	T::eq( $decorative, AltText::fill_tag( $decorative, 'A', 'T' ) );
} );

test( 'Image sitemap requests, extraction and XML', function () {
	T::eq( 0, ImageSitemap::requested( '/image-sitemap.xml?x=1', 'https://e.com/' ) );
	T::eq( 12, ImageSitemap::requested( '/blog/image-sitemap-12.xml', 'https://e.com/blog/' ) );
	T::eq( null, ImageSitemap::requested( '/image-sitemap-0.xml', 'https://e.com/' ) );
	T::eq( null, ImageSitemap::requested( '/image-sitemap.xml', 'https://e.com/blog/' ) );
	T::eq(
		array( 'https://e.com/a.jpg?a=1&b=2', 'https://cdn.com/b.jpg', 'https://e.com/c.jpg' ),
		ImageSitemap::extract( '<img class="x" src="/a.jpg?a=1&amp;b=2"><img src=\'//cdn.com/b.jpg\'><img src="https://e.com/c.jpg"><img src="https://e.com/c.jpg"><img src="data:image/png;base64,xx">', 'https://e.com/blog/' )
	);
	$xml = ImageSitemap::urlset( array( array( 'url' => 'https://e.com/?p=1&x=2', 'images' => array( 'https://e.com/a.jpg' ) ), array( 'url' => 'https://e.com/none', 'images' => array() ) ) );
	$doc = simplexml_load_string( $xml );
	T::eq( 1, count( $doc->url ) );
	T::eq( 'https://e.com/?p=1&x=2', (string) $doc->url[0]->loc );
	T::eq( 2, count( simplexml_load_string( ImageSitemap::index( 'https://e.com/', 2 ) )->sitemap ) );
} );
