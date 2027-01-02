<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Locations\LocationStore;

test( 'Locations on their own page and on a page that lists them', function () {
	$store = fwseo_service( LocationStore::class );
	$page  = fwseo_post( array( 'post_type' => 'page', 'post_title' => 'Centre' ) );
	$a     = fwseo_post( array( 'post_type' => LocationStore::POST_TYPE, 'post_title' => 'Centre <b>shop</b>', 'post_content' => '' ) );
	$b     = fwseo_post( array( 'post_type' => LocationStore::POST_TYPE, 'post_title' => 'North shop', 'post_content' => '' ) );
	$store->save( $a, array( 'city' => 'Budapest', 'street' => 'A 1', 'lat' => '47.5', 'lng' => '19.0', 'subtype' => 'Bakery', 'hours' => 'Mo-Fr 09:00-18:00' ), $page );
	$store->save( $b, array( 'city' => 'Budapest', 'street' => 'B 2', 'lat' => '47.6', 'lng' => '19.1' ), 0 );

	$graph = fwseo_graph( fwseo_head( get_permalink( $page ) ) );
	$types = array_column( $graph, '@type' );
	T::true( in_array( 'Bakery', $types, true ) && ! in_array( 'LocalBusiness', $types, true ), 'only the linked location' );

	$list  = fwseo_post( array( 'post_type' => 'page', 'post_content' => '<!-- wp:fwseo/locations {"map":false} /-->' ) );
	$types = array_column( fwseo_graph( fwseo_head( get_permalink( $list ) ) ), '@type' );
	T::true( in_array( 'Bakery', $types, true ) && in_array( 'LocalBusiness', $types, true ), 'all shown locations' );

	$html = do_shortcode( '[fwseo_locations]' );
	T::eq( 1, substr_count( $html, '<iframe' ), 'one map for all' );
	T::eq( 2, substr_count( $html, 'target="fwseo-map-' ), 'a map link per location' );
	T::true( str_contains( $html, get_permalink( $page ) ), 'link to the page' );
	T::true( str_contains( $html, 'Mon–Fri 09:00–18:00' ), 'hours' );
	T::true( ! str_contains( do_shortcode( '[fwseo_locations id="' . $b . '" map="no"]' ), 'iframe' ), 'no map' );
	T::eq( '', do_shortcode( '[fwseo_locations id="' . $page . '"]' ), 'not a location' );
	global $wpdb;
	$plain = get_post( fwseo_post( array( 'post_type' => 'page' ) ) );
	get_post_meta( $plain->ID );
	$before = $wpdb->num_queries;
	T::eq( array(), $store->for_page( $plain->ID ) );
	T::eq( $before, $wpdb->num_queries, 'no query on pages without locations' );
	$store->save( $a, $store->get( $a ), $list );
	T::eq( array( array(), array( $a ) ), array( $store->for_page( $page ), array_column( $store->for_page( $list ), 'ID' ) ), 'moved to another page' );
	wp_delete_post( $a, true );
	T::eq( array(), $store->for_page( $list ), 'deleted location' );
	wp_delete_post( $b, true );
} );

test( 'Location form saves with a valid nonce', function () {
	$store = fwseo_service( LocationStore::class );
	$id    = fwseo_post( array( 'post_type' => LocationStore::POST_TYPE, 'post_title' => 'Form', 'post_status' => 'draft' ) );
	$user  = get_current_user_id();
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
	wp_set_current_user( $admin->ID );
	$editor = new Featherweight\SEO\Modules\Locations\LocationEditor( $store );
	ob_start();
	$editor->render( get_post( $id ) );
	preg_match( '/name="(\w+)" value="(\w+)"/', ob_get_clean(), $m );
	$_POST = array( 'fwseo_location' => array( 'city' => 'Vác', 'subtype' => 'Nope' ), $m[1] => $m[2] );
	$editor->save( $id );
	$_POST = array();
	wp_set_current_user( $user );
	T::eq( 'Vác', $store->get( $id )['city'] );
	T::eq( 'LocalBusiness', $store->get( $id )['subtype'], 'unknown type' );
	wp_delete_post( $id, true );
} );
