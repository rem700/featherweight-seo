<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Import\Sources\Aioseo;
use Featherweight\SEO\Modules\Import\Sources\LocalData;
use Featherweight\SEO\Modules\Import\Sources\RankMath;
use Featherweight\SEO\Modules\Import\Sources\Seopress;
use Featherweight\SEO\Modules\Import\Sources\Yoast;
use Featherweight\SEO\Modules\Schema\LocalBusiness;
use Featherweight\SEO\Modules\Sitemap\SitemapModule;
use Featherweight\SEO\Plugin;
use Featherweight\SEO\Rewrites;

test( 'Opening hours are written back as compact lines', function () {
	$rows = array();
	foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ) as $day ) {
		$rows[] = array( 'day' => $day, 'opens' => '09:00', 'closes' => '20:00' );
	}
	$rows[] = array( 'day' => 'Sunday', 'opens' => '10:00', 'closes' => '16:00' );
	$text   = LocalBusiness::format_hours( $rows );
	T::eq( "Mo-Sa 09:00-20:00\nSu 10:00-16:00", $text );
	T::eq( 2, count( LocalBusiness::parse_hours( $text ) ), 'round trip' );

	$split = LocalBusiness::format_hours(
		array(
			array( 'day' => 'mo', 'opens' => '9:00', 'closes' => '13:00' ),
			array( 'day' => 'mo', 'opens' => '14:00', 'closes' => '18:00' ),
			array( 'day' => 'we', 'opens' => '9:00 am', 'closes' => '6:30 pm' ),
			array( 'day' => 'xx', 'opens' => '9:00', 'closes' => '18:00' ),
			array( 'day' => 'fr', 'opens' => 'closed', 'closes' => '' ),
		)
	);
	T::eq( "Mo 09:00-13:00\nMo 14:00-18:00\nWe 09:00-18:30", $split, 'lunch break, am/pm, junk skipped' );
	T::eq( '', LocalBusiness::format_hours( array() ) );
	T::eq( '21:30', LocalBusiness::clock( '9:30 PM' ) );
	T::eq( '00:15', LocalBusiness::clock( '12:15 am' ) );
	T::eq( '08:00', LocalBusiness::clock( '08:00:00' ) );
	T::eq( '', LocalBusiness::clock( '25:00' ) );
} );

test( 'Business types match case-insensitively', function () {
	T::eq( 'Florist', LocalData::subtype( 'florist' ) );
	T::eq( 'LocalBusiness', LocalData::subtype( 'Corporation' ) );
	T::eq( array(), LocalData::build( '', array() ), 'nothing to import' );
} );

test( 'Rank Math local SEO becomes a local business', function () {
	$titles = array(
		'knowledgegraph_type' => 'company',
		'local_business_type' => 'Florist',
		'local_address'       => array( 'streetAddress' => '12 Garden Street', 'addressLocality' => 'Springfield', 'postalCode' => '00000', 'addressCountry' => 'US' ),
		'phone_numbers'       => array( array( 'type' => 'customer support', 'number' => '+1 555 0100' ) ),
		'email'               => 'hello@example.com',
		'price_range'         => '$$',
		'geo'                 => '47.5, 19.05',
		'opening_hours'       => array(
			array( 'day' => 'Monday', 'time' => '09:00-20:00' ),
			array( 'day' => 'Tuesday', 'time' => '09:00-20:00' ),
			array( 'day' => 'Sunday', 'time' => '10:00-16:00' ),
		),
	);
	$out = RankMath::local( $titles );
	T::eq( 'LocalBusiness', $out['knowledge_type'] );
	T::eq( 'Florist', $out['local']['subtype'] );
	T::eq( '12 Garden Street', $out['local']['street'] );
	T::eq( '+1 555 0100', $out['local']['phone'] );
	T::eq( '47.5', $out['local']['lat'] );
	T::eq( '19.05', $out['local']['lng'] );
	T::eq( "Mo-Tu 09:00-20:00\nSu 10:00-16:00", $out['local']['hours'] );

	$titles['local_business_type'] = 'Organization';
	T::eq( array(), RankMath::local( $titles ), 'plain organization is not local' );
	$titles['local_business_type'] = 'Florist';
	$titles['knowledgegraph_type'] = 'person';
	T::eq( array(), RankMath::local( $titles ), 'person is not local' );
} );

