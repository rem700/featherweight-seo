<?php
/**
 * Titles, meta description, canonical, robots, Open Graph and Twitter cards.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Meta;

use Featherweight\SEO\Container;
use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Options;
use Featherweight\SEO\Support\Context;

defined( 'ABSPATH' ) || exit;

final class MetaModule implements Module {

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	private function context(): Context {
		return $this->container->get( Context::class );
	}

	public function register(): void {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( $this, 'document_title' ), 15 );
		add_filter( 'wp_title', array( $this, 'document_title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );

		// We print our own canonical so it follows custom values and pagination rules.
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( $this, 'print_head' ), 1 );
	}

	/**
	 * @param mixed $title
	 * @return mixed
	 */
	public function document_title( $title ) {
		$ours = $this->context()->title();
		return '' !== $ours ? $ours : $title;
	}

	/**
	 * @param array<string,mixed> $robots
	 * @return array<string,mixed>
	 */
	public function robots( array $robots ): array {
		$ours = $this->context()->robots();
		if ( $ours['noindex'] ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
		}
		if ( $ours['nofollow'] ) {
			$robots['nofollow'] = true;
			unset( $robots['follow'] );
		}
		return $robots;
	}

	public function print_head(): void {
		$ctx = $this->context();
		echo self::render( self::collect( $ctx ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
	}

	/**
	 * Gather tag values for the current page.
	 *
	 * @return array<string,mixed>
	 */
	public static function collect( Context $ctx ): array {
		$data = array(
			'description'       => $ctx->description(),
			'canonical'         => $ctx->canonical(),
			'og_type'           => 'singular' === $ctx->type && $ctx->post && 'page' !== $ctx->post->post_type ? 'article' : 'website',
			'og_title'          => $ctx->og_title(),
			'og_description'    => $ctx->og_description(),
			'og_url'            => $ctx->url(),
			'site_name'         => $ctx->site_name(),
			'locale'            => (string) get_locale(),
			'locale_alternates' => array(),
			'image'             => $ctx->image(),
			'published'         => '',
			'modified'          => '',
			'twitter_site'      => (string) Options::get( 'twitter_site', '' ),
		);
		if ( 'article' === $data['og_type'] ) {
			$data['published'] = $ctx->published();
			$data['modified']  = $ctx->modified();
		}

		/**
		 * Filters the values used for meta, Open Graph and Twitter tags.
		 *
		 * @param array<string,mixed> $data
		 * @param Context             $ctx
		 */
		return (array) apply_filters( 'fwseo_head_data', $data, $ctx );
	}

	/**
	 * Turn collected values into HTML. Empty values print nothing.
	 *
	 * @param array<string,mixed> $d
	 */
	public static function render( array $d ): string {
		$lines = array();
		$meta  = static function ( string $attr, string $key, $value ) use ( &$lines ): void {
			$value = (string) $value;
			if ( '' !== $value ) {
				$lines[] = sprintf( '<meta %s="%s" content="%s" />', $attr, esc_attr( $key ), esc_attr( $value ) );
			}
		};

		$meta( 'name', 'description', $d['description'] ?? '' );
		if ( ! empty( $d['canonical'] ) ) {
			$lines[] = sprintf( '<link rel="canonical" href="%s" />', esc_url( (string) $d['canonical'] ) );
		}

		$meta( 'property', 'og:locale', $d['locale'] ?? '' );
		foreach ( (array) ( $d['locale_alternates'] ?? array() ) as $alt ) {
			$meta( 'property', 'og:locale:alternate', $alt );
		}
		$meta( 'property', 'og:type', $d['og_type'] ?? 'website' );
		$meta( 'property', 'og:title', $d['og_title'] ?? '' );
		$meta( 'property', 'og:description', $d['og_description'] ?? ( $d['description'] ?? '' ) );
		$meta( 'property', 'og:url', isset( $d['og_url'] ) ? esc_url_raw( (string) $d['og_url'] ) : '' );
		$meta( 'property', 'og:site_name', $d['site_name'] ?? '' );
		$meta( 'property', 'article:published_time', $d['published'] ?? '' );
		$meta( 'property', 'article:modified_time', $d['modified'] ?? '' );

		$image = isset( $d['image'] ) && is_array( $d['image'] ) ? $d['image'] : null;
		if ( $image ) {
			$meta( 'property', 'og:image', esc_url_raw( (string) $image['url'] ) );
			if ( ! empty( $image['width'] ) && ! empty( $image['height'] ) ) {
				$meta( 'property', 'og:image:width', (int) $image['width'] );
				$meta( 'property', 'og:image:height', (int) $image['height'] );
			}
			$meta( 'property', 'og:image:alt', $image['alt'] ?? '' );
		}

		$meta( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' );
		$site = ltrim( (string) ( $d['twitter_site'] ?? '' ), '@' );
		$meta( 'name', 'twitter:site', '' !== $site ? '@' . $site : '' );

		if ( ! $lines ) {
			return '';
		}
		return "<!-- Featherweight SEO -->\n" . implode( "\n", $lines ) . "\n<!-- /Featherweight SEO -->\n";
	}
}
