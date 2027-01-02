<?php
/**
 * Template variables that come from one post.
 *
 * Names must not start with two hex digits ("%category%", "%date%"):
 * sanitize_text_field() would strip "%ca" and "%da" as encoded octets.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Support;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class PostVars {

	/**
	 * @return array<string,string>
	 */
	public static function of( WP_Post $post ): array {
		$terms    = get_the_terms( $post, 'product' === $post->post_type ? 'product_cat' : 'category' );
		$category = is_array( $terms ) ? reset( $terms ) : null;
		return array(
			'author'           => Text::plain( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) ),
			'published'        => (string) get_the_date( '', $post ),
			'primary_category' => $category instanceof WP_Term ? Text::plain( $category->name ) : '',
			'parent_title'     => $post->post_parent ? Text::plain( (string) get_the_title( $post->post_parent ) ) : '',
		);
	}

	/**
	 * @return array<string,string>
	 */
	public static function today(): array {
		return array(
			'currentyear'  => (string) wp_date( 'Y' ),
			'currentmonth' => (string) wp_date( 'F' ),
		);
	}
}
