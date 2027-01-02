<?php
/**
 * Shared helper that turns another plugin's local business settings into ours.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

use Featherweight\SEO\Modules\Schema\LocalBusiness;
use Featherweight\SEO\Options;

defined( 'ABSPATH' ) || exit;

final class LocalData {

	public const FIELDS = array( 'street', 'city', 'region', 'postal', 'country', 'phone', 'email', 'price_range', 'lat', 'lng' );

	/**
	 * @param string                                                  $type   Business type from the source plugin (schema.org name).
	 * @param array<string,mixed>                                     $fields Keys from self::FIELDS.
	 * @param array<int,array{day:string,opens:string,closes:string}> $hours
	 * @return array<string,mixed> Settings to merge, or an empty array when the source has no local business data.
	 */
	public static function build( string $type, array $fields, array $hours = array() ): array {
		$local = Options::defaults()['local'];
		foreach ( self::FIELDS as $key ) {
			$local[ $key ] = trim( (string) ( $fields[ $key ] ?? '' ) );
		}
		$local['subtype'] = self::subtype( $type );
		$local['hours']   = LocalBusiness::format_hours( $hours );

		$has_data = '' !== $local['street'] || '' !== $local['city'] || '' !== $local['phone'] || '' !== $local['hours'];
		if ( 'LocalBusiness' === $local['subtype'] && '' === trim( $type ) && ! $has_data ) {
			return array();
		}
		return array(
			'knowledge_type' => 'LocalBusiness',
			'local'          => $local,
		);
	}

	/**
	 * Setting with the post types, taxonomies and "archive:{post type}" names hidden from search.
	 *
	 * @param string[] $types
	 * @return array<string,string[]>
	 */
	public static function noindex_types( array $types ): array {
		$types = array_values( array_unique( array_diff( $types, array( '', 'archive:' ) ) ) );
		return $types ? array( 'noindex_types' => $types ) : array();
	}

	/**
	 * Match a type name case-insensitively against the types we support.
	 */
	public static function subtype( string $type ): string {
		$type = strtolower( trim( $type ) );
		foreach ( LocalBusiness::SUBTYPES as $known ) {
			if ( strtolower( $known ) === $type ) {
				return $known;
			}
		}
		return 'LocalBusiness';
	}

	/**
	 * Read a JSON string or an array option.
	 *
	 * @param mixed $value
	 * @return array<string,mixed>
	 */
	public static function decode( $value ): array {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Fetch a nested value by dot path.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function dig( array $data, string $path, mixed $fallback = '' ): mixed {
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $data ) || ! array_key_exists( $part, $data ) ) {
				return $fallback;
			}
			$data = $data[ $part ];
		}
		return $data;
	}
}
