<?php
/**
 * AI visibility: /llms.txt and robots.txt rules for AI crawlers.
 *
 * No AI features run inside the plugin; this only controls how AI
 * crawlers see the site.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\AiVisibility;

use Calmora\SEO\Support\Text;
use Calmora\SEO\Modules\Module;
use Calmora\SEO\Options;
use Calmora\SEO\PostMeta;
use Calmora\SEO\Support\Template;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class AiVisibilityModule implements Module {

	public const CACHE_KEY = 'fwseo_llms_txt';

	/** Links per section; keeps the file small and generation cheap. */
	public const LIMIT = 50;

	public function __construct( private readonly Options $options, private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 20, 2 );

		if ( $this->options->get( 'llms_enabled' ) ) {
			add_action( 'init', array( $this, 'maybe_serve_llms_txt' ), 99 );
		}

		add_action( 'save_post', array( $this, 'flush' ) );
		add_action( 'deleted_post', array( $this, 'flush' ) );
		add_action( 'fwseo_post_meta_changed', array( $this, 'flush' ) );
		add_action( 'update_option_' . Options::OPTION, array( $this, 'flush' ) );
		add_action( 'update_option_blogname', array( $this, 'flush' ) );
		add_action( 'update_option_blogdescription', array( $this, 'flush' ) );
	}

	/**
	 * @param string     $output
	 * @param bool|mixed $is_public
	 */
	public function robots_txt( $output, $is_public ): string {
		$output = (string) $output;
		if ( ! $is_public ) {
			return $output;
		}
		$blocked = $this->options->get( 'ai_block', array() );
		$rules   = Crawlers::robots_rules( is_array( $blocked ) ? $blocked : array() );
		if ( '' === $rules ) {
			return $output;
		}
		return rtrim( $output ) . "\n\n" . $rules;
	}

	public function maybe_serve_llms_txt(): void {
		if ( ! self::is_llms_request( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), (string) home_url( '/' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared, never output.
			return;
		}
		if ( ! get_option( 'blog_public' ) ) {
			status_header( 404 );
			exit;
		}
		$body = get_transient( self::CACHE_KEY );
		if ( ! is_string( $body ) ) {
			$body = $this->generate();
			set_transient( self::CACHE_KEY, $body, DAY_IN_SECONDS );
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text response.
		exit;
	}

	/**
	 * Does this request URI point at /llms.txt under the site's home path?
	 */
	public static function is_llms_request( string $request_uri, string $home_url ): bool {
		$path      = (string) parse_url( $request_uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$home_path = (string) parse_url( $home_url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$home_path = '/' . trim( $home_path, '/' );
		$expected  = rtrim( $home_path, '/' ) . '/llms.txt';
		return $path === $expected;
	}

	public function generate(): string {
		$exclude  = $this->post_meta->noindex_ids();
		$sections = array();

		$front                                    = (int) get_option( 'page_on_front' );
		$pages                                    = get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'publish',
				'posts_per_page'         => self::LIMIT,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'post__not_in'           => $exclude,
				'has_password'           => false,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		$sections[ __( 'Pages', 'calmora-seo' ) ] = $this->links( $pages, $front );

		$posts = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'posts_per_page'         => self::LIMIT,
				'post__not_in'           => $exclude,
				'has_password'           => false,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		$sections[ __( 'Recent posts', 'calmora-seo' ) ] = $this->links( $posts, 0 );

		/**
		 * Filters llms.txt sections before the file is built.
		 *
		 * @param array<string,array<int,array{title:string,url:string,description?:string}>> $sections
		 */
		$sections = (array) apply_filters( 'fwseo_llms_sections', $sections );

		return LlmsTxt::build(
			Text::plain( (string) get_bloginfo( 'name', 'display' ) ),
			Text::plain( (string) get_bloginfo( 'description', 'display' ) ),
			(string) $this->options->get( 'llms_intro', '' ),
			$sections
		);
	}

	/**
	 * @param WP_Post[] $posts
	 * @return array<int,array{title:string,url:string,description:string}>
	 */
	private function links( array $posts, int $skip_id ): array {
		$out = array();
		foreach ( $posts as $post ) {
			if ( (int) $post->ID === $skip_id ) {
				continue;
			}
			$meta  = $this->post_meta->get( (int) $post->ID );
			$desc  = '' !== $meta['description'] ? (string) $meta['description'] : Text::plain( (string) $post->post_excerpt );
			$out[] = array(
				'title'       => Text::plain( get_the_title( $post ) ),
				'url'         => (string) get_permalink( $post ),
				'description' => Template::excerpt( $desc, 160 ),
			);
		}
		return $out;
	}

	public function flush(): void {
		delete_transient( self::CACHE_KEY );
	}
}
