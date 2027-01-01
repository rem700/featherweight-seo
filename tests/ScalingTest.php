<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Redirects\Path;
use Featherweight\SEO\Modules\Redirects\Store;
use Featherweight\SEO\Support\IdList;

test( 'Noindex list writes once per batch', function () {
	$GLOBALS['fwseo_test_options']       = array( 'fwseo_test_ids' => array( 1, 2 ) );
	$GLOBALS['fwseo_test_option_writes'] = 0;
	$list                                = new IdList( 'fwseo_test_ids' );

	$list->set( 3, true );
	T::eq( 1, $GLOBALS['fwseo_test_option_writes'], 'unbatched write' );
	T::eq( array( 1, 2, 3 ), $list->all() );

	$list->begin();
	for ( $i = 10; $i < 110; $i++ ) {
		$list->set( $i, 0 === $i % 2 );
	}
	$list->set( 1, false );
	T::eq( 1, $GLOBALS['fwseo_test_option_writes'], 'no writes inside a batch' );
	T::eq( 52, count( $list->all() ), 'reads see pending changes' );
	$list->commit();
	T::eq( 2, $GLOBALS['fwseo_test_option_writes'], 'one write on commit' );
	T::eq( 52, count( get_option( 'fwseo_test_ids' ) ) );
	$list->commit();
	T::eq( 2, $GLOBALS['fwseo_test_option_writes'], 'empty commit writes nothing' );
} );

test( '404s from assets, hidden files and scanners are not logged', function () {
	T::eq( false, Path::loggable( '/wp-sitemap.xsl' ), 'sitemap stylesheets were removed in WordPress 7.2' );
	T::eq( true, Path::loggable( '/old-page' ) );
	T::eq( true, Path::loggable( '/blog/2019/old-post.html' ) );
	T::eq( true, Path::loggable( '/index.php' ), 'legacy .php pages are kept' );
	T::eq( false, Path::loggable( '/' ) );
	T::eq( false, Path::loggable( '/wp-content/uploads/2020/01/photo.JPG' ) );
	T::eq( false, Path::loggable( '/assets/app.min.js' ) );
	T::eq( false, Path::loggable( '/.env' ) );
	T::eq( false, Path::loggable( '/.git/config' ) );
	T::eq( false, Path::loggable( '/wp-login.php.bak' ) );
	T::eq( false, Path::loggable( '/wp-content/plugins/revslider/temp.php' ) );
	T::eq( false, Path::loggable( '/backup.sql' ) );
	T::eq( false, Path::loggable( '/' . str_repeat( 'a', 200 ) ) );
} );

/** Just enough of wpdb to watch which queries the 404 log runs. */
final class Fwseo_Fake_Wpdb {
	public $prefix  = 'wp_';
	public $rows    = array();
	public $queries = array();

	public function prepare( $sql, ...$args ) {
		return array( $sql, $args );
	}
	public function query( $q ) {
		list( $sql, $args ) = is_array( $q ) ? $q : array( $q, array() );
		$this->queries[]    = strtok( ltrim( $sql ), ' ' );
		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			$path = end( $args );
			if ( isset( $this->rows[ $path ] ) ) {
				$this->rows[ $path ]++;
				return 1;
			}
			return 0;
		}
		if ( 0 === strpos( ltrim( $sql ), 'INSERT' ) ) {
			$this->rows[ $args[1] ] = 1;
			return 1;
		}
		return 0;
	}
	public function get_var( $q ) {
		$this->queries[] = 'COUNT';
		return count( $this->rows );
	}
}

test( '404 log stops adding new paths at the row limit', function () {
	$GLOBALS['wpdb']                  = new Fwseo_Fake_Wpdb();
	$GLOBALS['fwseo_test_transients'] = array();
	$db                               = $GLOBALS['wpdb'];

	Store::log_404( '/a', '' );
	T::eq( array( 'UPDATE', 'COUNT', 'INSERT' ), $db->queries, 'new path' );
	$db->queries = array();
	Store::log_404( '/a', '' );
	T::eq( array( 'UPDATE' ), $db->queries, 'known path is one query' );
	T::eq( 2, $db->rows['/a'] );

	$db->queries = array();
	Store::log_404( '/b', '' );
	T::eq( array( 'UPDATE', 'INSERT' ), $db->queries, 'count comes from the cache' );
	T::eq( 2, Store::log_count() );

	set_transient( Store::LOG_COUNT_CACHE, Store::LOG_MAX_ROWS );
	$db->queries = array();
	Store::log_404( '/c', '' );
	T::eq( array( 'UPDATE' ), $db->queries, 'full log takes no new rows' );
	T::eq( false, isset( $db->rows['/c'] ) );
	Store::log_404( '/a', '' );
	T::eq( 3, $db->rows['/a'], 'known paths still counted when full' );

	unset( $GLOBALS['wpdb'] );
} );
