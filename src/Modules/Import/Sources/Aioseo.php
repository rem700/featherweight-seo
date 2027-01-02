<?php
/**
 * All in One SEO (data lives in its own tables).
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Aioseo implements Source {

	public function id(): string {
		return 'aioseo';
	}

	public function label(): string {
		return 'All in One SEO';
	}

	public function folders(): array {
		return array( 'all-in-one-seo-pack', 'all-in-one-seo-pack-pro', 'aioseo-redirects', 'aioseo-local-business', 'aioseo-image-seo', 'aioseo-video-sitemap', 'aioseo-news-sitemap', 'aioseo-link-assistant', 'aioseo-index-now', 'aioseo-rest-api', 'aioseo-eeat' );
	}

	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time import from another plugin's table.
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
		$sql   = "SELECT {$column} FROM {$table} WHERE {$column} > %d AND ( COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(canonical_url,'') <> '' OR COALESCE(og_title,'') <> '' OR COALESCE(og_description,'') <> '' OR ( keyphrases LIKE %s AND keyphrases NOT LIKE %s ) OR robots_noindex = 1 OR robots_nofollow = 1 ) ORDER BY {$column} ASC LIMIT %d";
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $after, '%"focus":{"keyphrase":"%', '%"focus":{"keyphrase":""%', $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and column names are fixed in code; one-time import.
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
		$rows  = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE {$column} IN ($in)", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and column names are fixed in code; one-time import.
		$out   = array();
		foreach ( $rows as $row ) {
			$unsupported = array();
			foreach ( array( 'title', 'description', 'og_title', 'og_description' ) as $field ) {
				array_push( $unsupported, ...Variables::dropped( (string) ( $row[ $field ] ?? '' ), 'aioseo' ) );
			}
			$keyphrases = LocalData::decode( $row['keyphrases'] ?? '' );
			$focus      = trim( (string) LocalData::dig( $keyphrases, 'focus.keyphrase' ) );
			if ( '' !== $focus && 'term_id' === $column ) {
				$unsupported[] = 'focus keyword';
			} elseif ( ! empty( $keyphrases['additional'] ) ) {
				$unsupported[] = 'additional focus keywords';
			}
			// The switches keep their old values while "use default settings" is on.
			$own_robots                   = empty( $row['robots_default'] );
			$out[ (int) $row[ $column ] ] = array(
				'title'          => Variables::convert( (string) $row['title'], 'aioseo' ),
				'description'    => Variables::convert( (string) $row['description'], 'aioseo' ),
				'canonical'      => trim( (string) ( $row['canonical_url'] ?? '' ) ),
				'noindex'        => $own_robots && ! empty( $row['robots_noindex'] ),
				'nofollow'       => $own_robots && ! empty( $row['robots_nofollow'] ),
				'og_title'       => Variables::convert( (string) ( $row['og_title'] ?? '' ), 'aioseo' ),
				'og_description' => Variables::convert( (string) ( $row['og_description'] ?? '' ), 'aioseo' ),
				'og_image'       => 'custom' === ( $row['og_image_type'] ?? '' ) ? trim( (string) ( $row['og_image_custom_url'] ?? '' ) ) : '',
				'focus_keyword'  => $focus,
				'unsupported'    => array_values( array_unique( $unsupported ) ),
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
		$rows = (array) $wpdb->get_results( "SELECT source_url, target_url, type, regex FROM {$table} WHERE enabled = 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and column names are fixed in code; one-time import.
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
		$dynamic = LocalData::decode( get_option( 'aioseo_options_dynamic', '' ) );
		$values += self::noindex( $options, $dynamic );
		$values += self::templates( $options, $dynamic );
		$values += SiteLinks::verification( array_intersect_key( (array) LocalData::dig( $options, 'webmasterTools', array() ), array_flip( array( 'google', 'bing', 'pinterest', 'yandex', 'baidu' ) ) ) );
		$values += SiteLinks::profiles( self::profiles( (array) LocalData::dig( $options, 'social.profiles', array() ) ) );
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
	 * Profile addresses, including those built from one shared user name.
	 *
	 * @param array<string,mixed> $profiles
	 * @return string[]
	 */
	private static function profiles( array $profiles ): array {
		$urls = array_filter( (array) ( $profiles['urls'] ?? array() ), 'is_string' );
		$urls = array_values( $urls );
		$same = (array) ( $profiles['sameUsername'] ?? array() );
		$name = trim( (string) ( $same['username'] ?? '' ) );
		if ( ! empty( $same['enable'] ) && '' !== $name ) {
			$sites = array(
				'facebookPageUrl' => 'https://facebook.com/',
				'twitterUrl'      => 'https://x.com/',
				'tiktokUrl'       => 'https://tiktok.com/@',
				'pinterestUrl'    => 'https://pinterest.com/',
				'instagramUrl'    => 'https://instagram.com/',
				'youtubeUrl'      => 'https://youtube.com/',
				'linkedinUrl'     => 'https://linkedin.com/in/',
			);
			foreach ( array_intersect_key( $sites, array_flip( array_filter( (array) ( $same['included'] ?? array() ), 'is_string' ) ) ) as $site ) {
				$urls[] = $site . $name;
			}
		}
		if ( ! empty( $profiles['additionalUrls'] ) && is_string( $profiles['additionalUrls'] ) ) {
			$urls[] = $profiles['additionalUrls'];
		}
		return $urls;
	}

	/**
	 * @param array<string,mixed> $options The aioseo_options option.
	 * @param array<string,mixed> $dynamic The aioseo_options_dynamic option.
	 * @return array<string,mixed>
	 */
	public static function templates( array $options, array $dynamic ): array {
		$paged        = static function ( mixed $title ): string {
			$title = is_scalar( $title ) ? trim( (string) $title ) : '';
			// The page number is not part of its templates: it is added to every title.
			return '' === $title || str_contains( $title, '#page_number' ) ? $title : $title . ' #separator_sa #page_number';
		};
		$singular     = array();
		$archives     = array();
		$descriptions = array();
		foreach ( array( 'author', 'date' ) as $name ) {
			$archives[ $name ]     = $paged( LocalData::dig( $options, "searchAppearance.archives.{$name}.title" ) );
			$descriptions[ $name ] = LocalData::dig( $options, "searchAppearance.archives.{$name}.metaDescription" );
		}
		foreach ( array( 'postTypes', 'taxonomies', 'archives' ) as $group ) {
			foreach ( (array) LocalData::dig( $dynamic, 'searchAppearance.' . $group, array() ) as $name => $fields ) {
				$name  = ( 'archives' === $group ? 'archive:' : '' ) . $name;
				$title = $paged( is_array( $fields ) ? ( $fields['title'] ?? '' ) : '' );
				if ( 'postTypes' === $group ) {
					$singular[ $name ] = $title;
				} else {
					$archives[ $name ] = $title;
				}
				$descriptions[ $name ] = is_array( $fields ) ? ( $fields['metaDescription'] ?? '' ) : '';
			}
		}
		$general = array(
			'home'   => LocalData::dig( $options, 'searchAppearance.global.siteTitle' ),
			'search' => LocalData::dig( $options, 'searchAppearance.archives.search.title' ),
		);
		return Templates::separator( LocalData::dig( $options, 'searchAppearance.global.separator' ) )
			+ Templates::build( 'aioseo', Templates::static_front( $general, $singular['page'] ?? '' ), $singular, $archives, $descriptions );
	}

	/**
	 * Whole kinds of pages hidden from search.
	 *
	 * @param array<string,mixed> $options The aioseo_options option.
	 * @param array<string,mixed> $dynamic The aioseo_options_dynamic option: post types, taxonomies and their archives.
	 * @return array<string,mixed>
	 */
	public static function noindex( array $options, array $dynamic ): array {
		$hidden = static function ( $group ): bool {
			$group = is_array( $group ) ? $group : array();
			return false === ( $group['show'] ?? true ) || ( false === LocalData::dig( $group, 'advanced.robotsMeta.default', true ) && true === LocalData::dig( $group, 'advanced.robotsMeta.noindex', false ) );
		};
		$out    = array();
		foreach ( array( 'author', 'date' ) as $archive ) {
			$group = LocalData::dig( $options, 'searchAppearance.archives.' . $archive, null );
			if ( null !== $group ) {
				$out[ 'noindex_' . $archive ] = $hidden( $group );
			}
		}
		$global = (array) LocalData::dig( $options, 'searchAppearance.advanced.globalRobotsMeta', array() );
		if ( false === ( $global['default'] ?? true ) && ! empty( $global['noindexPaginated'] ) ) {
			$out['noindex_paged'] = true;
		}
		$types = array();
		foreach ( array(
			'postTypes'  => '',
			'taxonomies' => '',
			'archives'   => 'archive:',
		) as $group => $prefix ) {
			foreach ( (array) LocalData::dig( $dynamic, 'searchAppearance.' . $group, array() ) as $name => $fields ) {
				if ( $hidden( $fields ) ) {
					$types[] = $prefix . sanitize_key( (string) $name );
				}
			}
		}
		return $out + LocalData::noindex_types( $types );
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
