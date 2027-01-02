<?php
/**
 * Turns another plugin's title and description templates into our settings,
 * so that pages without their own SEO title keep the title they had.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Templates {

	/**
	 * @param string              $source       Source plugin id, see Variables::convert().
	 * @param array<int|string,mixed> $general Templates of single pages. Keys: home, search, 404.
	 * @param array<string,mixed> $singular     Post type => title template.
	 * @param array<string,mixed> $archives     Taxonomy, "archive:{post type}", "author" or "date" => title template.
	 * @param array<string,mixed> $descriptions Any of the names above => description template.
	 * @return array<string,mixed> Settings to merge.
	 */
	public static function build( string $source, array $general, array $singular, array $archives, array $descriptions = array() ): array {
		$convert  = static fn ( array $templates ): array => array_filter(
			array_map( static fn ( $template ): string => is_scalar( $template ) ? Variables::convert( (string) $template, $source ) : '', $templates ),
			static fn ( string $template ): bool => '' !== $template
		);
		$singular = $convert( $singular );
		$archives = $convert( $archives );
		$out      = array();
		$types    = array();

		foreach ( $convert( $general ) as $page => $template ) {
			$out[ 'title_' . $page ] = $template;
		}
		foreach ( array(
			'title_singular' => array( $singular, 'post', 'page' ),
			'title_archive'  => array( $archives, 'category', 'post_tag' ),
		) as $setting => list( $templates, $main, $second ) ) {
			$common = $templates[ $main ] ?? $templates[ $second ] ?? '';
			if ( '' !== $common ) {
				$out[ $setting ] = $common;
			}
			$types += array_filter( $templates, static fn ( string $template ): bool => $template !== $common );
		}
		return $out + self::types( $types, $convert( $descriptions ) );
	}

	/**
	 * Templates of single sections, already converted.
	 *
	 * @param array<string,string> $titles
	 * @param array<string,string> $descriptions
	 * @return array<string,array<string,string>>
	 */
	public static function types( array $titles, array $descriptions ): array {
		$out    = array();
		$titles = array_filter( $titles );
		if ( $titles ) {
			$out['title_types'] = self::names( $titles );
		}
		// A description made from the excerpt is what we print anyway.
		$descriptions = array_diff( $descriptions, array( '', '%excerpt%' ) );
		if ( $descriptions ) {
			$out['description_types'] = self::names( $descriptions );
		}
		return $out;
	}

	/**
	 * These plugins treat a static front page as an ordinary page, while we use the home page title for it.
	 *
	 * @param array<int|string,mixed> $general
	 * @return array<int|string,mixed>
	 */
	public static function static_front( array $general, mixed $page_template ): array {
		if ( 'page' === get_option( 'show_on_front' ) && is_string( $page_template ) && '' !== $page_template ) {
			$general['home'] = $page_template;
		}
		return $general;
	}

	/**
	 * Separator stored as a character or an HTML entity.
	 *
	 * @return array<string,string>
	 */
	public static function separator( mixed $value ): array {
		$value = is_scalar( $value ) ? trim( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
		return '' === $value ? array() : array( 'separator' => $value );
	}

	/**
	 * @param array<string,string> $templates
	 * @return array<string,string>
	 */
	private static function names( array $templates ): array {
		$out = array();
		foreach ( $templates as $name => $template ) {
			$archive = str_starts_with( (string) $name, 'archive:' );
			$key     = sanitize_key( $archive ? substr( (string) $name, 8 ) : (string) $name );
			if ( '' !== $key ) {
				$out[ ( $archive ? 'archive:' : '' ) . $key ] = $template;
			}
		}
		return $out;
	}
}
