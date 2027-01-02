<?php
/**
 * Site-wide noindex rules for whole kinds of pages. Pure, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

defined( 'ABSPATH' ) || exit;

final class NoindexRules {

	/**
	 * @param string[] $names  Post types and taxonomies, or "archive:{post type}" for its archive page.
	 * @param bool     $paged  Hide page 2 and further of archives.
	 * @param PageType $type   Current page.
	 * @param string   $name   Post type or taxonomy of the current page, '' when it has none.
	 */
	public static function match( array $names, bool $paged, PageType $type, string $name, int $page ): bool {
		return match ( $type ) {
			PageType::Singular        => in_array( $name, $names, true ),
			PageType::Term            => in_array( $name, $names, true ) || ( $paged && $page > 1 ),
			PageType::PostTypeArchive => in_array( 'archive:' . $name, $names, true ) || ( $paged && $page > 1 ),
			PageType::Home, PageType::PostsPage, PageType::Author, PageType::Date => $paged && $page > 1,
			default                   => false,
		};
	}
}
