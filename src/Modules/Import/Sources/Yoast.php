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
		);
	}

	protected function robots_keys(): array {
		return array( '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_meta-robots-nofollow' );
	}

	protected function unsupported_keys(): array {
		return array(
			'focus keyword'   => '_yoast_wpseo_focuskw',
			'Open Graph title' => '_yoast_wpseo_opengraph-title',
			'Open Graph image' => '_yoast_wpseo_opengraph-image',
		);
	}

	protected function robots( array $meta ): array {
		return array(
			'noindex'  => '1' === (string) $meta['_yoast_wpseo_meta-robots-noindex'],
			'nofollow' => '1' === (string) $meta['_yoast_wpseo_meta-robots-nofollow'],
		);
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
