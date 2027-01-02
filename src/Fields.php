<?php
/**
 * The SEO fields a post or term can have: defaults, sanitizing and REST schema.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class Fields {

	/**
	 * @return array<string,string|bool>
	 */
	public static function defaults(): array {
		return array(
			'title'          => '',
			'description'    => '',
			'canonical'      => '',
			'noindex'        => false,
			'nofollow'       => false,
			'og_title'       => '',
			'og_description' => '',
			'og_image'       => '',
			'focus_keyword'  => '',
		);
	}

	/**
	 * @param mixed $values
	 * @return array<string,string|bool>
	 */
	public static function sanitize( $values ): array {
		$values = is_array( $values ) ? $values : array();
		return array(
			'title'          => sanitize_text_field( (string) ( $values['title'] ?? '' ) ),
			'description'    => sanitize_textarea_field( (string) ( $values['description'] ?? '' ) ),
			'canonical'      => esc_url_raw( (string) ( $values['canonical'] ?? '' ) ),
			'noindex'        => ! empty( $values['noindex'] ),
			'nofollow'       => ! empty( $values['nofollow'] ),
			'og_title'       => sanitize_text_field( (string) ( $values['og_title'] ?? '' ) ),
			'og_description' => sanitize_textarea_field( (string) ( $values['og_description'] ?? '' ) ),
			'og_image'       => esc_url_raw( (string) ( $values['og_image'] ?? '' ) ),
			'focus_keyword'  => sanitize_text_field( (string) ( $values['focus_keyword'] ?? '' ) ),
		);
	}

	/**
	 * JSON schema for the REST API, derived from the defaults so a new field
	 * is declared in one place.
	 *
	 * @return array<string,mixed>
	 */
	public static function rest_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array_map(
				static fn ( string|bool $value ): array => array( 'type' => is_bool( $value ) ? 'boolean' : 'string' ),
				self::defaults()
			),
		);
	}
}
