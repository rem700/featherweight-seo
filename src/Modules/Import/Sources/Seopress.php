<?php
/**
 * SEOPress.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Seopress extends MetaSource {

	public function id(): string {
		return 'seopress';
	}

	public function label(): string {
		return 'SEOPress';
	}

	public function folders(): array {
		return array( 'wp-seopress', 'wp-seopress-pro' );
	}

	protected function keys(): array {
		return array(
			'title'          => '_seopress_titles_title',
			'description'    => '_seopress_titles_desc',
			'canonical'      => '_seopress_robots_canonical',
			'og_title'       => '_seopress_social_fb_title',
			'og_description' => '_seopress_social_fb_desc',
			'og_image'       => '_seopress_social_fb_img',
			'focus_keyword'  => '_seopress_analysis_target_kw',
		);
	}

	protected function robots_keys(): array {
		return array( '_seopress_robots_index', '_seopress_robots_follow' );
	}

	protected function unsupported_keys(): array {
		return array();
	}

	protected function robots( array $meta ): array {
		// SEOPress stores "yes" when noindex / nofollow is switched on.
		return array(
			'noindex'  => 'yes' === (string) $meta['_seopress_robots_index'],
			'nofollow' => 'yes' === (string) $meta['_seopress_robots_follow'],
		);
	}

	public function redirects(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'seopress_404',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_key'       => '_seopress_redirections_enabled', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$out   = array();
		foreach ( $posts as $p ) {
			$out[] = array(
				'source' => (string) $p->post_title,
				'target' => (string) get_post_meta( $p->ID, '_seopress_redirections_value', true ),
				'code'   => (int) get_post_meta( $p->ID, '_seopress_redirections_type', true ),
				'regex'  => false,
			);
		}
		return $out;
	}

	public function settings(): array {
		$social = (array) get_option( 'seopress_social_option_name', array() );
		$titles = (array) get_option( 'seopress_titles_option_name', array() );
		$values = array();
		if ( ! empty( $social['seopress_social_accounts_twitter'] ) ) {
			$values['twitter_site'] = (string) $social['seopress_social_accounts_twitter'];
		}
		if ( ! empty( $social['seopress_social_facebook_img'] ) ) {
			$values['og_default_image'] = (string) $social['seopress_social_facebook_img'];
		}
		if ( ! empty( $titles['seopress_titles_home_site_desc'] ) ) {
			$values['description_home'] = Variables::convert( (string) $titles['seopress_titles_home_site_desc'], 'seopress' );
		}
		$values  += self::noindex( $titles );
		$values  += self::templates( $titles );
		$advanced = (array) get_option( 'seopress_advanced_option_name', array() );
		$codes    = array();
		foreach ( array( 'google', 'bing', 'pinterest', 'yandex', 'baidu', 'facebook', 'seznam' ) as $service ) {
			$codes[ $service ] = $advanced[ 'seopress_advanced_advanced_' . $service ] ?? '';
		}
		$values  += SiteLinks::verification( $codes );
		$profiles = array();
		foreach ( array( 'facebook', 'twitter', 'instagram', 'linkedin', 'pinterest', 'youtube', 'extra' ) as $network ) {
			$profiles[ $network ] = $social[ 'seopress_social_accounts_' . $network ] ?? '';
		}
		$values += SiteLinks::profiles( $profiles );
		$values += self::local( (array) get_option( 'seopress_pro_option_name', array() ) );
		$type    = strtolower( (string) ( $social['seopress_social_knowledge_type'] ?? '' ) );
		return self::knowledge(
			'none' === $type ? '' : $type,
			(string) ( $social['seopress_social_knowledge_name'] ?? '' ),
			(string) ( $social['seopress_social_knowledge_img'] ?? '' ),
			$values
		);
	}

	/**
	 * @param array<string,mixed> $titles The seopress_titles_option_name option.
	 * @return array<string,mixed>
	 */
	public static function templates( array $titles ): array {
		$p            = 'seopress_titles_';
		$found        = array(
			'single'  => array(),
			'archive' => array(
				'author' => $titles[ $p . 'archives_author_title' ] ?? '',
				'date'   => $titles[ $p . 'archives_date_title' ] ?? '',
			),
		);
		$descriptions = array(
			'author' => $titles[ $p . 'archives_author_desc' ] ?? '',
			'date'   => $titles[ $p . 'archives_date_desc' ] ?? '',
		);
		foreach ( array(
			'single_titles'  => array( 'single', '' ),
			'tax_titles'     => array( 'archive', '' ),
			'archive_titles' => array( 'archive', 'archive:' ),
		) as $group => list( $kind, $prefix ) ) {
			foreach ( is_array( $titles[ $p . $group ] ?? null ) ? $titles[ $p . $group ] : array() as $name => $fields ) {
				$found[ $kind ][ $prefix . $name ] = is_array( $fields ) ? ( $fields['title'] ?? '' ) : '';
				$descriptions[ $prefix . $name ]   = is_array( $fields ) ? ( $fields['description'] ?? '' ) : '';
			}
		}
		$general = array(
			'home'   => $titles[ $p . 'home_site_title' ] ?? '',
			'search' => $titles[ $p . 'archives_search_title' ] ?? '',
			'404'    => $titles[ $p . 'archives_404_title' ] ?? '',
		);
		return Templates::separator( $titles[ $p . 'sep' ] ?? '' )
			+ Templates::build( 'seopress', $general, $found['single'], $found['archive'], $descriptions );
	}

	/**
	 * Whole kinds of pages hidden from search. SEOPress stores a key only while a switch is on.
	 *
	 * @param array<string,mixed> $titles The seopress_titles_option_name option.
	 * @return array<string,mixed>
	 */
	public static function noindex( array $titles ): array {
		if ( ! $titles ) {
			return array();
		}
		$out   = array(
			'noindex_author' => ! empty( $titles['seopress_titles_archives_author_noindex'] ),
			'noindex_date'   => ! empty( $titles['seopress_titles_archives_date_noindex'] ),
			'noindex_paged'  => ! empty( $titles['seopress_titles_paged_noindex'] ),
		);
		$types = ! empty( $titles['seopress_titles_attachments_noindex'] ) ? array( 'attachment' ) : array();
		foreach ( array(
			'seopress_titles_single_titles'  => '',
			'seopress_titles_tax_titles'     => '',
			'seopress_titles_archive_titles' => 'archive:',
		) as $group => $prefix ) {
			foreach ( is_array( $titles[ $group ] ?? null ) ? $titles[ $group ] : array() as $name => $fields ) {
				if ( is_array( $fields ) && ! empty( $fields['noindex'] ) ) {
					$types[] = $prefix . sanitize_key( (string) $name );
				}
			}
		}
		return $out + LocalData::noindex_types( $types );
	}

	/**
	 * SEOPress PRO local business settings. Opening hours use a nested
	 * per-day structure there and are left for the user to re-enter.
	 *
	 * @param array<string,mixed> $o The seopress_pro_option_name option.
	 * @return array<string,mixed>
	 */
	public static function local( array $o ): array {
		$p = 'seopress_local_business_';
		if ( empty( $o[ $p . 'type' ] ) && empty( $o[ $p . 'street_address' ] ) ) {
			return array();
		}
		return LocalData::build(
			(string) ( $o[ $p . 'type' ] ?? '' ),
			array(
				'street'      => $o[ $p . 'street_address' ] ?? '',
				'city'        => $o[ $p . 'address_locality' ] ?? '',
				'region'      => $o[ $p . 'address_region' ] ?? '',
				'postal'      => $o[ $p . 'postal_code' ] ?? '',
				'country'     => $o[ $p . 'address_country' ] ?? '',
				'phone'       => $o[ $p . 'phone' ] ?? '',
				'price_range' => $o[ $p . 'price_range' ] ?? '',
				'lat'         => $o[ $p . 'lat' ] ?? '',
				'lng'         => $o[ $p . 'lon' ] ?? '',
			)
		);
	}
}
