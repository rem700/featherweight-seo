<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\SearchStats\Rows;

test( 'Search stats page keys', function () {
	T::eq( '/a/', Rows::key( 'http://www.e.com/a/#top', 'https://e.com/' ) );
	T::eq( '/?p=1', Rows::key( 'https://e.com/?p=1', 'https://e.com/' ) );
	T::eq( '/', Rows::key( 'https://e.com', 'https://e.com' ) );
	T::eq( null, Rows::key( 'https://shop.e.com/a', 'https://e.com/' ) );
	T::eq( null, Rows::key( 'https://e.com/blogger/', 'https://e.com/blog/' ) );
	T::eq( '/blog', Rows::key( 'https://e.com/blog', 'https://e.com/blog/' ) );
} );

test( 'Search Console property for the site', function () {
	$list = array( 'https://other.com/', 'https://www.e.com/', 'https://www.e.com/blog/', 'sc-domain:xe.com' );
	T::eq( 'https://www.e.com/blog/', Rows::property( $list, 'https://www.e.com/blog' ) );
	T::eq( 'sc-domain:e.com', Rows::property( array_merge( $list, array( 'sc-domain:e.com' ) ), 'https://www.e.com/' ) );
	T::eq( '', Rows::property( array( 'http://e.com/', 'sc-domain:xe.com' ), 'https://e.com/' ), 'another protocol or domain' );
} );

test( 'Search stats rows', function () {
	$google = Rows::google(
		array(
			array( 'keys' => array( 'https://e.com/a/' ), 'clicks' => 3, 'impressions' => 30, 'position' => 2 ),
			array( 'keys' => array( 'https://e.com/a/#x' ), 'clicks' => 1, 'impressions' => 10, 'position' => 6 ),
			array( 'keys' => array( 'https://x.com/a/' ), 'clicks' => 9, 'impressions' => 9, 'position' => 1 ),
		),
		'https://e.com/'
	);
	T::eq( array( '/a/' => array( 4, 40, 3.0 ) ), $google );

	$now  = 1800000000;
	$week = static fn( int $ago, int $clicks, int $position ): array => array( 'Query' => 'https://e.com/b/', 'Clicks' => $clicks, 'Impressions' => 10, 'AvgImpressionPosition' => $position, 'Date' => '/Date(' . ( $now - $ago * 86400 ) . '000-0700)/' );
	$bing = Rows::bing( array( $week( 5, 1, 4 ), $week( 12, 2, 8 ), $week( 26, 4, -1 ), $week( 33, 8, 1 ), array() ), 'https://e.com/', $now );
	T::eq( array( '/b/' => array( 7, 30, 6.0 ) ), $bing, 'four weeks up to the newest' );
	T::eq( array(), Rows::bing( array( $week( 60, 1, 1 ) ), 'https://e.com/', $now ), 'only old data' );

	T::eq( array( '/a/', '/b/' ), array_keys( Rows::table( $google, $bing, 'google_clicks' ) ) );
	T::eq( array( '/b/', '/a/' ), array_keys( Rows::table( $google, $bing, 'bing_position' ) ), 'no position goes last' );
} );
