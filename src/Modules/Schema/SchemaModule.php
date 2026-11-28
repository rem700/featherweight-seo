<?php
/**
 * Prints one JSON-LD graph per page in wp_head.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Schema;

use Featherweight\SEO\Support\Text;
use Featherweight\SEO\Container;
use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Options;
use Featherweight\SEO\Support\Context;

defined( 'ABSPATH' ) || exit;

final class SchemaModule implements Module {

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
		add_action( 'wp_head', array( $this, 'print_graph' ), 2 );
	}

	public function print_graph(): void {
		if ( is_404() ) {
			return;
		}
		$graph = GraphBuilder::build( self::collect( $this->context() ) );

		/**
		 * Filters the Schema.org graph before it is printed.
		 *
		 * @param array<string,mixed> $graph
		 * @param Context             $ctx
		 */
		$graph = (array) apply_filters( 'fwseo_schema_graph', $graph, $this->context() );
		$json  = GraphBuilder::encode( $graph );
		if ( '' !== $json ) {
			echo '<script type="application/ld+json" class="fwseo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG.
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function collect( Context $ctx ): array {
		$name = (string) Options::get( 'knowledge_name', '' );

		$data = array(
			'home_url'         => home_url( '/' ),
			'site_name'        => $ctx->site_name(),
			'site_description' => Text::plain( (string) get_bloginfo( 'description', 'display' ) ),
			'search_url'       => home_url( '/?s={search_term_string}' ),
			'language'         => str_replace( '_', '-', (string) get_locale() ),
			'knowledge'        => array(
				'type' => (string) Options::get( 'knowledge_type', 'Organization' ),
				'name' => '' !== $name ? $name : $ctx->site_name(),
				'logo' => (string) Options::get( 'knowledge_logo', '' ),
			),
			'page'             => array(
				'url'         => $ctx->url(),
				'title'       => $ctx->title(),
				'description' => $ctx->description(),
				'type'        => self::page_type( $ctx ),
				'published'   => $ctx->is_singular_like() ? $ctx->published() : '',
				'modified'    => $ctx->is_singular_like() ? $ctx->modified() : '',
				'image'       => $ctx->image(),
			),
			'local'            => (array) Options::get( 'local', array() ),
			'breadcrumbs'      => $ctx->breadcrumbs(),
			'article'          => null,
		);

		if ( 'singular' === $ctx->type && $ctx->post && 'post' === $ctx->post->post_type ) {
			$data['article'] = array(
				'type'        => 'BlogPosting',
				'headline'    => Text::plain( (string) get_the_title( $ctx->post ) ),
				'author_name' => $ctx->author_name(),
				'author_url'  => $ctx->author_url(),
			);
		}

		/**
		 * Filters the data the schema graph is built from.
		 *
		 * @param array<string,mixed> $data
		 * @param Context             $ctx
		 */
		return (array) apply_filters( 'fwseo_schema_data', $data, $ctx );
	}

	private static function page_type( Context $ctx ): string {
		switch ( $ctx->type ) {
			case 'search':
				return 'SearchResultsPage';
			case 'author':
				return 'ProfilePage';
			case 'home':
			case 'posts_page':
			case 'term':
			case 'post_type_archive':
			case 'date':
				return 'CollectionPage';
		}
		return 'WebPage';
	}
}
