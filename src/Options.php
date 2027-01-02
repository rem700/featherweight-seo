<?php
/**
 * Plugin settings, stored as one small autoloaded option.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO;

defined( 'ABSPATH' ) || exit;

final class Options {

	public const OPTION = 'fwseo_settings';

	/** @var array<string,mixed>|null */
	private ?array $cache = null;

	/**
	 * Default settings. Kept flat and short so the autoloaded row stays tiny.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'modules'               => array(
				'meta'          => true,
				'sitemap'       => true,
				'schema'        => true,
				'ai'            => true,
				'redirects'     => true,
				'links'         => true,
				'import'        => true,
				'analysis'      => true,
				'breadcrumbs'   => true,
				'schema_blocks' => true,
				'images'        => true,
				'files'         => true,
				'indexnow'      => false,
				'link_report'   => false,
				'locations'     => true,
				'search_stats'  => false,
				'languages'     => true,
			),
			'separator'             => '–',
			'title_home'            => '%sitename% %sep% %tagline%',
			'title_singular'        => '%title% %sep% %sitename%',
			'title_archive'         => '%title% %sep% %page% %sep% %sitename%',
			'title_search'          => '%searchphrase% %sep% %sitename%',
			'title_404'             => '%title% %sep% %sitename%',
			'description_home'      => '',
			'title_types'           => array(),
			'description_types'     => array(),
			'noindex_date'          => true,
			'noindex_author'        => false,
			'noindex_types'         => array(),
			'noindex_paged'         => false,
			'og_default_image'      => '',
			'twitter_site'          => '',
			'knowledge_type'        => 'Organization',
			'knowledge_name'        => '',
			'knowledge_logo'        => '',
			'same_as'               => array(),
			'verify_google'         => '',
			'verify_bing'           => '',
			'verify_pinterest'      => '',
			'local'                 => array(
				'subtype'     => 'LocalBusiness',
				'street'      => '',
				'city'        => '',
				'region'      => '',
				'postal'      => '',
				'country'     => '',
				'phone'       => '',
				'email'       => '',
				'price_range' => '',
				'hours'       => '',
				'lat'         => '',
				'lng'         => '',
			),
			'breadcrumbs_separator' => '/',
			'breadcrumbs_home'      => '',
			'breadcrumbs_current'   => true,
			'images_alt'            => true,
			'images_title'          => false,
			'images_sitemap'        => true,
			'sitemap_users'         => false,
			'sitemap_exclude'       => array(),
			'ai_block'              => array(),
			'llms_enabled'          => true,
			'llms_intro'            => '',
			'log_404'               => true,
			'redirect_slugs'        => true,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * @param mixed $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public function module_enabled( string $id ): bool {
		$modules = $this->get( 'modules', array() );
		return ! empty( $modules[ $id ] );
	}

	public function flush_cache(): void {
		$this->cache = null;
	}

	/**
	 * Merge stored values over defaults, one level deep for array settings.
	 *
	 * @param array<string,mixed> $defaults
	 * @param array<string,mixed> $stored
	 * @return array<string,mixed>
	 */
	public static function merge( array $defaults, array $stored ): array {
		$out = $defaults;
		foreach ( $stored as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			if ( is_array( $defaults[ $key ] ) && is_array( $value ) && self::is_assoc( $defaults[ $key ] ) ) {
				$out[ $key ] = array_merge( $defaults[ $key ], $value );
			} else {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param array<mixed> $arr
	 */
	private static function is_assoc( array $arr ): bool {
		return array() !== $arr && array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
	}
}
