<?php
/**
 * Picks the image for social cards and schema.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

use WP_Post;

defined( 'ABSPATH' ) || exit;

final class ShareImage {

	/**
	 * The custom image, else the featured image, else the site default.
	 *
	 * @return array{url:string,width:int,height:int,alt:string}|null
	 */
	public static function find( string $custom_url, ?WP_Post $post, string $default_url ): ?array {
		if ( '' !== $custom_url ) {
			return self::from_url( $custom_url );
		}
		if ( $post && has_post_thumbnail( $post ) ) {
			$id  = (int) get_post_thumbnail_id( $post );
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				return array(
					'url'    => (string) $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => Text::plain( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
				);
			}
		}
		return '' !== $default_url ? self::from_url( $default_url ) : null;
	}

	/**
	 * @return array{url:string,width:int,height:int,alt:string}
	 */
	private static function from_url( string $url ): array {
		return array(
			'url'    => $url,
			'width'  => 0,
			'height' => 0,
			'alt'    => '',
		);
	}
}
