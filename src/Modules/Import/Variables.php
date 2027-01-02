<?php
/**
 * Converts title/description variables from other SEO plugins to ours.
 * Pure functions, unit-tested. Variables without a match are left out, so a
 * converted template never prints raw placeholders; dropped() names them.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import;

defined( 'ABSPATH' ) || exit;

final class Variables {

	/** Source variable name => our variable name. */
	public const MAP = array(
		'title'                   => 'title',
		'post_title'              => 'title',
		'term_title'              => 'title',
		'term'                    => 'title',
		'tag_title'               => 'title',
		'_category_title'         => 'title',
		'taxonomy_title'          => 'title',
		'archive_title'           => 'title',
		'pt_plural'               => 'title',
		'cpt_plural'              => 'title',
		'sitename'                => 'sitename',
		'sitetitle'               => 'sitename',
		'site_title'              => 'sitename',
		'blog_title'              => 'sitename',
		'sitedesc'                => 'tagline',
		'site_description'        => 'tagline',
		'tagline'                 => 'tagline',
		'sep'                     => 'sep',
		'separator_sa'            => 'sep',
		'page'                    => 'page',
		'page_number'             => 'page',
		'pagenumber'              => 'page',
		'current_pagination'      => 'page',
		'excerpt'                 => 'excerpt',
		'excerpt_only'            => 'excerpt',
		'post_excerpt'            => 'excerpt',
		'post_excerpt_only'       => 'excerpt',
		'post_content'            => 'excerpt',
		'term_description'        => 'excerpt',
		'category_description'    => 'excerpt',
		'_category_description'   => 'excerpt',
		'tag_description'         => 'excerpt',
		'taxonomy_description'    => 'excerpt',
		'searchphrase'            => 'searchphrase',
		'search_query'            => 'searchphrase',
		'search_keywords'         => 'searchphrase',
		'search_term'             => 'searchphrase',
		'name'                    => 'author',
		'post_author'             => 'author',
		'author_name'             => 'author',
		'date'                    => 'published',
		'post_date'               => 'published',
		'archive_date'            => 'published',
		'category'                => 'primary_category',
		'primary_category'        => 'primary_category',
		'category_title'          => 'primary_category',
		'post_category'           => 'primary_category',
		'wc_single_cat'           => 'primary_category',
		'parent_title'            => 'parent_title',
		'currentyear'             => 'currentyear',
		'current_year'            => 'currentyear',
		'currentmonth'            => 'currentmonth',
		'current_month'           => 'currentmonth',
		// Slim SEO.
		'post.title'              => 'title',
		'term.name'               => 'title',
		'post_type.labels.plural' => 'title',
		'site.title'              => 'sitename',
		'site.description'        => 'tagline',
		'post.excerpt'            => 'excerpt',
		'post.content'            => 'excerpt',
		'post.auto_description'   => 'excerpt',
		'term.description'        => 'excerpt',
		'term.auto_description'   => 'excerpt',
		'author.display_name'     => 'author',
		'post.date'               => 'published',
		'current.year'            => 'currentyear',
	);

	/**
	 * All in One SEO marks variables with a single "#", so only its own names
	 * count: "We are #one" is plain text.
	 */
	private const AIOSEO_ONLY = array( 'alt_tag', 'attachment_caption', 'attachment_description', 'author_bio', 'author_first_name', 'author_last_name', 'author_link', 'author_link_alt', 'author_url', 'blog_link', 'categories', 'category_link', 'category_link_alt', 'current_date', 'current_day', 'custom_field', 'description', 'featured_image', 'featured_image_url', 'permalink', 'post_date_w3c', 'post_day', 'post_link', 'post_link_alt', 'post_modified_date', 'post_modified_date_w3c', 'post_month', 'post_year', 'site_link', 'site_link_alt', 'tax_name', 'tax_parent_name', 'event_start_date', 'event_end_date' );

	/**
	 * @param string $source yoast|rankmath|aioseo|seopress|slimseo; text from any other source is returned as it is.
	 */
	public static function convert( string $text, string $source ): string {
		return self::replace( $text, $source )[0];
	}

	/**
	 * Variables of a text that we have no match for, as labels for the import report.
	 *
	 * @return string[]
	 */
	public static function dropped( string $text, string $source ): array {
		return array_map( static fn ( string $name ): string => 'variable "' . $name . '"', self::replace( $text, $source )[1] );
	}

	/**
	 * @return array{0:string,1:string[]} The converted text and the names without a match.
	 */
	private static function replace( string $text, string $source ): array {
		$pattern = array(
			'yoast'    => '/%%([^%\s]+)%%/',
			'seopress' => '/%%([^%\s]+)%%/',
			'aioseo'   => '/#((?:custom_field|tax_name)-[\w-]+|[a-z_]+)/i',
			'rankmath' => '/%([a-z_]+(?:\([^)%]*\))?)%/i',
			'slimseo'  => '/\{\{\s*([^{}]+?)\s*\}\}/',
		)[ $source ] ?? '';
		if ( '' === $text || '' === $pattern ) {
			return array( $text, array() );
		}
		$dropped = array();
		$out     = preg_replace_callback(
			$pattern,
			static function ( array $m ) use ( $source, &$dropped ): string {
				$name = strtolower( $m[1] );
				$base = (string) preg_replace( '/\(.*$/', '', $name ); // Rank Math: date(Y), customfield(x).
				if ( isset( self::MAP[ $base ] ) ) {
					return '%' . self::MAP[ $base ] . '%';
				}
				if ( 'aioseo' === $source && ! in_array( (string) strtok( $base, '-' ), self::AIOSEO_ONLY, true ) ) {
					return $m[0];
				}
				$dropped[] = $name;
				return '';
			},
			$text
		);
		return array( trim( (string) preg_replace( '/\s+/u', ' ', (string) $out ) ), array_values( array_unique( $dropped ) ) );
	}
}
