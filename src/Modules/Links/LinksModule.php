<?php
/**
 * Internal link suggestions in the post editor.
 *
 * Runs only on the edit screen: nothing is loaded on the front end.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Links;

use Featherweight\SEO\Support\Text;
use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\PostMeta;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class LinksModule implements Module {

	/** Suggestions shown in the box. */
	public const SHOW = 8;

	/** Candidates fetched per query before scoring. */
	public const POOL = 40;

	/** Transient prefix for cached suggestions, followed by the post ID. */
	public const CACHE_PREFIX = 'fwseo_links_';

	public const CACHE_TTL = 21600; // Six hours.

	public function register(): void {
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( $this, 'add_box' ), 20 );
		}
	}

	public function add_box(): void {
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			if ( 'attachment' !== $post_type ) {
				add_meta_box( 'fwseo-links', __( 'Internal link suggestions', 'featherweight-seo' ), array( $this, 'render' ), $post_type, 'side', 'low' );
			}
		}
	}

	public function render( WP_Post $post ): void {
		if ( '' === trim( $post->post_title . $post->post_content ) ) {
			echo '<p class="description">' . esc_html__( 'Save a draft with some text to get suggestions.', 'featherweight-seo' ) . '</p>';
			return;
		}
		$suggestions = self::cached_suggestions( $post );
		if ( ! $suggestions ) {
			echo '<p class="description">' . esc_html__( 'No related posts found yet.', 'featherweight-seo' ) . '</p>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'Related posts this one does not link to yet. Based on the last saved version.', 'featherweight-seo' ) . '</p><ul>';
		foreach ( $suggestions as $s ) {
			printf(
				'<li><a href="%1$s" target="_blank" rel="noopener">%2$s</a><br /><input type="text" readonly class="widefat code" value="%1$s" aria-label="%3$s" />%4$s</li>',
				esc_url( $s['url'] ),
				esc_html( $s['title'] ),
				esc_attr__( 'URL to copy', 'featherweight-seo' ),
				$s['matched'] ? '<small>' . esc_html( implode( ', ', $s['matched'] ) ) . '</small>' : ''
			);
		}
		echo '</ul>';
	}

	/**
	 * Suggestions are computed with several search queries, so they are
	 * kept for a few hours and recomputed as soon as the post is saved.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function cached_suggestions( WP_Post $post ): array {
		$key     = self::CACHE_PREFIX . (int) $post->ID;
		$version = (string) $post->post_modified_gmt;
		$cached  = get_transient( $key );
		if ( is_array( $cached ) && ( $cached['v'] ?? null ) === $version && is_array( $cached['s'] ?? null ) ) {
			return $cached['s'];
		}
		$suggestions = self::suggest( $post );
		set_transient(
			$key,
			array(
				'v' => $version,
				's' => $suggestions,
			),
			self::CACHE_TTL
		);
		return $suggestions;
	}

	/**
	 * @return array<int,array<string,mixed>> Each with id, title, url, score and matched; filterable.
	 */
	public static function suggest( WP_Post $post ): array {
		$content  = Text::plain( strip_shortcodes( (string) $post->post_content ) );
		$keywords = Keywords::extract( (string) $post->post_title, $content );
		if ( ! $keywords ) {
			return array();
		}

		$exclude = array_merge( array( (int) $post->ID ), PostMeta::noindex_ids() );
		$base    = array(
			'post_type'              => array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) ),
			'post_status'            => 'publish',
			'posts_per_page'         => self::POOL,
			'post__not_in'           => $exclude,
			'has_password'           => false,
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// Pool 1: posts that mention the top keywords.
		$top        = array_slice( array_keys( $keywords ), 0, 3 );
		$candidates = array();
		foreach ( $top as $word ) {
			foreach ( get_posts(
				array_merge(
					$base,
					array(
						's'              => (string) $word,
						'posts_per_page' => (int) ( self::POOL / 2 ),
					)
				)
			) as $p ) {
				$candidates[ $p->ID ] = $p;
			}
		}
		// Pool 2: posts sharing a category or tag.
		$terms = wp_get_post_terms( (int) $post->ID, array( 'category', 'post_tag' ), array( 'fields' => 'ids' ) );
		if ( is_array( $terms ) && $terms ) {
			$tax = array(
				'relation' => 'OR',
				array(
					'taxonomy' => 'category',
					'terms'    => $terms,
				),
				array(
					'taxonomy' => 'post_tag',
					'terms'    => $terms,
				),
			);
			foreach ( get_posts( array_merge( $base, array( 'tax_query' => $tax ) ) ) as $p ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				$candidates[ $p->ID ] = $p;
			}
		}

		$linked = Keywords::linked_urls( (string) $post->post_content );
		$out    = array();
		foreach ( $candidates as $candidate ) {
			$url = (string) get_permalink( $candidate );
			if ( in_array( Keywords::clean_url( $url ), $linked, true ) ) {
				continue;
			}
			$result = Keywords::score( $keywords, (string) $candidate->post_title, (string) $candidate->post_excerpt );
			if ( $result['score'] <= 0 ) {
				continue;
			}
			$out[] = array(
				'id'      => (int) $candidate->ID,
				'title'   => Text::plain( get_the_title( $candidate ) ),
				'url'     => $url,
				'score'   => $result['score'],
				'matched' => $result['matched'],
			);
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $b['score'] <=> $a['score'];
			}
		);

		/**
		 * Filters internal link suggestions for a post.
		 *
		 * @param array<int,array<string,mixed>> $suggestions
		 * @param WP_Post                        $post
		 */
		return (array) apply_filters( 'fwseo_link_suggestions', array_slice( $out, 0, self::SHOW ), $post );
	}
}
