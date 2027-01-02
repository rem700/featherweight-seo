<?php
/**
 * @package Featherweight\SEO
 */

test( 'Breadcrumbs shortcode, block and template function', function () {
	$parent = fwseo_post( array( 'post_type' => 'page', 'post_title' => 'Parent page' ) );
	$child  = fwseo_post( array( 'post_type' => 'page', 'post_title' => 'Child page', 'post_parent' => $parent ) );
	fwseo_head( get_permalink( $child ) );
	do_action( 'wp' );
	$html = do_shortcode( '[fwseo_breadcrumbs]' );
	T::true( str_contains( $html, '<a href="' . get_permalink( $parent ) . '">Parent page</a>' ), 'parent link' );
	T::true( str_contains( $html, '<span aria-current="page">Child page</span></nav>' ), 'current page' );
	T::true( ! str_contains( $html, 'ld+json' ), 'schema module already prints the list' );
	T::true( str_contains( do_blocks( '<!-- wp:fwseo/breadcrumbs /-->' ), 'Child page' ), 'block' );
	ob_start();
	fwseo_breadcrumbs();
	T::eq( $html, ob_get_clean() );
} );
