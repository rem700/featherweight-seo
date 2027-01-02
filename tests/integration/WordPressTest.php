<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Admin\BlockEditor;
use Featherweight\SEO\Fields;
use Featherweight\SEO\Modules\AiVisibility\AiVisibilityModule;
use Featherweight\SEO\Modules\Import\Runner;
use Featherweight\SEO\Modules\Import\Sources\Registry;
use Featherweight\SEO\Modules\Redirects\Store;
use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\TermMeta;

function fwseo_post( array $args = array() ): int {
	return (int) wp_insert_post(
		array_merge(
			array(
				'post_title'   => 'Rose care ' . wp_generate_password( 6, false ),
				'post_content' => 'How to water roses.',
				'post_status'  => 'publish',
			),
			$args
		)
	);
}

test( 'Head tags of a post with its own SEO fields', function () {
	$id = fwseo_post();
	fwseo_service( PostMeta::class )->save( $id, array( 'title' => 'Custom %sep% T', 'description' => 'My "desc"', 'og_title' => 'Shared' ) );
	$html = fwseo_head( get_permalink( $id ) );
	T::true( str_contains( $html, '<title>Custom – T</title>' ), 'title' );
	T::true( str_contains( $html, '<meta name="description" content="My &quot;desc&quot;" />' ), 'description' );
	T::true( str_contains( $html, '<meta property="og:title" content="Shared" />' ), 'og title' );
	T::eq( 1, substr_count( $html, 'rel="canonical"' ), 'one canonical' );
	T::true( str_contains( $html, '<link rel="canonical" href="' . get_permalink( $id ) . '" />' ), 'canonical' );
	T::eq( 1, preg_match( '#<script type="application/ld\+json" class="fwseo-schema">(.*?)</script>#', $html, $m ) );
	$types = array_column( json_decode( $m[1], true )['@graph'], '@type' );
	T::true( in_array( 'BlogPosting', $types, true ) && in_array( 'BreadcrumbList', $types, true ), 'schema types' );
} );

test( 'Archives, search and missing pages', function () {
	$parent = wp_insert_term( 'Plants ' . wp_rand(), 'category' )['term_id'];
	$child  = wp_insert_term( 'Roses ' . wp_rand(), 'category', array( 'parent' => $parent ) )['term_id'];
	fwseo_post( array( 'post_category' => array( $child ) ) );
	fwseo_service( TermMeta::class )->save( $child, array( 'title' => 'All roses', 'description' => 'Term desc' ) );
	$html = fwseo_head( get_term_link( $child ) );
	T::true( str_contains( $html, '<title>All roses</title>' ), 'term title' );
	T::true( str_contains( $html, 'content="Term desc"' ), 'term description' );
	T::true( str_contains( $html, get_term( $parent )->name ), 'parent in breadcrumbs' );

	$html = fwseo_head( home_url( '/?s=roses' ) );
	T::true( str_contains( $html, 'noindex' ), 'search is noindex' );
	T::eq( 0, substr_count( $html, 'rel="canonical"' ), 'no canonical on search' );
	$html = fwseo_head( home_url( '/does-not-exist-' . wp_rand() . '/' ) );
	T::true( str_contains( $html, '<title>Page not found' ), '404 title' );
	T::eq( 0, substr_count( $html, 'fwseo-schema' ), 'no schema on 404' );
} );

test( 'The block editor saves SEO fields through the REST API', function () {
	$id   = fwseo_post();
	$send = static function ( array $fields ) use ( $id ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
		$request->set_body_params( array( 'meta' => array( PostMeta::KEY => $fields ) ) );
		return rest_do_request( $request );
	};
	$response = $send( array( 'title' => 'From REST', 'noindex' => true ) );
	T::eq( 200, $response->get_status() );
	T::eq( 'From REST', $response->get_data()['meta'][ PostMeta::KEY ]['title'] );
	T::true( in_array( $id, fwseo_service( PostMeta::class )->noindex_ids(), true ), 'noindex list updated' );

	T::eq( 200, $send( Fields::defaults() )->get_status() );
	T::eq( false, metadata_exists( 'post', $id, PostMeta::KEY ), 'empty fields leave no row' );
	T::true( ! in_array( $id, fwseo_service( PostMeta::class )->noindex_ids(), true ), 'removed from the noindex list' );
	$read = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id ) )->get_data();
	T::eq( Fields::defaults(), $read['meta'][ PostMeta::KEY ], 'defaults are readable' );
} );

test( 'Meta boxes stay only where the editor panels cannot work', function () {
	register_post_type( 'fwseo_plain', array( 'public' => true, 'show_in_rest' => true, 'supports' => array( 'title', 'editor' ) ) );
	T::true( BlockEditor::has_panels( 'post' ) );
	T::true( BlockEditor::has_panels( 'page' ) );
	T::eq( false, BlockEditor::has_panels( 'fwseo_plain' ), 'no custom-fields support' );
	T::eq( false, BlockEditor::has_panels( 'attachment' ) );
	T::eq( false, BlockEditor::has_panels( 'missing' ) );
	unregister_post_type( 'fwseo_plain' );
} );

