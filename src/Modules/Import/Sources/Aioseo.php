<?php
/**
 * All in One SEO (data lives in its own tables).
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

use Featherweight\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Aioseo implements Source {

	public function id(): string {
		return 'aioseo';
	}

	public function label(): string {
		return 'All in One SEO';
	}

	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	public function detected(): bool {
		return self::table_exists( self::table( 'aioseo_posts' ) ) && ( array() !== $this->post_ids( 0, 1 ) || array() !== $this->term_ids( 0, 1 ) );
	}

	public function post_ids( int $after, int $limit ): array {
		return $this->ids( 'aioseo_posts', 'post_id', $after, $limit );
	}

	public function posts( array $ids ): array {
		return $this->rows( 'aioseo_posts', 'post_id', $ids );
	}

	/** Term data exists only in AIOSEO Pro, in its own table. */
	public function term_ids( int $after, int $limit ): array {
		return self::table_exists( self::table( 'aioseo_terms' ) ) ? $this->ids( 'aioseo_terms', 'term_id', $after, $limit ) : array();
	}

	public function terms( array $ids ): array {
		return $this->rows( 'aioseo_terms', 'term_id', $ids );
	}

	/**
	 * @return int[]
	 */
	private function ids( string $name, string $column, int $after, int $limit ): array {
		global $wpdb;
		$table = self::table( $name );
		$sql   = "SELECT {$column} FROM {$table} WHERE {$column} > %d AND ( COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(canonical_url,'') <> '' OR COALESCE(og_title,'') <> '' OR COALESCE(og_description,'') <> '' OR robots_noindex = 1 OR robots_nofollow = 1 ) ORDER BY {$column} ASC LIMIT %d";
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $after, $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @param int[] $ids
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( string $name, string $column, array $ids ): array {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$table = self::table( $name );
		$in    = implode( ',', array_map( 'intval', $ids ) );
		$rows  = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE {$column} IN ($in)", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$unsupported = array();
			if ( ! empty( $row['keyphrases'] ) && false !== strpos( (string) $row['keyphrases'], '"keyphrase":"' ) && false === strpos( (string) $row['keyphrases'], '"keyphrase":""' ) ) {
				$unsupported[] = 'focus keyword';
			}
			$out[ (int) $row[ $column ] ] = array(
				'title'          => Variables::convert( (string) $row['title'], 'aioseo' ),
				'description'    => Variables::convert( (string) $row['description'], 'aioseo' ),
				'canonical'      => trim( (string) ( $row['canonical_url'] ?? '' ) ),
				'noindex'        => ! empty( $row['robots_noindex'] ),
				'nofollow'       => ! empty( $row['robots_nofollow'] ),
				'og_title'       => Variables::convert( (string) ( $row['og_title'] ?? '' ), 'aioseo' ),
				'og_description' => Variables::convert( (string) ( $row['og_description'] ?? '' ), 'aioseo' ),
				'og_image'       => 'custom' === ( $row['og_image_type'] ?? '' ) ? trim( (string) ( $row['og_image_custom_url'] ?? '' ) ) : '',
				'unsupported'    => $unsupported,
			);
		}
		return $out;
	}

	public function redirects(): array {
		global $wpdb;
		$table = self::table( 'aioseo_redirects' );
		if ( ! self::table_exists( $table ) ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( "SELECT source_url, target_url, type, regex FROM {$table} WHERE enabled = 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'source' => (string) $row['source_url'],
				'target' => (string) $row['target_url'],
				'code'   => (int) $row['type'],
				'regex'  => ! empty( $row['regex'] ),
			);
		}
		return $out;
	}

	public function settings(): array {
		$options = LocalData::decode( get_option( 'aioseo_options', '' ) );
		$schema  = (array) LocalData::dig( $options, 'searchAppearance.global.schema', array() );
		$values  = array();
		$desc    = (string) LocalData::dig( $options, 'searchAppearance.global.metaDescription' );
		if ( '' !== $desc ) {
			$values['description_home'] = Variables::convert( $desc, 'aioseo' );
		}
		$twitter = (string) LocalData::dig( $options, 'social.profiles.urls.twitterUrl' );
		if ( preg_match( '~(?:twitter|x)\.com/([A-Za-z0-9_]+)~', $twitter, $m ) ) {
			$values['twitter_site'] = '@' . $m[1];
		}
		$image = (string) LocalData::dig( $options, 'social.facebook.general.defaultImagePosts' );
		if ( '' !== $image ) {
			$values['og_default_image'] = $image;
		}
		$values += self::local( LocalData::decode( get_option( 'aioseo_options_localbusiness', '' ) ) );

		$type = strtolower( (string) ( $schema['siteRepresents'] ?? '' ) );
		if ( 'person' === $type ) {
			$values += array( 'knowledge_type' => 'Person' );
			$name    = (string) ( $schema['personName'] ?? '' );
			$logo    = (string) ( $schema['personLogo'] ?? '' );
		} else {
			if ( '' !== $type ) {
				$values += array( 'knowledge_type' => 'Organization' );
			}
			$name = (string) ( $schema['organizationName'] ?? '' );
			$logo = (string) ( $schema['organizationLogo'] ?? '' );
		}
		if ( '' !== $name ) {
			$values['knowledge_name'] = $name;
		}
		if ( '' !== $logo ) {
			$values['knowledge_logo'] = $logo;
		}
		return $values;
	}

	/**
	 * AIOSEO Local Business add-on, single location (aioseo_options_localbusiness, JSON).
	 *
	 * @param array<string,mixed> $o
	 * @return array<string,mixed>
	 */
	public static function local( array $o ): array {
		$b = (array) LocalData::dig( $o, 'locations.business', array() );
		if ( ! $b || ( empty( $b['businessType'] ) && empty( $b['address']['streetLine1'] ) ) ) {
			return array();
		}
		$hours = array();
		if ( false !== LocalData::dig( $o, 'openingHours.show', true ) ) {
			foreach ( (array) LocalData::dig( $o, 'openingHours.days', array() ) as $day => $row ) {
				if ( ! is_array( $row ) || ! empty( $row['closed'] ) ) {
					continue;
				}
				$open24  = ! empty( $row['open24h'] );
				$hours[] = array(
					'day'    => (string) $day,
					'opens'  => $open24 ? '00:00' : (string) ( $row['openTime'] ?? '' ),
					'closes' => $open24 ? '23:59' : (string) ( $row['closeTime'] ?? '' ),
				);
			}
		}
		$address = (array) ( $b['address'] ?? array() );
		return LocalData::build(
			(string) ( $b['businessType'] ?? '' ),
			array(
				'street'      => trim( (string) ( $address['streetLine1'] ?? '' ) . ' ' . (string) ( $address['streetLine2'] ?? '' ) ),
				'city'        => $address['city'] ?? '',
				'region'      => $address['state'] ?? '',
				'postal'      => $address['zipCode'] ?? '',
				'country'     => $address['country'] ?? '',
				'phone'       => LocalData::dig( $b, 'contact.phone' ),
				'email'       => LocalData::dig( $b, 'contact.email' ),
				'price_range' => LocalData::dig( $b, 'payment.priceRange' ),
			),
			$hours
		);
	}
}
