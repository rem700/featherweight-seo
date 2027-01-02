<?php
/**
 * Titles, meta description, canonical, robots, Open Graph and Twitter cards.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Meta;

use Calmora\SEO\Modules\Module;
use Calmora\SEO\Options;
use Calmora\SEO\Support\Context;
use Calmora\SEO\Support\CurrentContext;
use Calmora\SEO\Support\PageType;

defined( 'ABSPATH' ) || exit;

final class MetaModule implements Module {

	public function __construct( private readonly Options $options, private readonly CurrentContext $current ) {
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
		$ours = $this->current->get()->title();
		return '' !== $ours ? $ours : $title;
	}

	/**
	 * @param array<string,mixed> $robots
	 * @return array<string,mixed>
	 */
	public function robots( array $robots ): array {
		$ours = $this->current->get()->robots();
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
		$ctx = $this->current->get();
		echo self::render( $this->collect( $ctx ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
	}

	/**
	 * Gather tag values for the current page.
	 *
	 * @return array<string,mixed>
	 */
	public function collect( Context $ctx ): array {
		$data = array(
			'description'       => $ctx->description(),
			'canonical'         => $ctx->canonical(),
			'og_type'           => PageType::Singular === $ctx->type && $ctx->post && 'page' !== $ctx->post->post_type ? 'article' : 'website',
			'og_title'          => $ctx->og_title(),
			'og_description'    => $ctx->og_description(),
			'og_url'            => $ctx->url(),
			'site_name'         => $ctx->site_name(),
			'locale'            => (string) get_locale(),
			'locale_alternates' => array(),
			'image'             => $ctx->image(),
			'published'         => '',
			'modified'          => '',
			'twitter_site'      => (string) $this->options->get( 'twitter_site', '' ),
			'verify'            => array(),
		);
		if ( in_array( $ctx->type, array( PageType::Home, PageType::FrontPage ), true ) ) {
			$data['verify'] = array(
				'google-site-verification' => (string) $this->options->get( 'verify_google', '' ),
				'msvalidate.01'            => (string) $this->options->get( 'verify_bing', '' ),
				'p:domain_verify'          => (string) $this->options->get( 'verify_pinterest', '' ),
			);
		}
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

		foreach ( (array) ( $d['verify'] ?? array() ) as $name => $code ) {
			$meta( 'name', (string) $name, $code );
		}

		if ( ! $lines ) {
			return '';
		}
		return "<!-- Calmora SEO -->\n" . implode( "\n", $lines ) . "\n<!-- /Calmora SEO -->\n";
	}
}
