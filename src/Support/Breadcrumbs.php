<?php
/**
 * Builds the breadcrumb trail from the home page to the current page.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class Breadcrumbs {

	/**
	 * @return array<int,array{name:string,url:string}>
	 */
	public static function trail( Context $ctx ): array {
		$home = self::crumb( __( 'Home', 'featherweight-seo' ), home_url( '/' ) );
		return array_merge(
			array( $home ),
			match ( $ctx->type ) {
				PageType::Singular => $ctx->post ? array( ...self::parents( $ctx->post ), self::crumb( $ctx->object_title(), get_permalink( $ctx->post ) ) ) : array(),
				PageType::PostsPage => $ctx->post ? array( self::crumb( $ctx->object_title(), get_permalink( $ctx->post ) ) ) : array(),
				PageType::Term => $ctx->term ? self::term_trail( $ctx->term ) : array(),
				PageType::Search => array( self::crumb( $ctx->vars()['searchphrase'], $ctx->url() ) ),
				PageType::PostTypeArchive, PageType::Author, PageType::Date => array( self::crumb( $ctx->object_title(), $ctx->url() ) ),
				default => array(),
			}
		);
	}

	/**
	 * What sits between the home page and a post: its first category, its
	 * parent pages or the archive of its post type.
	 *
	 * @return array<int,array{name:string,url:string}>
	 */
	private static function parents( WP_Post $post ): array {
		if ( 'post' === $post->post_type ) {
			$categories = get_the_category( $post->ID );
			return $categories ? self::term_trail( $categories[0] ) : array();
		}
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			return array_map(
				static fn ( int $id ): array => self::crumb( Text::plain( get_the_title( $id ) ), get_permalink( $id ) ),
				array_reverse( get_post_ancestors( $post ) )
			);
		}
		$archive = get_post_type_archive_link( $post->post_type );
		$type    = get_post_type_object( $post->post_type );
		return $archive && $type ? array( self::crumb( Text::plain( (string) $type->labels->name ), $archive ) ) : array();
	}

	/**
	 * A term with its ancestors, topmost first.
	 *
	 * @return array<int,array{name:string,url:string}>
	 */
	private static function term_trail( WP_Term $term ): array {
		$trail = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof WP_Term ) {
				$trail[] = self::crumb( Text::plain( $ancestor->name ), get_term_link( $ancestor ) );
			}
		}
		$trail[] = self::crumb( Text::plain( $term->name ), get_term_link( $term ) );
		return $trail;
	}

	/**
	 * @param string|false|\WP_Error $url
	 * @return array{name:string,url:string}
	 */
	private static function crumb( string $name, string|false|\WP_Error $url ): array {
		return array(
			'name' => $name,
			'url'  => is_string( $url ) ? $url : '',
		);
	}
}
