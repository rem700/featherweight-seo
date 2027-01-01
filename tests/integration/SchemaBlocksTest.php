<?php
/**
 * @package Featherweight\SEO
 */

function fwseo_graph( string $html ): array {
	preg_match( '#class="fwseo-schema">(.*?)</script>#s', $html, $m );
	return json_decode( $m[1] ?? '{}', true )['@graph'] ?? array();
}

test( 'Schema blocks join the page graph, also from synced patterns', function () {
	$faq     = '<!-- wp:fwseo/schema {"items":[{"title":"Why?","text":"Because"}]} --><div></div><!-- /wp:fwseo/schema -->';
	$pattern = fwseo_post( array( 'post_type' => 'wp_block', 'post_content' => $faq ) );
	$page    = fwseo_post(
		array(
			'post_type'    => 'page',
			'post_content' => '<!-- wp:group --><div><!-- wp:fwseo/schema {"type":"Person","fields":{"name":"Ann"}} --><div></div><!-- /wp:fwseo/schema --></div><!-- /wp:group --><!-- wp:block {"ref":' . $pattern . '} /--><!-- wp:fwseo/schema {"type":"Article","fields":{"articleType":"NewsArticle"}} /-->',
		)
	);
	$graph   = fwseo_graph( fwseo_head( get_permalink( $page ) ) );
	$types   = array_column( $graph, '@type' );
	foreach ( array( 'Person', 'FAQPage', 'NewsArticle' ) as $type ) {
		T::true( in_array( $type, $types, true ), $type );
	}
	$secret = fwseo_post( array( 'post_content' => $faq, 'post_password' => 'x' ) );
	T::true( ! in_array( 'FAQPage', array_column( fwseo_graph( fwseo_head( get_permalink( $secret ) ) ), '@type' ), true ), 'password protected' );
} );
