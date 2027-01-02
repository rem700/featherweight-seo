<?php
/**
 * Slim SEO. All fields of a post or term are in one array, named "slim_seo".
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class SlimSeo extends MetaSource {

	public function id(): string {
		return 'slimseo';
	}

	public function label(): string {
		return 'Slim SEO';
	}

	public function folders(): array {
		return array( 'slim-seo', 'slim-seo-pro', 'slim-seo-schema', 'slim-seo-link-manager' );
	}

	protected function keys(): array {
		return array(
			'title'       => 'title',
			'description' => 'description',
			'canonical'   => 'canonical',
			'og_image'    => 'facebook_image',
		);
	}

	protected function robots_keys(): array {
		return array( 'noindex' );
	}

	protected function unsupported_keys(): array {
		return array();
	}

	protected function stored_keys( string $type ): array {
		return array( 'slim_seo' );
	}

	protected function read( string $type, int $id, array $keys ): array {
		$data = get_metadata( $type, $id, 'slim_seo', true );
		return ( is_array( $data ) ? $data : array() ) + array_fill_keys( $keys, '' );
	}

	protected function robots( array $meta ): array {
		return array(
			'noindex'  => ! empty( $meta['noindex'] ),
			'nofollow' => false,
		);
	}

	public function redirects(): array {
		$out = array();
		foreach ( (array) get_option( 'ss_redirects', array() ) as $r ) {
			if ( ! is_array( $r ) || empty( $r['from'] ) || empty( $r['enable'] ) ) {
				continue;
			}
			$target = (string) ( $r['to'] ?? '' );
			$out[]  = array(
				'source' => (string) $r['from'],
				'target' => '' === $target || preg_match( '~^(/|https?://)~i', $target ) ? $target : '/' . $target,
				'code'   => (int) ( $r['type'] ?? 301 ),
				'regex'  => 'exact-match' !== ( $r['condition'] ?? 'exact-match' ),
			);
		}
		return $out;
	}

	public function settings(): array {
		return self::map_settings( (array) get_option( 'slim_seo', array() ) );
	}

	/**
	 * @param array<string,mixed> $o The slim_seo option.
	 * @return array<string,mixed>
	 */
	public static function map_settings( array $o ): array {
		$values = array(); // No separator: automatic titles there have the same dash as ours.
		if ( ! empty( $o['twitter_site'] ) ) {
			$values['twitter_site'] = (string) $o['twitter_site'];
		}
		if ( ! empty( $o['default_facebook_image'] ) ) {
			$values['og_default_image'] = (string) $o['default_facebook_image'];
		}
		$titles       = array();
		$descriptions = array();
		$hidden       = array();
		foreach ( $o as $name => $section ) {
			if ( ! is_array( $section ) || 'features' === $name ) {
				continue;
			}
			$name = (string) preg_replace( '/^(.+)_archive$/', 'archive:$1', (string) $name );
			if ( ! empty( $section['noindex'] ) ) {
				$hidden[] = $name;
			}
			$titles[ $name ]       = Variables::convert( (string) ( $section['title'] ?? '' ), 'slimseo' );
			$descriptions[ $name ] = Variables::convert( (string) ( $section['description'] ?? '' ), 'slimseo' );
		}
		foreach ( array(
			'title_home'       => $titles['home'] ?? '',
			'description_home' => $descriptions['home'] ?? '',
		) as $key => $template ) {
			if ( '' !== $template ) {
				$values[ $key ] = $template;
			}
		}
		if ( in_array( 'author', $hidden, true ) ) {
			$values['noindex_author'] = true;
		}
		unset( $titles['home'], $descriptions['home'] );
		$values += Templates::types( $titles, $descriptions ); // Sections without a template use the same defaults as ours.
		$values += LocalData::noindex_types( array_diff( $hidden, array( 'home', 'author' ) ) );
		if ( preg_match_all( '/<meta\s[^>]*name=["\'](google-site-verification|msvalidate\.01|p:domain_verify)["\'][^>]*>/i', (string) ( $o['header_code'] ?? '' ), $m, PREG_SET_ORDER ) ) {
			$names = array(
				'google-site-verification' => 'google',
				'msvalidate.01'            => 'bing',
				'p:domain_verify'          => 'pinterest',
			);
			foreach ( $m as $tag ) {
				$values += SiteLinks::verification( array( $names[ strtolower( $tag[1] ) ] => $tag[0] ) );
			}
		}
		if ( ! empty( $o['header_code'] ) || ! empty( $o['body_code'] ) || ! empty( $o['footer_code'] ) ) {
			$values['unsupported'] = array( 'custom header and footer code' );
		}
		return $values;
	}
}