test( 'Yoast Local SEO add-on is read', function () {
	$out = Yoast::local(
		array(
			'business_type'               => 'Bakery',
			'location_address'            => 'Main St 1',
			'location_address_2'          => 'Unit 2',
			'location_city'               => 'Budapest',
			'location_country'            => 'HU',
			'location_phone'              => '+36 1 000 0000',
			'opening_hours_monday_from'   => '08:00',
			'opening_hours_monday_to'     => '17:00',
			'opening_hours_tuesday_from'  => '08:00',
			'opening_hours_tuesday_to'    => '17:00',
			'opening_hours_sunday_from'   => 'closed',
			'opening_hours_sunday_to'     => 'closed',
		)
	);
	T::eq( 'Bakery', $out['local']['subtype'] );
	T::eq( 'Main St 1 Unit 2', $out['local']['street'] );
	T::eq( 'Mo-Tu 08:00-17:00', $out['local']['hours'] );
	T::eq( array(), Yoast::local( array() ), 'no add-on' );
} );

test( 'AIOSEO and SEOPress local business data is read', function () {
	$aioseo = Aioseo::local(
		LocalData::decode(
			json_encode(
				array(
					'locations'    => array(
						'business' => array(
							'businessType' => 'HairSalon',
							'address'      => array( 'streetLine1' => 'Rose St 5', 'city' => 'Vienna', 'zipCode' => '1010', 'country' => 'AT' ),
							'contact'      => array( 'phone' => '+43 1 000', 'email' => 'a@example.com' ),
							'payment'      => array( 'priceRange' => '$$$' ),
						),
					),
					'openingHours' => array(
						'show' => true,
						'days' => array(
							'monday' => array( 'open24h' => false, 'closed' => false, 'openTime' => '10:00', 'closeTime' => '19:00' ),
							'sunday' => array( 'closed' => true ),
						),
					),
				)
			)
		)
	);
	T::eq( 'HairSalon', $aioseo['local']['subtype'] );
	T::eq( 'Rose St 5', $aioseo['local']['street'] );
	T::eq( '+43 1 000', $aioseo['local']['phone'] );
	T::eq( 'Mo 10:00-19:00', $aioseo['local']['hours'] );

	$seopress = Seopress::local(
		array(
			'seopress_local_business_type'           => 'Restaurant',
			'seopress_local_business_street_address' => 'Pier 3',
			'seopress_local_business_phone'          => '+1 555 0199',
		)
	);
	T::eq( 'Restaurant', $seopress['local']['subtype'] );
	T::eq( 'Pier 3', $seopress['local']['street'] );
} );

test( 'Old sitemap addresses go to the matching core sitemap', function () {
	$resolve = function ( string $name ): string {
		$map = array( 'post' => 'posts', 'page' => 'posts', 'category' => 'taxonomies', 'post_tag' => 'taxonomies', 'author' => 'users' );
		return $map[ $name ] ?? '';
	};
	T::eq( '/wp-sitemap-posts-page-1.xml', SitemapModule::legacy_target( '/page-sitemap.xml', $resolve ) );
	T::eq( '/wp-sitemap-posts-post-2.xml', SitemapModule::legacy_target( '/post-sitemap2.xml', $resolve ) );
	T::eq( '/wp-sitemap-posts-page-1.xml', SitemapModule::legacy_target( '/page-sitemap1.xml', $resolve ), 'SEOPress numbering' );
	T::eq( '/wp-sitemap-taxonomies-category-1.xml', SitemapModule::legacy_target( '/category-sitemap.xml', $resolve ) );
	T::eq( '/wp-sitemap-taxonomies-post_tag-1.xml', SitemapModule::legacy_target( '/post_tag-sitemap.xml', $resolve ) );
	T::eq( '/wp-sitemap-users-1.xml', SitemapModule::legacy_target( '/author-sitemap.xml', $resolve ) );
	T::eq( '/wp-sitemap.xml', SitemapModule::legacy_target( '/sitemap_index.xml', $resolve ) );
	T::eq( '/wp-sitemap.xml', SitemapModule::legacy_target( '/local-sitemap.xml', $resolve ), 'unknown or excluded' );
	T::true( SitemapModule::is_legacy_sitemap( '/sitemaps.xml' ), 'SEOPress index' );
} );

