<?php
/**
 * Yoast SEO (free and Premium redirects).
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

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
			'title'       => '_yoast_wpseo_title',
			'description' => '_yoast_wpseo_metadesc',
			'canonical'   => '_yoast_wpseo_canonical',
			'og_title'       => '_yoast_wpseo_opengraph-title',
			'og_description' => '_yoast_wpseo_opengraph-description',
			'og_image'       => '_yoast_wpseo_opengraph-image',
		);
	}

	protected function robots_keys(): array {
		return array( '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_meta-robots-nofollow' );
	}

	protected function unsupported_keys(): array {
		return array(
			'focus keyword'   => '_yoast_wpseo_focuskw',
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
		return self::knowledge(
			(string) ( $titles['company_or_person'] ?? '' ),
			(string) ( $titles['company_name'] ?? '' ),
			(string) ( $titles['company_logo'] ?? '' ),
			$values
		);
	}
}
