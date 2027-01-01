<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\PostMeta;

test( 'Page analysis over REST', function () {
	$word = 'zebra' . strtolower( wp_generate_password( 6, false ) );
	$a    = fwseo_post();
	$b    = fwseo_post();
	fwseo_service( PostMeta::class )->save( $a, array( 'focus_keyword' => $word . ', other' ) );
	T::eq( $word . ', other', fwseo_service( PostMeta::class )->get( $a )['focus_keyword'] );

	$request = new WP_REST_Request( 'POST', '/fwseo/v1/analyze' );
	$request->set_body_params( array( 'id' => $b, 'title' => 'About ' . $word, 'content' => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->', 'keyword' => strtoupper( $word ) ) );
	$data   = rest_do_request( $request )->get_data();
	$status = array_column( $data['checks'], 'status', 'id' );
	T::eq( 'good', $status['keyword_title'] ?? '' );
	T::eq( 'warn', $status['keyword_unique'] ?? '', 'keyword used by another post' );
	T::true( str_starts_with( $data['preview']['title'], 'About ' . $word . ' –' ), 'title template' );
	T::eq( 'Text', $data['preview']['description'] );

	$user = get_current_user_id();
	wp_set_current_user( 0 );
	T::eq( 401, rest_do_request( $request )->get_status(), 'visitors may not analyze' );
	wp_set_current_user( $user );
} );
