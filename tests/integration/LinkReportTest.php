<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\LinkReport\LinkReportPage;
use Featherweight\SEO\Modules\LinkReport\LinkStore;
use Featherweight\SEO\Modules\LinkReport\Scanner;
use Featherweight\SEO\PostMeta;

test( 'Link report finds broken links and orphaned pages', function () {
	$store   = fwseo_service( LinkStore::class );
	$scanner = fwseo_service( Scanner::class );
	$store->maybe_install();
	$http = static function ( $pre, $args, $url ) {
		$code = str_contains( $url, 'dead' ) ? 404 : ( str_contains( $url, 'refuse' ) ? 403 : 200 );
		return array( 'headers' => array(), 'body' => '', 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $code, 'message' => '' ) );
	};
	add_filter( 'pre_http_request', $http, 10, 3 );

	$linked = fwseo_post();
	$orphan = fwseo_post( array( 'post_content' => '<a href="?self">self</a>' ) );
	$source = fwseo_post( array( 'post_content' => '<a href="' . get_permalink( $linked ) . '">a</a> <a href="https://dead.example/1">b</a> <a href="https://refuse.example/">c</a>' ) );
	$second = fwseo_post( array( 'post_content' => '<a href="https://dead.example/1">b</a>' ) );
	$scanner->restart();
	for ( $i = 0; $i < 50 && ! $scanner->finished(); $i++ ) {
		$scanner->step( 5 );
	}
	T::true( $scanner->finished(), 'scan ends' );
	$found = array_map( 'intval', array_column( array_filter( $store->broken( 100 ), static fn ( $r ) => 'https://dead.example/1' === $r['url'] ), 'post_id' ) );
	T::eq( array( $source, $second ), array_values( $found ), 'both posts with the dead link' );
	T::true( ! in_array( 'https://refuse.example/', array_column( $store->broken( 100 ), 'url' ), true ), 'refused check is not broken' );

	$page = new LinkReportPage( $store, $scanner, fwseo_service( PostMeta::class ) );
	T::true( in_array( $orphan, $page->orphans(), true ), 'orphan' );
	T::true( ! in_array( $linked, $page->orphans(), true ), 'linked page' );

	// Fixing the text removes the link from the report at once.
	wp_update_post( array( 'ID' => $source, 'post_content' => 'No links' ) );
	$scanner->read_post( get_post( $source ) );
	T::eq( 1, count( array_filter( $store->broken( 100 ), static fn ( $r ) => 'https://dead.example/1' === $r['url'] ) ) );
	T::true( in_array( $linked, $page->orphans(), true ), 'no longer linked' );
	remove_filter( 'pre_http_request', $http, 10 );
} );
