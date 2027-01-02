<?php
/**
 * Yoast SEO (free and Premium redirects).
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Yoast extends MetaSource {

	public function id(): string {
		return 'yoast';
	}

	public function label(): string {
		return 'Yoast SEO';
	}

	public function folders(): array {
		return array( 'wordpress-seo', 'wordpress-seo-premium', 'wpseo-local', 'wpseo-news', 'wpseo-video', 'wpseo-woocommerce' );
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
			$f    = $all[ $id ] ?? array();
			$text = static fn ( string $key ): string => Variables::convert( (string) ( $f[ $key ] ?? '' ), 'yoast' );
			$lost = array_merge( Variables::dropped( (string) ( $f['wpseo_title'] ?? '' ), 'yoast' ), Variables::dropped( (string) ( $f['wpseo_desc'] ?? '' ), 'yoast' ) );
			if ( ! empty( $f['wpseo_focuskw'] ) ) {
				$lost[] = 'focus keyword';
			}
			$out[ $id ] = array(
				'title'          => $text( 'wpseo_title' ),
				'description'    => $text( 'wpseo_desc' ),
				'canonical'      => trim( (string) ( $f['wpseo_canonical'] ?? '' ) ),
				'noindex'        => 'noindex' === ( $f['wpseo_noindex'] ?? '' ),
				'nofollow'       => false,
				'og_title'       => $text( 'wpseo_opengraph-title' ),
				'og_description' => $text( 'wpseo_opengraph-description' ),
				'og_image'       => trim( (string) ( $f['wpseo_opengraph-image'] ?? '' ) ),
				'unsupported'    => array_values( array_unique( $lost ) ),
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
		$values += self::templates( $titles );
		$wpseo   = (array) get_option( 'wpseo', array() );
		$values += SiteLinks::verification(
			array(
				'google'    => $wpseo['googleverify'] ?? '',
				'bing'      => $wpseo['msverify'] ?? '',
				'pinterest' => $social['pinterestverify'] ?? '',
				'yandex'    => $wpseo['yandexverify'] ?? '',
				'baidu'     => $wpseo['baiduverify'] ?? '',
				'ahrefs'    => $wpseo['ahrefsverify'] ?? '',
			)
		);
		$values += SiteLinks::profiles(
			array(
				'facebook'  => $social['facebook_site'] ?? '',
				'twitter'   => $social['twitter_site'] ?? '',
				'instagram' => $social['instagram_url'] ?? '',
				'linkedin'  => $social['linkedin_url'] ?? '',
				'pinterest' => $social['pinterest_url'] ?? '',
				'youtube'   => $social['youtube_url'] ?? '',
				'wikipedia' => $social['wikipedia_url'] ?? '',
				'mastodon'  => $social['mastodon_url'] ?? '',
				'other'     => implode( "\n", array_filter( (array) ( $social['other_social_urls'] ?? array() ), 'is_string' ) ),
			)
		);
		$values += self::local( (array) get_option( 'wpseo_local', array() ) );
		return self::knowledge(
			(string) ( $titles['company_or_person'] ?? '' ),
			(string) ( $titles['company_name'] ?? '' ),
			(string) ( $titles['company_logo'] ?? '' ),
			$values
		);
	}

	private const SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '>',
		'sc-gt'     => '<',
	);

	/**
	 * @param array<string,mixed> $titles The wpseo_titles option.
	 * @return array<string,mixed>
	 */
	public static function templates( array $titles ): array {
		if ( ! $titles ) {
			return array();
		}
		$singular     = array();
		$archives     = array();
		$descriptions = array();
		foreach ( $titles as $key => $value ) {
			if ( ! preg_match( '/^(title|metadesc)-(tax-|ptarchive-)?(.+)$/', (string) $key, $m ) ) {
				continue;
			}
			$name = $m[3];
			if ( str_ends_with( $name, '-wpseo' ) ) {
				$name = array(
					'author-wpseo'  => 'author',
					'archive-wpseo' => 'date',
				)[ $name ] ?? '';
				if ( '' === $name ) {
					continue; // Home, search and "not found" are handled below.
				}
				$m[2] = 'tax-';
			}
			$name = 'ptarchive-' === $m[2] ? 'archive:' . $name : $name;
			if ( 'metadesc' === $m[1] ) {
				$descriptions[ $name ] = $value;
			} elseif ( '' === $m[2] ) {
				$singular[ $name ] = $value;
			} else {
				$archives[ $name ] = $value;
			}
		}
		$general = array(
			'home'   => $titles['title-home-wpseo'] ?? '',
			'search' => $titles['title-search-wpseo'] ?? '',
			'404'    => $titles['title-404-wpseo'] ?? '',
		);
		return Templates::separator( self::SEPARATORS[ (string) ( $titles['separator'] ?? 'sc-dash' ) ] ?? '' )
			+ Templates::build( 'yoast', Templates::static_front( $general, $singular['page'] ?? '' ), $singular, $archives, $descriptions );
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
