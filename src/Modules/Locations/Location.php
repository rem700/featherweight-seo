<?php
/**
 * One business location: cleaning, map links and markup. Unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Locations;

use Featherweight\SEO\Modules\Schema\LocalBusiness;

defined( 'ABSPATH' ) || exit;

final class Location {

	/** Half of the map's width and height in degrees; about 500 m around the marker. */
	private const MAP_SPAN = 0.005;

	/**
	 * @return array<string,string>
	 */
	public static function defaults(): array {
		return array_fill_keys( array( 'subtype', 'street', 'city', 'region', 'postal', 'country', 'phone', 'email', 'price_range', 'hours', 'lat', 'lng' ), '' );
	}

	/**
	 * Coordinates as numbers, or null when they are missing or impossible.
	 *
	 * @param array<string,string> $data
	 * @return array{0:float,1:float}|null
	 */
	public static function coordinates( array $data ): ?array {
		$lat = str_replace( ',', '.', trim( $data['lat'] ?? '' ) );
		$lng = str_replace( ',', '.', trim( $data['lng'] ?? '' ) );
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( (float) $lat ) > 90 || abs( (float) $lng ) > 180 ) {
			return null;
		}
		return array( (float) $lat, (float) $lng );
	}

	/**
	 * One-line address in the order street, postal code and city, region, country.
	 *
	 * @param array<string,string> $data
	 */
	public static function address( array $data ): string {
		$city = trim( ( $data['postal'] ?? '' ) . ' ' . ( $data['city'] ?? '' ) );
		return implode( ', ', array_filter( array( $data['street'] ?? '', $city, $data['region'] ?? '', strtoupper( $data['country'] ?? '' ) ), static fn( string $v ): bool => '' !== $v ) );
	}

	/**
	 * OpenStreetMap page for an iframe, or empty without coordinates. Needs no API key.
	 *
	 * @param array<string,string> $data
	 */
	public static function map_url( array $data ): string {
		$point = self::coordinates( $data );
		if ( ! $point ) {
			return '';
		}
		$number = static fn( float $v ): string => number_format( $v, 6, '.', '' );
		$box    = array( $point[1] - self::MAP_SPAN * 2, $point[0] - self::MAP_SPAN, $point[1] + self::MAP_SPAN * 2, $point[0] + self::MAP_SPAN );
		return 'https://www.openstreetmap.org/export/embed.html?bbox=' . implode( '%2C', array_map( $number, $box ) ) . '&layer=mapnik&marker=' . $number( $point[0] ) . '%2C' . $number( $point[1] );
	}

	/**
	 * Link that opens the place in the visitor's map app, or empty.
	 *
	 * @param array<string,string> $data
	 */
	public static function directions_url( array $data ): string {
		$point = self::coordinates( $data );
		$query = $point ? $point[0] . ',' . $point[1] : self::address( $data );
		return '' === $query ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query );
	}

	/**
	 * Schema.org node, or an empty array when there is no address.
	 *
	 * @param array<string,string> $data
	 * @param string               $parent_id The organization's @id in the same graph, '' when it has none.
	 * @return array<string,mixed>
	 */
	public static function node( array $data, int $id, string $name, string $page_url, string $parent_id ): array {
		if ( '' === $name || '' === self::address( $data ) ) {
			return array();
		}
		$point = self::coordinates( $data );
		if ( $point ) {
			$data['lat'] = (string) $point[0];
			$data['lng'] = (string) $point[1];
		}
		$node = LocalBusiness::apply(
			array(
				'@type' => 'LocalBusiness',
				'@id'   => $page_url . '#location-' . $id,
				'name'  => $name,
				'url'   => $page_url,
			),
			$data
		);
		if ( '' !== $parent_id ) {
			$node['parentOrganization'] = array( '@id' => $parent_id );
		}
		return $node;
	}

	/**
	 * Opening hours for people, e.g. "Mon–Fri 09:00–18:00".
	 *
	 * @param array<string,string> $day_names English day name => short local name.
	 * @return string[]
	 */
	public static function hours( string $hours, array $day_names ): array {
		$order = array_values( LocalBusiness::DAYS );
		$lines = array();
		foreach ( LocalBusiness::parse_hours( $hours ) as $rule ) {
			$days = array_map( static fn( string $day ): int => (int) array_search( $day, $order, true ), $rule['dayOfWeek'] );
			sort( $days );
			$parts = array();
			$start = null;
			foreach ( $days as $i => $day ) {
				$start = $start ?? $day;
				if ( ( $days[ $i + 1 ] ?? -1 ) === $day + 1 ) {
					continue;
				}
				$from    = $day_names[ $order[ $start ] ] ?? $order[ $start ];
				$to      = $day_names[ $order[ $day ] ] ?? $order[ $day ];
				$parts[] = $start === $day ? $from : $from . ( $day - $start > 1 ? '–' : ', ' ) . $to;
				$start   = null;
			}
			$lines[] = implode( ', ', $parts ) . ' ' . $rule['opens'] . '–' . $rule['closes'];
		}
		return $lines;
	}
}
