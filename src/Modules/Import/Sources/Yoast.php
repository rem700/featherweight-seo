<?php
/**
 * Yoast SEO (free and Premium redirects).
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

use Featherweight\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Yoast extends MetaSource {

	public function id(): string {
		return 'yoast';
	}

	public function label(): string {
		return 'Yoast SEO';
	}

	protected function keys(): array {
		return array(
			'title'          => '_yoast_wpseo_title',
			'description'    => '_yoast_wpseo_metadesc',
			'canonical'      => '_yoast_wpseo_canonical',
			'og_title'       => '_yoast_wpseo_opengraph-title',
			'og_description' => '_yoast_wpseo_opengraph-description',
			'og_image'       => '_yoast_wpseo_opengraph-image',
			'focus_keyword'  => '_yoast_wpseo_focuskw',
		);
	}

	protected function robots_keys(): array {
		return array( '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_meta-robots-nofollow' );
	}

	protected function unsupported_keys(): array {
		return array(
			'additional focus keywords' => '_yoast_wpseo_focuskeywords',
		);
	}

	protected function robots( array $meta ): array {
		return array(
			'noindex'  => '1' === (string) $meta['_yoast_wpseo_meta-robots-noindex'],
			'nofollow' => '1' === (string) $meta['_yoast_wpseo_meta-robots-nofollow'],
		);
	}

	/**
	 * Yoast keeps term data in one option: [taxonomy][term_id] => fields.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function term_option(): array {
		$out = array();
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			foreach ( is_array( $terms ) ? $terms : array() as $term_id => $fields ) {
				if ( is_array( $fields ) ) {
					$out[ (int) $term_id ] = $fields;
				}
			}
		}
		ksort( $out );
		return $out;
	}

	public function term_ids( int $after, int $limit ): array {
		$ids = array_filter(
			array_keys( self::term_option() ),
			static function ( int $id ) use ( $after ): bool {
				return $id > $after;
			}
		);
		return array_slice( array_values( $ids ), 0, $limit );
	}

	public function terms( array $ids ): array {
		$all = self::term_option();
		$out = array();
		foreach ( $ids as $id ) {
			$f          = $all[ $id ] ?? array();
			$out[ $id ] = array(
				'title'       => \Featherweight\SEO\Modules\Import\Variables::convert( (string) ( $f['wpseo_title'] ?? '' ), 'yoast' ),
				'description' => \Featherweight\SEO\Modules\Import\Variables::convert( (string) ( $f['wpseo_desc'] ?? '' ), 'yoast' ),
				'canonical'   => trim( (string) ( $f['wpseo_canonical'] ?? '' ) ),
				'noindex'     => 'noindex' === ( $f['wpseo_noindex'] ?? '' ),
				'nofollow'    => false,
				'unsupported' => ! empty( $f['wpseo_focuskw'] ) ? array( 'focus keyword' ) : array(),
			);
		}
		return $out;
	}

	public function redirects(): array {
		$out = array();
		foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
			if ( ! is_array( $r ) || empty( $r['origin'] ) ) {
				continue;
			}
			$out[] = array(
				'source' => (string) $r['origin'],
				'target' => (string) ( $r['url'] ?? '' ),
				'code'   => (int) ( $r['type'] ?? 301 ),
				'regex'  => 'regex' === ( $r['format'] ?? 'plain' ),
			);
		}
		return $out;
	}

	public function settings(): array {
		$titles = (array) get_option( 'wpseo_titles', array() );
		$social = (array) get_option( 'wpseo_social', array() );
		$values = array();
		if ( ! empty( $social['twitter_site'] ) ) {
			$values['twitter_site'] = (string) $social['twitter_site'];
		}
		if ( ! empty( $social['og_default_image'] ) ) {
			$values['og_default_image'] = (string) $social['og_default_image'];
		}
		if ( ! empty( $titles['metadesc-home-wpseo'] ) ) {
			$values['description_home'] = Variables::convert( (string) $titles['metadesc-home-wpseo'], 'yoast' );
		}
		$values += self::noindex( $titles );
		$values += self::local( (array) get_option( 'wpseo_local', array() ) );
		return self::knowledge(
			(string) ( $titles['company_or_person'] ?? '' ),
			(string) ( $titles['company_name'] ?? '' ),
			(string) ( $titles['company_logo'] ?? '' ),
			$values
		);
	}

	/**
	 * Whole kinds of pages hidden from search.
	 *
	 * @param array<string,mixed> $titles The wpseo_titles option.
	 * @return array<string,mixed>
	 */
	public static function noindex( array $titles ): array {
		$out   = array();
		$types = array();
		foreach ( $titles as $key => $value ) {
			if ( 'noindex-author-wpseo' === $key ) {
				$out['noindex_author'] = (bool) $value;
			} elseif ( 'noindex-archive-wpseo' === $key ) {
				$out['noindex_date'] = (bool) $value;
			} elseif ( $value && ! str_ends_with( (string) $key, '-wpseo' ) && preg_match( '/^noindex-(tax-|ptarchive-)?(.+)$/', (string) $key, $m ) ) {
				$types[] = ( 'ptarchive-' === $m[1] ? 'archive:' : '' ) . sanitize_key( $m[2] );
			}
		}
		return $out + LocalData::noindex_types( $types );
	}

	/**
	 * Yoast Local SEO add-on (single location), stored in the wpseo_local option.
	 *
	 * @param array<string,mixed> $o
	 * @return array<string,mixed>
	 */
	public static function local( array $o ): array {
		if ( empty( $o['business_type'] ) && empty( $o['location_address'] ) && empty( $o['location_phone'] ) ) {
			return array();
		}
		$hours = array();
		if ( empty( $o['hide_opening_hours'] ) || 'on' !== $o['hide_opening_hours'] ) {
			foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
				if ( ! empty( $o['open_247'] ) && 'on' === $o['open_247'] ) {
					$hours[] = array(
						'day'    => $day,
						'opens'  => '00:00',
						'closes' => '23:59',
					);
					continue;
				}
				$from = (string) ( $o[ 'opening_hours_' . $day . '_from' ] ?? '' );
				$to   = (string) ( $o[ 'opening_hours_' . $day . '_to' ] ?? '' );
				if ( 'closed' !== strtolower( $from ) && '' !== $from && '' !== $to ) {
					$hours[] = array(
						'day'    => $day,
						'opens'  => $from,
						'closes' => $to,
					);
				}
			}
		}
		$street = trim( (string) ( $o['location_address'] ?? '' ) . ' ' . (string) ( $o['location_address_2'] ?? '' ) );
		return LocalData::build(
			(string) ( $o['business_type'] ?? '' ),
			array(
				'street'      => $street,
				'city'        => $o['location_city'] ?? '',
				'region'      => $o['location_state'] ?? '',
				'postal'      => $o['location_zipcode'] ?? '',
				'country'     => $o['location_country'] ?? '',
				'phone'       => $o['location_phone'] ?? '',
				'email'       => $o['location_email'] ?? '',
				'price_range' => $o['location_price_range'] ?? '',
				'lat'         => $o['location_coords_lat'] ?? '',
				'lng'         => $o['location_coords_long'] ?? '',
			),
			$hours
		);
	}
}
