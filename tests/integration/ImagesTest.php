<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Images\ImagesModule;
use Featherweight\SEO\PostMeta;

test( 'Missing alt texts are filled when content is shown', function () {
	$attachment = wp_insert_attachment( array( 'post_title' => 'IMG_1', 'post_mime_type' => 'image/jpeg' ), 'red-roses.jpg' );
	$html       = wp_filter_content_tags( '<img class="wp-image-' . $attachment . '" src="http://example.org/red-roses.jpg" alt="">' );
	T::true( str_contains( $html, 'alt="red roses"' ), 'file name' );
	update_post_meta( $attachment, '_wp_attachment_image_alt', 'From library' );
	$html = wp_filter_content_tags( '<img class="wp-image-' . $attachment . '" src="http://example.org/red-roses.jpg" alt="">' );
	T::true( str_contains( $html, 'alt="From library"' ), 'Media Library alt' );
} );

test( 'Image sitemap lists images of visible posts only', function () {
	delete_transient( ImagesModule::CACHE_PREFIX . '1' );
	$name = 'pic' . wp_rand();
	$a    = fwseo_post( array( 'post_content' => '<img src="/' . $name . '.jpg">' ) );
	$b    = fwseo_post( array( 'post_content' => '<img src="/hidden-' . $name . '.jpg">' ) );
	fwseo_service( PostMeta::class )->save( $b, array( 'noindex' => true ) );
	$xml = fwseo_service( ImagesModule::class )->sitemap( 1 );
	T::true( str_contains( $xml, '/' . $name . '.jpg' ), 'image listed' );
	T::true( ! str_contains( $xml, 'hidden-' . $name ), 'noindex left out' );
	T::eq( '', fwseo_service( ImagesModule::class )->sitemap( 9999 ), 'page out of range' );
	T::true( str_contains( fwseo_service( ImagesModule::class )->sitemap( 0 ), 'image-sitemap-1.xml' ), 'index' );
} );
