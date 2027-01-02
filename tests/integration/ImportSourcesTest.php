<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Import\Runner;
use Featherweight\SEO\Modules\Import\Sources\Registry;
use Featherweight\SEO\PostMeta;

test( 'Import from Yoast, SEOPress and AIOSEO with focus keywords', function () {
	global $wpdb;
	$sources = fwseo_service( Registry::class )->all();
	$runner  = fwseo_service( Runner::class );
	$meta    = fwseo_service( PostMeta::class );

	$yoast = fwseo_post();
	update_post_meta( $yoast, '_yoast_wpseo_focuskw', 'rose care' );
	update_post_meta( $yoast, '_yoast_wpseo_focuskeywords', '[]' );
	$report = $runner->run( $sources['yoast'], array( 'posts' ), false, false, 50 );
	T::eq( 'rose care', $meta->get( $yoast )['focus_keyword'], 'only a keyword is enough' );
	T::eq( array(), $report['unsupported'] );

	$press = fwseo_post();
	update_post_meta( $press, '_seopress_titles_title', 'SP title' );
	update_post_meta( $press, '_seopress_analysis_target_kw', 'tulips, red tulips' );
	$report = $runner->run( $sources['seopress'], array( 'posts' ), false, false, 50 );
	T::eq( array( 'SP title', 'tulips' ), array( $meta->get( $press )['title'], $meta->get( $press )['focus_keyword'] ) );
	T::eq( array( 'additional focus keywords' => 1 ), $report['unsupported'] );

	$table = $wpdb->prefix . 'aioseo_posts';
	$wpdb->query( "CREATE TABLE {$table} ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, post_id bigint(20) unsigned NOT NULL, title text, description text, keyphrases longtext, canonical_url text, og_title text, og_description text, og_image_type varchar(64), og_image_custom_url text, robots_default tinyint(1) NOT NULL DEFAULT 1, robots_noindex tinyint(1) NOT NULL DEFAULT 0, robots_nofollow tinyint(1) NOT NULL DEFAULT 0, PRIMARY KEY (id) )" );
	$a = fwseo_post();
	$b = fwseo_post();
	$c = fwseo_post();
	$wpdb->insert( $table, array( 'post_id' => $a, 'keyphrases' => '{"focus":{"keyphrase":"lilies","score":50},"additional":[]}' ) );
	$wpdb->insert( $table, array( 'post_id' => $b, 'title' => 'Default robots', 'robots_noindex' => 1 ) );
	$wpdb->insert( $table, array( 'post_id' => $c, 'keyphrases' => '{"focus":{"keyphrase":"","score":0},"additional":[]}', 'robots_default' => 0, 'robots_noindex' => 1 ) );
	$wpdb->insert( $table, array( 'post_id' => fwseo_post(), 'keyphrases' => '{"focus":{"keyphrase":"","score":0},"additional":[]}' ) );
	T::eq( array( $a, $b, $c ), $sources['aioseo']->post_ids( 0, 50 ), 'empty rows are left out' );
	$runner->run( $sources['aioseo'], array( 'posts' ), false, false, 50 );
	T::eq( 'lilies', $meta->get( $a )['focus_keyword'] );
	T::eq( false, $meta->get( $b )['noindex'], 'default robots win over an old switch' );
	T::eq( true, $meta->get( $c )['noindex'] );
	$wpdb->query( "DROP TABLE {$table}" );
} );