test( 'SEO plugins switching on or off are recognised', function () {
	T::true( Rewrites::is_seo_plugin( 'seo-by-rank-math/rank-math.php' ) );
	T::true( Rewrites::is_seo_plugin( 'wordpress-seo/wp-seo.php' ) );
	T::true( Rewrites::is_seo_plugin( 'wp-seopress-pro/seopress-pro.php' ) );
	T::true( ! Rewrites::is_seo_plugin( 'akismet/akismet.php' ) );
	T::true( ! Rewrites::is_seo_plugin( 'hello.php' ) );
	T::eq( 'on|', Rewrites::seo_plugin_state( array( 'akismet/akismet.php', 'featherweight-seo/featherweight-seo.php' ) ) );
	T::eq( 'on|seo-by-rank-math,wordpress-seo', Rewrites::seo_plugin_state( array( 'wordpress-seo/wp-seo.php', 'akismet/akismet.php', 'seo-by-rank-math/rank-math.php' ) ), 'sorted' );
} );

test( 'Rank Math settings keep the local business type and home description', function () {
	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
		}
	}
	$GLOBALS['fwseo_test_options']['rank-math-options-titles'] = array(
		'knowledgegraph_type'  => 'company',
		'knowledgegraph_name'  => 'Bloom & Petal',
		'local_business_type'  => 'Florist',
		'local_address'        => array( 'streetAddress' => '12 Garden Street' ),
		'homepage_description' => 'Fresh flowers in %sitename%',
	);
	$GLOBALS['fwseo_test_options']['rank-math-options-sitemap'] = array( 'tax_post_tag_sitemap' => 'off' );
	$out = ( new RankMath() )->settings();
	T::eq( 'LocalBusiness', $out['knowledge_type'], 'not reset to Organization' );
	T::eq( 'Bloom & Petal', $out['knowledge_name'] );
	T::eq( 'Florist', $out['local']['subtype'] );
	T::eq( 'Fresh flowers in %sitename%', $out['description_home'] );
	T::eq( array( 'post_tag' ), $out['sitemap_exclude'] );
	unset( $GLOBALS['fwseo_test_options']['rank-math-options-titles'], $GLOBALS['fwseo_test_options']['rank-math-options-sitemap'] );
} );

test( 'Rank Math redirect sources never unserialize objects', function () {
	$plain = serialize( array( array( 'pattern' => 'old-page', 'comparison' => 'exact' ) ) );
	T::eq( array( array( 'pattern' => 'old-page', 'comparison' => 'exact' ) ), RankMath::decode_sources( $plain ), 'array data' );
	T::eq( array(), RankMath::decode_sources( 'O:8:"stdClass":0:{}' ), 'object payload rejected' );
	$nested = RankMath::decode_sources( 'a:1:{i:0;O:8:"stdClass":0:{}}' );
	T::eq( array(), $nested, 'nested object dropped' );
	T::eq( array(), RankMath::decode_sources( 'garbage' ), 'not serialized' );
	T::eq( array(), RankMath::decode_sources( null ), 'null' );
} );

test( 'Container is built once even when requested before boot', function () {
	T::eq( true, Plugin::instance()->container() === Plugin::instance()->container() );
} );
