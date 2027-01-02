<?php
/**
 * Image SEO: fills missing alt and title attributes while a page is
 * rendered and serves an image sitemap. Stored content is never changed.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Images;

use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\Support\Text;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

final class ImagesModule implements Module {

	/** Posts looked through per sitemap page. */
	public const POSTS_PER_PAGE = 500;

	/** Transient prefix, followed by the page number. */
	public const CACHE_PREFIX = 'fwseo_images_';

	public function __construct( private readonly Options $options, private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		if ( $this->options->get( 'images_alt' ) || $this->options->get( 'images_title' ) ) {
			add_filter( 'wp_content_img_tag', array( $this, 'content_image' ), 10, 3 );
			add_filter( 'wp_get_attachment_image_attributes', array( $this, 'attachment_image' ), 20, 2 );
		}
		if ( $this->options->get( 'images_sitemap' ) ) {
			add_action( 'init', array( $this, 'maybe_serve_sitemap' ), 99 );
			add_filter( 'robots_txt', array( $this, 'robots_txt' ), 1, 2 );
		}
	}

	/**
	 * @param string|mixed $tag
	 * @param string|mixed $context
	 * @param int|mixed    $attachment_id 0 when the image is not from the Media Library.
	 */
	public function content_image( $tag, $context, $attachment_id ): string {
		$tag  = (string) $tag;
		$text = $this->text_for( (int) $attachment_id, preg_match( '/\ssrc\s*=\s*["\']([^"\']+)/i', $tag, $m ) ? $m[1] : '' );
		return AltText::fill_tag( $tag, $this->options->get( 'images_alt' ) ? $text : '', $this->options->get( 'images_title' ) ? $text : '' );
	}

	/**
	 * @param array<string,mixed> $attr
	 * @return array<string,mixed>
	 */
	public function attachment_image( array $attr, WP_Post $attachment ): array {
		if ( is_admin() || in_array( $attr['role'] ?? '', array( 'presentation', 'none' ), true ) || 'true' === ( $attr['aria-hidden'] ?? '' ) ) {
			return $attr;
		}
		foreach ( array( 'alt', 'title' ) as $name ) {
			if ( $this->options->get( 'images_' . $name ) && '' === trim( (string) ( $attr[ $name ] ?? '' ) ) ) {
				$attr[ $name ] = esc_attr( $this->text_for( (int) $attachment->ID, '' ) );
				if ( 'title' === $name && '' === $attr[ $name ] ) {
					unset( $attr[ $name ] );
				}
			}
		}
		return $attr;
	}

	/**
	 * Alt text from the Media Library, else the attachment title or file
	 * name when it is readable, else the title of the post.
	 */
	private function text_for( int $attachment_id, string $src ): string {
		$text = '';
		if ( $attachment_id ) {
			$text = Text::plain( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
			if ( '' === $text ) {
				$text = AltText::readable( Text::plain( get_the_title( $attachment_id ) ) );
			}
		}
		if ( '' === $text && '' !== $src ) {
			$text = AltText::readable( (string) wp_parse_url( $src, PHP_URL_PATH ) );
		}
		if ( '' === $text ) {
			$text = Text::plain( get_the_title() );
		}

		/**
		 * Filters the text used for a missing alt or title attribute.
		 *
		 * @param string $text
		 * @param int    $attachment_id 0 when the image is not from the Media Library.
		 * @param string $src           Image address, '' for images printed by the theme.
		 */
		return (string) apply_filters( 'fwseo_image_text', $text, $attachment_id, $src );
	}

	/**
	 * @param string|mixed $output
	 * @param bool|mixed   $is_public
	 */
	public function robots_txt( $output, $is_public ): string {
		$output = (string) $output;
		return $is_public ? rtrim( $output ) . "\nSitemap: " . esc_url_raw( home_url( '/image-sitemap.xml' ) ) . "\n" : $output;
	}

	public function maybe_serve_sitemap(): void {
		$page = ImageSitemap::requested( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), home_url( '/' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only matched against a fixed pattern.
		if ( null === $page ) {
			return;
		}
		$xml = get_option( 'blog_public' ) ? $this->sitemap( $page ) : '';
		if ( '' === $xml ) {
			status_header( 404 );
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built and escaped in ImageSitemap.
		exit;
	}

	/** Sitemap XML for a page, the index for page 0, or '' for a page that does not exist. Cached for an hour. */
	public function sitemap( int $page ): string {
		$key = self::CACHE_PREFIX . $page;
		$xml = get_transient( $key );
		if ( ! is_string( $xml ) ) {
			$xml = $this->build( $page );
			if ( '' !== $xml ) {
				set_transient( $key, $xml, HOUR_IN_SECONDS );
			}
		}
		return $xml;
	}

	private function build( int $page ): string {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ), (array) $this->options->get( 'sitemap_exclude', array() ), (array) $this->options->get( 'noindex_types', array() ) ) );
		if ( ! $types ) {
			return '';
		}
		$query = new WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'post__not_in'           => $this->post_meta->noindex_ids(),
				'has_password'           => false,
				'posts_per_page'         => 0 === $page ? 1 : self::POSTS_PER_PAGE,
				'paged'                  => max( 1, $page ),
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'ignore_sticky_posts'    => true,
				'fields'                 => 0 === $page ? 'ids' : '',
				'update_post_term_cache' => false,
			)
		);
		if ( 0 === $page ) {
			return ImageSitemap::index( home_url( '/' ), (int) ceil( $query->found_posts / self::POSTS_PER_PAGE ) );
		}
		if ( ! $query->posts ) {
			return '';
		}
		update_post_thumbnail_cache( $query );

		$home  = home_url( '/' );
		$pages = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$images   = ImageSitemap::extract( $post->post_content, $home );
			$featured = get_the_post_thumbnail_url( $post, 'full' );
			if ( $featured ) {
				array_unshift( $images, $featured );
			}
			$pages[] = array(
				'url'    => (string) get_permalink( $post ),
				/**
				 * Filters the images listed for a post in the image sitemap.
				 *
				 * @param string[] $images Absolute URLs.
				 * @param WP_Post  $post
				 */
				'images' => array_values( array_unique( (array) apply_filters( 'fwseo_sitemap_images', $images, $post ) ) ),
			);
		}
		return ImageSitemap::urlset( $pages );
	}
}
