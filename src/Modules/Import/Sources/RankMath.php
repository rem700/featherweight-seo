<?php
/**
 * Rank Math SEO.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class RankMath extends MetaSource {

	public function id(): string {
		return 'rankmath';
	}

	public function label(): string {
		return 'Rank Math';
	}

	public function folders(): array {
		return array( 'seo-by-rank-math', 'seo-by-rank-math-pro' );
	}

	protected function keys(): array {
		return array(
			'title'          => 'rank_math_title',
			'description'    => 'rank_math_description',
			'canonical'      => 'rank_math_canonical_url',
			'og_title'       => 'rank_math_facebook_title',
			'og_description' => 'rank_math_facebook_description',
			'og_image'       => 'rank_math_facebook_image',
			'focus_keyword'  => 'rank_math_focus_keyword',
		);
	}

	protected function robots_keys(): array {
		return array( 'rank_math_robots' );
	}

	protected function unsupported_keys(): array {
		return array();
	}

	protected function robots( array $meta ): array {
		$robots = $meta['rank_math_robots'];
		$robots = is_array( $robots ) ? array_map( 'strval', $robots ) : array();
		return array(
			'noindex'  => in_array( 'noindex', $robots, true ),
			'nofollow' => in_array( 'nofollow', $robots, true ),
		);
	}

	/**
	 * Decode the serialized "sources" column without ever creating objects,
	 * so a tampered row cannot trigger PHP object injection.
	 *
	 * @param mixed $raw
	 * @return array<int,array<string,mixed>>
	 */
	public static function decode_sources( $raw ): array {
		if ( is_array( $raw ) ) {
			$value = $raw;
		} elseif ( is_string( $raw ) && preg_match( '/^a:\d+:\{/', trim( $raw ) ) ) {
			$value = @unserialize( trim( $raw ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		} else {
			$value = null;
		}
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	public function redirects(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time import from another plugin's table.
			return array();
		}
		$rows = (array) $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$table} WHERE status = 'active'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table name; one-time import.
		$out  = array();
		foreach ( $rows as $row ) {
			foreach ( self::decode_sources( $row['sources'] ) as $src ) {
				if ( empty( $src['pattern'] ) ) {
					continue;
				}
				$out[] = array(
					'source' => (string) $src['pattern'],
					'target' => (string) $row['url_to'],
					'code'   => (int) $row['header_code'],
					'regex'  => 'exact' !== ( $src['comparison'] ?? 'exact' ),
				);
			}
		}
		return $out;
	}

	public function settings(): array {
		$titles = (array) get_option( 'rank-math-options-titles', array() );
		$values = array();
		if ( ! empty( $titles['twitter_author_names'] ) ) {
			$values['twitter_site'] = (string) $titles['twitter_author_names'];
		}
		if ( ! empty( $titles['open_graph_image'] ) ) {
			$values['og_default_image'] = (string) $titles['open_graph_image'];
		}
		$exclude = array();
		foreach ( (array) get_option( 'rank-math-options-sitemap', array() ) as $key => $value ) {
			if ( 'off' === $value && preg_match( '/^(?:pt|tax)_(.+)_sitemap$/', (string) $key, $m ) ) {
				$exclude[] = sanitize_key( $m[1] );
			}
		}
		if ( $exclude ) {
			$values['sitemap_exclude'] = $exclude;
		}
		if ( ! empty( $titles['homepage_description'] ) ) {
			$values['description_home'] = Variables::convert( (string) $titles['homepage_description'], 'rankmath' );
		}
		$values += self::noindex( $titles );
		$values += self::templates( $titles );
		$general = (array) get_option( 'rank-math-options-general', array() );
		$values += SiteLinks::verification(
			array(
				'google'    => $general['google_verify'] ?? '',
				'bing'      => $general['bing_verify'] ?? '',
				'pinterest' => $general['pinterest_verify'] ?? '',
				'yandex'    => $general['yandex_verify'] ?? '',
				'baidu'     => $general['baidu_verify'] ?? '',
				'norton'    => $general['norton_verify'] ?? '',
				'custom'    => $general['custom_webmaster_tags'] ?? '',
			)
		);
		$values += SiteLinks::profiles(
			array(
				'facebook' => $titles['social_url_facebook'] ?? '',
				'twitter'  => $titles['twitter_author_names'] ?? '',
				'other'    => $titles['social_additional_profiles'] ?? '',
			)
		);
		$values += self::local( $titles );
		return self::knowledge(
			(string) ( $titles['knowledgegraph_type'] ?? '' ),
			(string) ( $titles['knowledgegraph_name'] ?? '' ),
			(string) ( $titles['knowledgegraph_logo'] ?? '' ),
			$values
		);
	}

	/**
	 * @param array<string,mixed> $titles The rank-math-options-titles option.
	 * @return array<string,mixed>
	 */
	public static function templates( array $titles ): array {
		$singular     = array();
		$archives     = array(
			'author' => $titles['author_archive_title'] ?? '',
			'date'   => $titles['date_archive_title'] ?? '',
		);
		$descriptions = array(
			'author' => $titles['author_archive_description'] ?? '',
			'date'   => $titles['date_archive_description'] ?? '',
		);
		foreach ( $titles as $key => $value ) {
			if ( ! preg_match( '/^(pt|tax)_(.+?)(_archive)?_(title|description)$/', (string) $key, $m ) ) {
				continue;
			}
			$name = '' !== $m[3] ? 'archive:' . $m[2] : $m[2];
			if ( 'description' === $m[4] ) {
				$descriptions[ $name ] = $value;
			} elseif ( 'pt' === $m[1] && '' === $m[3] ) {
				$singular[ $name ] = $value;
			} else {
				$archives[ $name ] = $value;
			}
		}
		$general = array(
			'home'   => $titles['homepage_title'] ?? '',
			'search' => $titles['search_title'] ?? '',
			'404'    => $titles['404_title'] ?? '',
		);
		return Templates::separator( $titles['title_separator'] ?? '' )
			+ Templates::build( 'rankmath', Templates::static_front( $general, $singular['page'] ?? '' ), $singular, $archives, $descriptions );
	}

	/**
	 * Whole kinds of pages hidden from search. A post type's rule also covers its archive there.
	 *
	 * @param array<string,mixed> $titles The rank-math-options-titles option.
	 * @return array<string,mixed>
	 */
	public static function noindex( array $titles ): array {
		$hidden = static fn( string $key ): bool => in_array( 'noindex', (array) ( $titles[ $key ] ?? array() ), true );
		$on     = static fn( string $key ): bool => in_array( $titles[ $key ] ?? '', array( 'on', '1', 1, true ), true );
		$out    = array();
		$types  = array();
		if ( isset( $titles['author_custom_robots'] ) ) {
			$out['noindex_author'] = $on( 'author_custom_robots' ) && $hidden( 'author_robots' );
		}
		if ( isset( $titles['date_archive_robots'] ) || isset( $titles['disable_date_archives'] ) ) {
			$out['noindex_date'] = $on( 'disable_date_archives' ) || $hidden( 'date_archive_robots' );
		}
		if ( $on( 'noindex_archive_subpages' ) ) {
			$out['noindex_paged'] = true;
		}
		foreach ( array_keys( $titles ) as $key ) {
			if ( preg_match( '/^(pt|tax)_(.+)_custom_robots$/', (string) $key, $m ) && $on( (string) $key ) && $hidden( $m[1] . '_' . $m[2] . '_robots' ) ) {
				$types[] = sanitize_key( $m[2] );
				if ( 'pt' === $m[1] && ! in_array( $m[2], array( 'post', 'page', 'attachment' ), true ) ) {
					$types[] = 'archive:' . sanitize_key( $m[2] );
				}
			}
		}
		return $out + LocalData::noindex_types( $types );
	}

	/**
	 * Local SEO module: "company" with a business type other than plain Organization.
	 *
	 * @param array<string,mixed> $titles The rank-math-options-titles option.
	 * @return array<string,mixed>
	 */
	public static function local( array $titles ): array {
		$type = (string) ( $titles['local_business_type'] ?? '' );
		if ( 'company' !== ( $titles['knowledgegraph_type'] ?? '' ) || '' === $type || 'Organization' === $type ) {
			return array();
		}
		$address = is_array( $titles['local_address'] ?? null ) ? $titles['local_address'] : array();
		$phone   = '';
		foreach ( (array) ( $titles['phone_numbers'] ?? array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['number'] ) ) {
				$phone = (string) $row['number'];
				break;
			}
		}
		$geo   = array_map( 'trim', explode( ',', (string) ( $titles['geo'] ?? '' ) ) );
		$hours = array();
		foreach ( (array) ( $titles['opening_hours'] ?? array() ) as $row ) {
			$range = is_array( $row ) ? explode( '-', (string) ( $row['time'] ?? '' ) ) : array();
			if ( 2 === count( $range ) ) {
				$hours[] = array(
					'day'    => (string) $row['day'],
					'opens'  => $range[0],
					'closes' => $range[1],
				);
			}
		}
		return LocalData::build(
			$type,
			array(
				'street'      => trim( ( $address['streetAddress'] ?? '' ) ),
				'city'        => $address['addressLocality'] ?? '',
				'region'      => $address['addressRegion'] ?? '',
				'postal'      => $address['postalCode'] ?? '',
				'country'     => $address['addressCountry'] ?? '',
				'phone'       => $phone,
				'email'       => $titles['email'] ?? '',
				'price_range' => $titles['price_range'] ?? '',
				'lat'         => $geo[0],
				'lng'         => $geo[1] ?? '',
			),
			$hours
		);
	}
}
