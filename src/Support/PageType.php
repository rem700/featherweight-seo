<?php
/**
 * Kinds of front-end pages the plugin tells apart.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

defined( 'ABSPATH' ) || exit;

enum PageType: string {

	case Home            = 'home';
	case FrontPage       = 'front_page';
	case PostsPage       = 'posts_page';
	case Singular        = 'singular';
	case Term            = 'term';
	case PostTypeArchive = 'post_type_archive';
	case Author          = 'author';
	case Date            = 'date';
	case Search          = 'search';
	case NotFound        = '404';
	case Other           = 'other';

	/** Detect the type of the current main query. Call after `wp`. */
	public static function from_query(): self {
		return match ( true ) {
			is_404()                                => self::NotFound,
			is_search()                             => self::Search,
			is_front_page() && is_home()            => self::Home,
			is_front_page()                         => self::FrontPage,
			is_home()                               => self::PostsPage,
			is_singular()                           => self::Singular,
			is_category() || is_tag() || is_tax()   => self::Term,
			is_post_type_archive()                  => self::PostTypeArchive,
			is_author()                             => self::Author,
			is_date()                               => self::Date,
			default                                 => self::Other,
		};
	}

	/** Pages backed by one post: a post or page, the static front page or the posts page. */
	public function has_post(): bool {
		return in_array( $this, array( self::Singular, self::FrontPage, self::PostsPage ), true );
	}
}
