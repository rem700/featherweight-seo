<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\Locations\Location;

test( 'Location address, map and directions', function () {
	$data = array( 'street' => 'Fő utca 1', 'postal' => '1011', 'city' => 'Budapest', 'region' => '', 'country' => 'hu', 'lat' => '47,5', 'lng' => '19.04' );
	T::eq( 'Fő utca 1, 1011 Budapest, HU', Location::address( $data ) );
	T::eq( array( 47.5, 19.04 ), Location::coordinates( $data ), 'decimal comma' );
	T::eq( 'https://www.openstreetmap.org/export/embed.html?bbox=19.030000%2C47.495000%2C19.050000%2C47.505000&layer=mapnik&marker=47.500000%2C19.040000', Location::map_url( $data ) );
	T::eq( 'https://www.google.com/maps/search/?api=1&query=47.5%2C19.04', Location::directions_url( $data ) );
	T::eq( null, Location::coordinates( array( 'lat' => '95', 'lng' => '1' ) ) );
	T::eq( '', Location::map_url( array( 'lat' => '', 'lng' => '' ) ) );
	T::eq( '', Location::directions_url( array() ) );
} );

test( 'Location node and readable hours', function () {
	$data = array( 'subtype' => 'Florist', 'city' => 'Budapest', 'hours' => "Mo-Fr 09:00-18:00\nSa,Su 10:00-14:00\nMo,We,Fr 19:00-20:00", 'lat' => '47,5', 'lng' => '19' );
	$node = Location::node( $data, 7, 'Shop', 'https://e.com/shop/', 'https://e.com/#organization' );
	T::eq( 'Florist', $node['@type'] );
	T::eq( 'https://e.com/shop/#location-7', $node['@id'] );
	T::eq( 47.5, $node['geo']['latitude'] );
	T::eq( array( '@id' => 'https://e.com/#organization' ), $node['parentOrganization'] );
	T::eq( array(), Location::node( array(), 7, 'Shop', '', '' ), 'no address' );
	T::eq( array( 'Mon–Fri 09:00–18:00', 'Saturday, Sunday 10:00–14:00', 'Mon, Wednesday, Fri 19:00–20:00' ), Location::hours( $data['hours'], array( 'Monday' => 'Mon', 'Friday' => 'Fri' ) ) );
} );
