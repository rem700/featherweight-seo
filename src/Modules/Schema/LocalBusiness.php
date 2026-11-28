<?php
/**
 * LocalBusiness node: address, phone, geo and opening hours.
 * Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Schema;

defined( 'ABSPATH' ) || exit;

final class LocalBusiness {

	/** LocalBusiness subtypes offered in settings (all are Schema.org types). */
	const SUBTYPES = array(
		'LocalBusiness',
		'Florist',
		'Store',
		'ClothingStore',
		'ElectronicsStore',
		'GroceryStore',
		'HomeAndConstructionBusiness',
		'Restaurant',
		'CafeOrCoffeeShop',
		'Bakery',
		'BarOrPub',
		'BeautySalon',
		'HairSalon',
		'HealthAndBeautyBusiness',
		'Dentist',
		'MedicalClinic',
		'AutoRepair',
		'LodgingBusiness',
		'Hotel',
		'LegalService',
		'AccountingService',
		'RealEstateAgent',
		'ProfessionalService',
		'SportsActivityLocation',
		'TravelAgency',
	);

	const DAYS = array(
		'mo' => 'Monday',
		'tu' => 'Tuesday',
		'we' => 'Wednesday',
		'th' => 'Thursday',
		'fr' => 'Friday',
		'sa' => 'Saturday',
		'su' => 'Sunday',
	);

	public static function subtype( string $type ): string {
		return in_array( $type, self::SUBTYPES, true ) ? $type : 'LocalBusiness';
	}

	/**
	 * Add LocalBusiness properties to an organization node.
	 *
	 * @param array<string,mixed> $node  Node with @type, @id, name, url.
	 * @param array<string,mixed> $local Settings: subtype, street, city, region, postal, country, phone, email, price_range, hours, lat, lng.
	 * @return array<string,mixed>
	 */
	public static function apply( array $node, array $local ): array {
		$node['@type'] = self::subtype( (string) ( $local['subtype'] ?? '' ) );

		$address = array_filter(
			array(
				'streetAddress'   => (string) ( $local['street'] ?? '' ),
				'addressLocality' => (string) ( $local['city'] ?? '' ),
				'addressRegion'   => (string) ( $local['region'] ?? '' ),
				'postalCode'      => (string) ( $local['postal'] ?? '' ),
				'addressCountry'  => strtoupper( (string) ( $local['country'] ?? '' ) ),
			),
			'strlen'
		);
		if ( $address ) {
			$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
		}

		foreach ( array( 'phone' => 'telephone', 'email' => 'email', 'price_range' => 'priceRange' ) as $key => $prop ) {
			if ( ! empty( $local[ $key ] ) ) {
				$node[ $prop ] = (string) $local[ $key ];
			}
		}

		$lat = trim( (string) ( $local['lat'] ?? '' ) );
		$lng = trim( (string) ( $local['lng'] ?? '' ) );
		if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $lat,
				'longitude' => (float) $lng,
			);
		}

		$hours = self::parse_hours( (string) ( $local['hours'] ?? '' ) );
		if ( $hours ) {
			$node['openingHoursSpecification'] = $hours;
		}

		// The logo of a business also serves as its image.
		if ( isset( $node['logo'] ) && ! isset( $node['image'] ) ) {
			$node['image'] = array( '@id' => $node['logo']['@id'] );
		}

		return $node;
	}

	/**
	 * Parse opening hours, one rule per line:
	 *   "Mo-Fr 09:00-18:00", "Sa 10:00-16:00", "Mo,We,Fr 08:00-12:00", "Su closed".
	 * Lines that cannot be parsed and "closed" days are skipped.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function parse_hours( string $text ): array {
		$out   = array();
		$keys  = array_keys( self::DAYS );
		$lines = preg_split( '/\r\n|\r|\n/', $text ) ?: array();
		foreach ( $lines as $line ) {
			if ( ! preg_match( '/^\s*([A-Za-z,\-\s]+?)\s+(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})\s*$/u', $line, $m ) ) {
				continue;
			}
			$days = array();
			foreach ( explode( ',', strtolower( str_replace( ' ', '', $m[1] ) ) ) as $part ) {
				if ( preg_match( '/^([a-z]{2})-([a-z]{2})$/', $part, $r ) && isset( self::DAYS[ $r[1] ], self::DAYS[ $r[2] ] ) ) {
					$from = (int) array_search( $r[1], $keys, true );
					$to   = (int) array_search( $r[2], $keys, true );
					$count = ( $to - $from + 7 ) % 7 + 1;
					for ( $i = 0; $i < $count; $i++ ) {
						$days[] = self::DAYS[ $keys[ ( $from + $i ) % 7 ] ];
					}
				} elseif ( isset( self::DAYS[ $part ] ) ) {
					$days[] = self::DAYS[ $part ];
				}
			}
			if ( ! $days ) {
				continue;
			}
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_values( array_unique( $days ) ),
				'opens'     => self::time( $m[2] ),
				'closes'    => self::time( $m[3] ),
			);
		}
		return $out;
	}

	private static function time( string $t ): string {
		list( $h, $min ) = explode( ':', $t );
		return sprintf( '%02d:%02d', (int) $h, (int) $min );
	}
}