test( 'Link suggestions over REST need edit rights', function () {
	$id      = fwseo_post( array( 'post_title' => 'Winter tulips guide', 'post_content' => 'Tulips in winter.' ) );
	$related = fwseo_post( array( 'post_title' => 'Tulips in spring', 'post_content' => 'Tulips.' ) );
	$request = new WP_REST_Request( 'GET', '/fwseo/v1/link-suggestions/' . $id );
	$data    = rest_do_request( $request )->get_data();
	T::true( in_array( $related, array_column( $data, 'id' ), true ), 'related post suggested' );
	$admin = get_current_user_id();
	wp_set_current_user( 0 );
	T::eq( 401, rest_do_request( $request )->get_status() );
	wp_set_current_user( $admin );
} );

test( 'Redirect storage, slug changes and the 404 log', function () {
	$store = fwseo_service( Store::class );
	T::true( $store->installed() );
	$slug = 'moved-' . wp_rand();
	$id   = fwseo_post( array( 'post_name' => $slug ) );
	wp_update_post( array( 'ID' => $id, 'post_name' => $slug . '-b' ) );
	wp_update_post( array( 'ID' => $id, 'post_name' => $slug . '-c' ) );
	T::eq( get_permalink( $id ), $store->find( '/' . $slug )['target'] ?? null, 'first address goes straight to the newest' );
	T::eq( 301, $store->find( '/' . $slug . '-b' )['code'] ?? null );
	T::eq( null, $store->find( '/' . $slug . '-c' ), 'current address does not redirect' );

	$store->clear_log();
	$store->log_404( '/lost', 'https://example.com/' );
	$store->log_404( '/lost', '' );
	$log = $store->list_log();
	T::eq( array( '/lost', '2', 'https://example.com/' ), array( $log[0]['path'], $log[0]['hits'], $log[0]['referrer'] ) );
	$store->save( '/lost', '/', 301 );
	T::eq( array(), $store->list_log(), 'a fixed path leaves the log' );
} );

test( 'Sitemaps and llms.txt leave out noindex content', function () {
	$shown  = fwseo_post();
	$hidden = fwseo_post();
	fwseo_service( PostMeta::class )->save( $hidden, array( 'noindex' => true ) );
	$urls = wp_sitemaps_get_server()->registry->get_provider( 'posts' )->get_url_list( 1, 'post' );
	$locs = array_column( $urls, 'loc' );
	T::true( in_array( get_permalink( $shown ), $locs, true ) );
	T::true( ! in_array( get_permalink( $hidden ), $locs, true ) );
	T::true( isset( $urls[0]['lastmod'] ), 'lastmod' );
	$llms = fwseo_service( AiVisibilityModule::class )->generate();
	T::true( str_contains( $llms, get_permalink( $shown ) ) && ! str_contains( $llms, get_permalink( $hidden ) ), 'llms.txt' );
} );

test( 'Import from Rank Math', function () {
	$id   = fwseo_post();
	$term = wp_insert_term( 'Imported ' . wp_rand(), 'category' )['term_id'];
	update_post_meta( $id, 'rank_math_title', '%title% from RM' );
	update_post_meta( $id, 'rank_math_robots', array( 'noindex' ) );
	update_term_meta( $term, 'rank_math_description', 'Term from RM' );
	$source = fwseo_service( Registry::class )->all()['rankmath'];
	$runner = fwseo_service( Runner::class );
	$parts  = array( 'posts', 'terms', 'redirects', 'settings' );

	$runner->run( $source, $parts, true, false, 50 );
	T::eq( '', fwseo_service( PostMeta::class )->get( $id )['title'], 'dry run writes nothing' );
	$report = $runner->run( $source, $parts, false, false, 50 );
	T::true( $report['posts_changed'] >= 1 && $report['terms_changed'] >= 1 );
	T::eq( '%title% from RM', fwseo_service( PostMeta::class )->get( $id )['title'] );
	T::eq( 'Term from RM', fwseo_service( TermMeta::class )->get( $term )['description'] );
	T::true( in_array( $id, fwseo_service( PostMeta::class )->noindex_ids(), true ), 'noindex list written by the batch' );
} );

test( 'Settings are read again after they change', function () {
	$options = fwseo_service( Options::class );
	$before  = get_option( Options::OPTION );
	update_option( Options::OPTION, array_merge( $options->all(), array( 'separator' => '|' ) ) );
	$options->flush_cache();
	T::eq( '|', $options->get( 'separator' ) );
	update_option( Options::OPTION, $before );
	$options->flush_cache();
} );
