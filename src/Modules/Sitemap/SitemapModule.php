<?php
/**
 * Improves the sitemaps built into WordPress core (wp-sitemap.xml).
 *
 * Reusing core means no extra rewrite rules, no extra tables and nothing
 * loaded on normal page views: every hook here runs only while a sitemap
 * is being rendered.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Sitemap;

use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\TermMeta;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class SitemapModule implements Module {

	public function register(): void {
		add_filter( 'wp_sitemaps_enabled', '__return_true' );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'filter_provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'filter_taxonomies' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'posts_query_args' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_entry', array( $this, 'posts_entry' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( $this, 'taxonomies_query_args' ) );
		// Before redirect_canonical and the redirects module; does nothing unless the page is a 404.
		add_action( 'template_redirect', array( $this, 'legacy_redirect' ), 0 );
	}

	/**
	 * Old sitemap addresses from Yoast SEO, Rank Math and others
	 * (sitemap_index.xml, post-sitemap.xml, …) go to the core sitemap,
	 * so search consoles and links keep working after switching.
	 */
	public function legacy_redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		if ( self::is_legacy_sitemap( $path ) ) {
			wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 301, 'Featherweight SEO' );
			exit;
		}
	}

	public static function is_legacy_sitemap( string $path ): bool {
		$file = strtolower( basename( $path ) );
		if ( 0 === strpos( $file, 'wp-sitemap' ) ) {
			return false;
		}
		return 1 === preg_match( '/^(?:[a-z0-9_-]+[-_])?sitemap(?:_index)?\d*\.xml$/', $file );
	}

	/**
	 * @param \WP_Sitemaps_Provider|mixed $provider
	 * @return \WP_Sitemaps_Provider|false|mixed
	 */
	public function filter_provider( $provider, string $name ) {
		if ( 'users' === $name && ( ! Options::get( 'sitemap_users' ) || Options::get( 'noindex_author' ) ) ) {
			return false;
		}
		return $provider;
	}

	/**
	 * @param array<string,\WP_Post_Type> $post_types
	 * @return array<string,\WP_Post_Type>
	 */
	public function filter_post_types( array $post_types ): array {
		unset( $post_types['attachment'] );
		foreach ( self::excluded() as $name ) {
			unset( $post_types[ $name ] );
		}
		return $post_types;
	}

	/**
	 * @param array<string,\WP_Taxonomy> $taxonomies
	 * @return array<string,\WP_Taxonomy>
	 */
	public function filter_taxonomies( array $taxonomies ): array {
		unset( $taxonomies['post_format'] );
		foreach ( self::excluded() as $name ) {
			unset( $taxonomies[ $name ] );
		}
		return $taxonomies;
	}

	/**
	 * Leave out posts marked noindex. The ID list is a small non-autoloaded
	 * option, so this avoids a slow meta query.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public function posts_query_args( array $args, string $post_type ): array {
		$exclude = PostMeta::noindex_ids();
		if ( 'page' === $post_type ) {
			// The posts page is listed by the archive, not as a page.
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page ) {
				$exclude[] = $posts_page;
			}
		}
		if ( $exclude ) {
			$existing             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $exclude ) ) );
		}
		return $args;
	}

	/**
	 * @param array<string,string> $entry
	 * @return array<string,string>
	 */
	public function posts_entry( array $entry, WP_Post $post ): array {
		$lastmod = self::lastmod( (string) $post->post_modified_gmt, (string) $post->post_date_gmt );
		if ( '' !== $lastmod ) {
			$entry['lastmod'] = $lastmod;
		}
		return $entry;
	}

	/**
	 * Skip empty terms and terms marked noindex.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public function taxonomies_query_args( array $args ): array {
		$args['hide_empty'] = true;
		$exclude            = TermMeta::noindex_ids();
		if ( $exclude ) {
			$args['exclude'] = array_values( array_unique( array_merge( array_map( 'intval', (array) ( $args['exclude'] ?? array() ) ), $exclude ) ) );
		}
		return $args;
	}

	/**
	 * W3C datetime for a GMT MySQL datetime, falling back to the publish date.
	 */
	public static function lastmod( string $modified_gmt, string $date_gmt ): string {
		$value = ( '' !== $modified_gmt && '0000-00-00 00:00:00' !== $modified_gmt ) ? $modified_gmt : $date_gmt;
		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			return '';
		}
		$ts = strtotime( $value . ' UTC' );
		return false === $ts ? '' : gmdate( 'Y-m-d\TH:i:s\Z', $ts );
	}

	/**
	 * @return string[]
	 */
	private static function excluded(): array {
		$list = Options::get( 'sitemap_exclude', array() );
		return is_array( $list ) ? array_map( 'strval', $list ) : array();
	}
}
