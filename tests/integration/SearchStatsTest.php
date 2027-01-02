<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\SearchStats\Accounts;
use Featherweight\SEO\Modules\SearchStats\Google;
use Featherweight\SEO\Modules\SearchStats\Report;
use Featherweight\SEO\Modules\SearchStats\SearchStatsPage;

test( 'Search stats: connect, load, fail and disconnect', function () {
	$accounts = new Accounts();
	$google   = new Google( $accounts );
	$report   = new Report( $accounts, $google );
	$home     = home_url( '/' );
	$post     = fwseo_post();
	$calls    = array();
	$fail     = false;
	$http     = static function ( $pre, $args, $url ) use ( &$calls, &$fail, $home, $post ) {
		$calls[] = array( $url, $args );
		$code    = 200;
		if ( str_contains( $url, '/token' ) ) {
			$body = $fail ? array( 'error' => 'invalid_grant' ) : array( 'access_token' => 'AT', 'refresh_token' => 'RT' );
			$code = $fail ? 400 : 200;
		} elseif ( str_ends_with( $url, '/query' ) ) {
			$body = array( 'rows' => array( array( 'keys' => array( get_permalink( $post ) ), 'clicks' => 5, 'impressions' => 50, 'position' => 2.5 ) ) );
		} elseif ( str_ends_with( $url, '/v3/sites' ) ) {
			$body = array( 'siteEntry' => array( array( 'siteUrl' => $home, 'permissionLevel' => 'siteOwner' ) ) );
		} elseif ( str_contains( $url, 'ssl.bing.com' ) ) {
			$body = array( 'd' => array( array( 'Query' => $home, 'Clicks' => 2, 'Impressions' => 4, 'AvgImpressionPosition' => 3, 'Date' => '/Date(' . ( time() - 86400 ) . '000)/' ) ) );
		} else {
			$body = array();
		}
		return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => $code, 'message' => '' ) );
	};
	add_filter( 'pre_http_request', $http, 10, 3 );

	$accounts->save( array( 'google_id' => 'ID', 'google_secret' => 'SECRET-G', 'bing_key' => 'SECRET-B' ) );
	parse_str( (string) wp_parse_url( $google->auth_url( 'ST' ), PHP_URL_QUERY ), $q );
	T::eq( array( Google::redirect_uri(), 'offline', 'ST' ), array( $q['redirect_uri'], $q['access_type'], $q['state'] ) );
	$google->connect( 'CODE' );
	T::eq( $home, $accounts->get( 'google_property' ) );

	$report->refresh();
	$data = $report->get();
	T::eq( array( 5, 50, 2.5 ), array_values( $data['google'] )[0] );
	T::eq( array( 2, 4, 3.0 ), array_values( $data['bing'] )[0] );
	$query = array_values( array_filter( $calls, static fn( $c ) => str_ends_with( $c[0], '/query' ) ) )[0];
	T::eq( 'Bearer AT', $query[1]['headers']['Authorization'] );
	T::true( str_contains( $query[0], rawurlencode( $home ) ), 'encoded property' );

	$fail = true;
	$report->refresh();
	T::eq( 5, array_values( $report->get()['google'] )[0][0], 'last numbers stay' );
	T::true( str_contains( $report->get()['errors']['google'], 'Connect again' ), 'readable error' );

	$user = get_current_user_id();
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
	$page = new SearchStatsPage( $accounts, $google, $report );
	ob_start();
	$page->render();
	$_GET['view'] = 'accounts';
	$page->render();
	$html = ob_get_clean();
	unset( $_GET['view'] );
	wp_set_current_user( $user );
	T::true( str_contains( $html, get_the_title( $post ) ), 'page found by address' );
	T::true( ! str_contains( $html, 'SECRET-' ) && ! str_contains( $html, '"RT"' ), 'secrets are not printed' );

	$google->disconnect();
	$accounts->save( array( 'bing_key' => '' ) );
	$report->refresh();
	T::true( ! $accounts->connected() && array() === $report->get()['google'] && array() === $report->get()['bing'], 'nothing left after disconnecting' );
	global $wpdb;
	T::true( ! in_array( $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'fwseo_search_accounts'" ), array( 'yes', 'on', 'auto-on', 'auto' ), true ), 'not autoloaded' );
	remove_filter( 'pre_http_request', $http, 10 );
	delete_option( Accounts::OPTION );
	delete_option( Report::OPTION );
} );
