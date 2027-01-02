<?php
/**
 * @package Calmora\SEO
 */

use Calmora\SEO\Modules\Import\OldPlugin;
use Calmora\SEO\Modules\Import\Report;
use Calmora\SEO\Modules\Import\Runner;
use Calmora\SEO\Modules\Import\Sources\Registry;
use Calmora\SEO\Options;
use Calmora\SEO\PostMeta;
use Calmora\SEO\TermMeta;

test( 'Import from The SEO Framework', function () {
	$source = fwseo_service( Registry::class )->all()['tsf'];
	$post   = fwseo_post();
	$plain  = fwseo_post();
	$term   = (int) wp_insert_term( 'TSF term', 'category' )['term_id'];
	update_post_meta( $post, '_genesis_title', 'Roses' );
	update_post_meta( $post, '_genesis_noindex', '-1' );
	update_post_meta( $plain, '_genesis_title', 'Alone' );
	update_post_meta( $plain, '_tsf_title_no_blogname', '1' );
	update_post_meta( $plain, '_genesis_nofollow', '1' );
	update_post_meta( $plain, 'redirect', 'https://example.com/' );
	update_term_meta( $term, 'autodescription-term-settings', array( 'doctitle' => 'Term title', 'description' => 'About', 'noindex' => 1, 'title_no_blog_name' => 1 ) );

	$report = fwseo_service( Runner::class )->run( $source, array( 'posts', 'terms' ), false, false, 50 );
	$meta   = fwseo_service( PostMeta::class );
	T::eq( array( 'Roses %sep% %sitename%', false ), array( $meta->get( $post )['title'], $meta->get( $post )['noindex'] ) );
	T::eq( array( 'Alone', true ), array( $meta->get( $plain )['title'], $meta->get( $plain )['nofollow'] ) );
	$fields = fwseo_service( TermMeta::class )->get( $term );
	T::eq( array( 'Term title', 'About', true ), array( $fields['title'], $fields['description'], $fields['noindex'] ) );
	T::eq( array( 'redirect of an existing page' => 1 ), $report['unsupported'] );
} );

test( 'Move from Slim SEO: templates, redirects and switching off', function () {
	$source = fwseo_service( Registry::class )->all()['slimseo'];
	$before = get_option( Options::OPTION );
	$live   = fwseo_post( array( 'post_name' => 'still-here' ) );
	$page   = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Team', 'post_name' => 'team-page', 'post_content' => 'Who we are' ) );
	update_post_meta( $live, 'slim_seo', array( 'title' => '{{ post.title }} {{ sep }} {{ post.custom_field.x }}', 'noindex' => 1 ) );
	update_option( 'slim_seo', array( 'page' => array( 'title' => 'Page: {{ post.title }}', 'description' => 'On {{ post.title }}' ), 'header_code' => '<meta name="google-site-verification" content="g-code">' ) );
	update_option(
		'ss_redirects',
		array(
			'a' => array( 'from' => 'old-a', 'to' => 'new-a', 'type' => 301, 'condition' => 'exact-match', 'enable' => 1 ),
			'b' => array( 'from' => 'shop/.*', 'to' => '/', 'type' => 301, 'condition' => 'regex', 'enable' => 1 ),
			'c' => array( 'from' => '/' . get_post( $live )->post_name, 'to' => '/new-c', 'type' => 302, 'condition' => 'exact-match', 'enable' => 1 ),
			'd' => array( 'from' => '/off', 'to' => '/x', 'type' => 301, 'condition' => 'exact-match', 'enable' => 0 ),
		)
	);
	update_option( Runner::OFFER_OPTION, 'Slim SEO' );

	$runner  = fwseo_service( Runner::class );
	$preview = $runner->run( $source, array( 'posts', 'terms', 'redirects', 'settings' ), true, false, 50 );
	T::eq( $before, get_option( Options::OPTION ), 'a preview writes nothing' );
	$report = $runner->run( $source, array( 'posts', 'terms', 'redirects', 'settings' ), false, false, 50 );
	T::eq( $preview, $report, 'the preview tells what the import does' );
	T::eq( false, get_option( Runner::OFFER_OPTION ), 'no more offers' );
	T::eq( array( 3, 2, 1 ), array( $report['redirects_found'], $report['redirects_imported'], $report['redirects_skipped'] ) );
	T::eq( array( array( 'shop/.*' ) ), array( $report['redirects_manual'] ) );
	T::eq( '/new-a', fwseo_service( \Calmora\SEO\Modules\Redirects\Store::class )->find( '/old-a' )['target'] );
	T::eq( 4 - (int) ! $report['redirects_live'], count( Report::warnings( $report ) ), 'header code, pattern, live page and variable' );

	$html = fwseo_head( get_permalink( $page ) );
	T::true( str_contains( $html, '<title>Page: Team</title>' ), 'own template of pages' );
	T::true( str_contains( $html, 'content="On Team"' ) );
	T::true( str_contains( fwseo_head( home_url( '/' ) ), '<meta name="google-site-verification" content="g-code" />' ) );
	T::true( ! str_contains( $html, 'g-code' ), 'only on the home page' );

	$dir = WP_PLUGIN_DIR . '/slim-seo-schema';
	wp_mkdir_p( $dir );
	file_put_contents( $dir . '/slim-seo-schema.php', "<?php\n/* Plugin Name: Stand-in */\n" );
	wp_cache_delete( 'plugins', 'plugins' );
	T::eq( false, OldPlugin::deactivate( $source ), 'nothing active yet' );
	activate_plugin( 'slim-seo-schema/slim-seo-schema.php' );
	T::eq( array( 'slim-seo-schema/slim-seo-schema.php' ), OldPlugin::active_files( $source ) );
	T::eq( true, OldPlugin::deactivate( $source ) );
	T::true( is_plugin_active( 'calmora-seo/calmora-seo.php' ), 'we stay active' );
	unlink( $dir . '/slim-seo-schema.php' );
	rmdir( $dir );

	delete_option( 'slim_seo' );
	delete_option( 'ss_redirects' );
	update_option( Options::OPTION, $before );
	fwseo_service( Options::class )->flush_cache();
} );

test( 'Breadcrumb shortcodes of other plugins keep working', function () {
	T::true( shortcode_exists( 'rank_math_breadcrumb' ) );
	T::true( shortcode_exists( 'wpseo_breadcrumb' ) );
} );
