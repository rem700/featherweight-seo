<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\IndexNow\IndexNowModule as IN;
use Featherweight\SEO\PostMeta;

test( 'IndexNow collects changes and sends them once', function () {
	$module = new IN( fwseo_service( PostMeta::class ) );
	$module->register();
	$sent   = array();
	$status = 503;
	$http   = static function ( $pre, $args, $url ) use ( &$sent, &$status ) {
		if ( ! str_contains( $url, 'indexnow' ) ) {
			return $pre;
		}
		$sent[] = json_decode( $args['body'], true )['urlList'];
		return array( 'headers' => array(), 'body' => '', 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $status, 'message' => '' ) );
	};
	add_filter( 'pre_http_request', $http, 10, 3 );
	add_filter( 'fwseo_indexnow_allowed', '__return_true' );

	$a     = fwseo_post();
	$old   = get_permalink( $a );
	$b     = fwseo_post();
	$gone  = get_permalink( $b );
	$c     = fwseo_post();
	$draft = fwseo_post( array( 'post_status' => 'draft' ) );
	fwseo_service( PostMeta::class )->save( $c, array( 'noindex' => true ) );
	wp_update_post( array( 'ID' => $a, 'post_name' => 'moved-' . wp_rand() ) );
	wp_trash_post( $b );
	$module->store_pending();
	T::true( false !== wp_next_scheduled( IN::CRON_HOOK ), 'scheduled' );

	$module->send();
	T::true( false !== wp_next_scheduled( IN::CRON_HOOK, array( 2 ) ), 'retry after a server error' );
	$status = 200;
	$module->send( 2 );
	$module->send();
	T::eq( 2, count( $sent ), 'nothing left to send' );
	$expected = array( $old, get_permalink( $a ), $gone );
	sort( $expected );
	sort( $sent[1] );
	T::eq( $expected, $sent[1] );
	T::eq( array( 200, 503 ), array_slice( array_column( get_option( IN::LOG_OPTION ), 'status' ), 0, 2 ) );

	remove_filter( 'pre_http_request', $http, 10 );
	remove_filter( 'fwseo_indexnow_allowed', '__return_true' );
	wp_unschedule_hook( IN::CRON_HOOK );
	foreach ( array( IN::LOG_OPTION, IN::QUEUE_OPTION, IN::KEY_OPTION ) as $option ) {
		delete_option( $option );
	}
	foreach ( array( 'transition_post_status' => 'on_status', 'post_updated' => 'on_update', 'before_delete_post' => 'on_delete', 'shutdown' => 'store_pending' ) as $hook => $method ) {
		remove_action( $hook, array( $module, $method ) );
	}
} );
