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

	public function __construct(
		private readonly Options $options,
		private readonly PostMeta $post_meta,
		private readonly TermMeta $term_meta
	) {
	}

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
			wp_safe_redirect( home_url( self::legacy_target( $path, array( $this, 'provider_for' ) ) ), 301, 'Featherweight SEO' );
			exit;
		}
	}

	/**
	 * Where an old sitemap address should go: "page-sitemap2.xml" from Yoast,
	 * Rank Math or SEOPress becomes "wp-sitemap-posts-page-2.xml"; indexes and
	 * anything unknown go to the core index.
	 *
	 * @param callable $resolve Maps an object name to "posts", "taxonomies", "users" or "".
	 */
	public static function legacy_target( string $path, callable $resolve ): string {
		$file = strtolower( basename( $path ) );
		if ( preg_match( '/^([a-z0-9_-]+?)[-_]sitemap(\d*)\.xml$/', $file, $m ) ) {
			$provider = (string) $resolve( $m[1] );
			$page     = max( 1, (int) $m[2] );
			if ( 'users' === $provider ) {
				return '/wp-sitemap-users-' . $page . '.xml';
			}
			if ( 'posts' === $provider || 'taxonomies' === $provider ) {
				return '/wp-sitemap-' . $provider . '-' . $m[1] . '-' . $page . '.xml';
			}
		}
		return '/wp-sitemap.xml';
	}

	/**
	 * Which core sitemap provider lists an object name, if any is enabled.
	 */
	public function provider_for( string $name ): string {
		if ( in_array( $name, array( 'author', 'authors', 'user', 'users' ), true ) ) {
			return ( $this->options->get( 'sitemap_users' ) && ! $this->options->get( 'noindex_author' ) ) ? 'users' : '';
		}
		if ( post_type_exists( $name ) && is_post_type_viewable( $name ) ) {
			return isset( $this->filter_post_types( array( $name => true ) )[ $name ] ) ? 'posts' : '';
		}
		if ( taxonomy_exists( $name ) && is_taxonomy_viewable( $name ) ) {
			return isset( $this->filter_taxonomies( array( $name => true ) )[ $name ] ) ? 'taxonomies' : '';
		}
		return '';
	}

	public static function is_legacy_sitemap( string $path ): bool {
		$file = strtolower( basename( $path ) );
		if ( 0 === strpos( $file, 'wp-sitemap' ) ) {
			return false;
		}
		return 1 === preg_match( '/^(?:[a-z0-9_-]+[-_])?sitemaps?(?:_index)?\d*\.xml$/', $file );
	}

	/**
	 * @param \WP_Sitemaps_Provider|mixed $provider
	 * @return \WP_Sitemaps_Provider|false|mixed
	 */
	public function filter_provider( $provider, string $name ) {
		if ( 'users' === $name && ( ! $this->options->get( 'sitemap_users' ) || $this->options->get( 'noindex_author' ) ) ) {
			return false;
		}
		return $provider;
	}

	/**
	 * @param array<string,mixed> $post_types Name => WP_Post_Type.
	 * @return array<string,mixed>
	 */
	public function filter_post_types( array $post_types ): array {
		unset( $post_types['attachment'] );
		foreach ( $this->excluded() as $name ) {
			unset( $post_types[ $name ] );
		}
		return $post_types;
	}

	/**
	 * @param array<string,mixed> $taxonomies Name => WP_Taxonomy.
	 * @return array<string,mixed>
	 */
	public function filter_taxonomies( array $taxonomies ): array {
		unset( $taxonomies['post_format'] );
		foreach ( $this->excluded() as $name ) {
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
		$exclude = $this->post_meta->noindex_ids();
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
		$exclude            = $this->term_meta->noindex_ids();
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
	private function excluded(): array {
		return array_map( 'strval', array_merge( (array) $this->options->get( 'sitemap_exclude', array() ), (array) $this->options->get( 'noindex_types', array() ) ) );
	}
}
