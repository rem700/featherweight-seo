<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Breadcrumbs\Trail;
use Featherweight\SEO\Modules\Schema\GraphBuilder;

test( 'Breadcrumb markup escapes names and marks the current page', function () {
	$crumbs = array(
		array( 'name' => 'Home', 'url' => 'https://example.com/' ),
		array( 'name' => 'A & B', 'url' => '' ),
		array( 'name' => '<Now>', 'url' => 'https://example.com/now/' ),
	);
	T::eq(
		'<nav class="x" aria-label="Breadcrumbs"><a href="https://example.com/">Home</a> <span class="fwseo-breadcrumbs-sep" aria-hidden="true">/</span> <span>A &amp; B</span> <span class="fwseo-breadcrumbs-sep" aria-hidden="true">/</span> <span aria-current="page">&lt;Now&gt;</span></nav>',
		Trail::html( $crumbs, '/', true, 'class="x"' )
	);
	T::true( false === strpos( Trail::html( $crumbs, '/', false ), 'Now' ), 'current page hidden' );
	T::eq( '', Trail::html( array_slice( $crumbs, 0, 1 ), '/', true ), 'home page only' );
} );

test( 'BreadcrumbList node skips empty names and short trails', function () {
	$list = GraphBuilder::breadcrumb_list( array( array( 'name' => 'Home', 'url' => '/h' ), array( 'name' => '' ), array( 'name' => 'Now', 'url' => '/n' ) ), '/n' );
	T::eq( 2, count( $list['itemListElement'] ) );
	T::true( ! isset( $list['itemListElement'][1]['item'] ) );
	T::eq( array(), GraphBuilder::breadcrumb_list( array( array( 'name' => 'Home' ) ), '/' ) );
} );
