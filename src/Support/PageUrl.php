<?php
/**
 * Works out the address of the current page from what WordPress queried.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class PageUrl {

	public function __construct(
		private readonly PageType $type,
		private readonly ?WP_Post $post,
		private readonly ?WP_Term $term,
		private readonly int $paged
	) {
	}

	/** Default canonical URL, or '' for pages that should not declare one (search, dates). */
	public function canonical(): string {
		if ( $this->post && PageType::PostsPage !== $this->type ) {
			return (string) wp_get_canonical_url( $this->post );
		}
		$base = $this->archive_base();
		return '' === $base ? '' : $this->paginate( $base );
	}

	/** The page's own URL, for pages that print no canonical. */
	public function own(): string {
		if ( $this->post ) {
			return (string) get_permalink( $this->post );
		}
		$base = $this->archive_base();
		if ( '' !== $base ) {
			return $this->paginate( $base );
		}
		return match ( $this->type ) {
			PageType::Search => (string) get_search_link(),
			PageType::Date   => $this->date_link(),
			default          => home_url( '/' ),
		};
	}

	private function date_link(): string {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );
		if ( $day ) {
			return (string) get_day_link( $year, $month, $day );
		}
		return $month ? (string) get_month_link( $year, $month ) : (string) get_year_link( $year );
	}

	private function archive_base(): string {
		switch ( $this->type ) {
			case PageType::Home:
				return home_url( '/' );
			case PageType::PostsPage:
				return $this->post ? (string) get_permalink( $this->post ) : '';
			case PageType::Term:
				$link = $this->term ? get_term_link( $this->term ) : '';
				return is_string( $link ) ? $link : '';
			case PageType::PostTypeArchive:
				return (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
			case PageType::Author:
				return (string) get_author_posts_url( (int) get_query_var( 'author' ) );
		}
		return '';
	}

	private function paginate( string $base ): string {
		if ( $this->paged < 2 ) {
			return $base;
		}
		global $wp_rewrite;
		if ( $wp_rewrite && $wp_rewrite->using_permalinks() && ! str_contains( $base, '?' ) ) {
			return user_trailingslashit( trailingslashit( $base ) . $wp_rewrite->pagination_base . '/' . $this->paged, 'paged' );
		}
		return add_query_arg( 'paged', $this->paged, $base );
	}
}
