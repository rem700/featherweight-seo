<?php
/**
 * Prints one JSON-LD graph per page in wp_head.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Schema;

use Calmora\SEO\Support\Text;
use Calmora\SEO\Modules\Module;
use Calmora\SEO\Options;
use Calmora\SEO\Support\Context;
use Calmora\SEO\Support\CurrentContext;
use Calmora\SEO\Support\PageType;

defined( 'ABSPATH' ) || exit;

final class SchemaModule implements Module {

	public function __construct( private readonly Options $options, private readonly CurrentContext $current ) {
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
		$graph = GraphBuilder::build( $this->collect( $this->current->get() ) );

		/**
		 * Filters the Schema.org graph before it is printed.
		 *
		 * @param array<string,mixed> $graph
		 * @param Context             $ctx
		 */
		$graph = (array) apply_filters( 'fwseo_schema_graph', $graph, $this->current->get() );
		$json  = GraphBuilder::encode( $graph );
		if ( '' !== $json ) {
			echo '<script type="application/ld+json" class="fwseo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG.
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public function collect( Context $ctx ): array {
		$name = (string) $this->options->get( 'knowledge_name', '' );

		$data = array(
			'home_url'         => home_url( '/' ),
			'site_name'        => $ctx->site_name(),
			'site_description' => Text::plain( (string) get_bloginfo( 'description', 'display' ) ),
			'search_url'       => home_url( '/?s={search_term_string}' ),
			'language'         => str_replace( '_', '-', (string) get_locale() ),
			'knowledge'        => array(
				'type' => (string) $this->options->get( 'knowledge_type', 'Organization' ),
				'name' => '' !== $name ? $name : $ctx->site_name(),
				'logo' => (string) $this->options->get( 'knowledge_logo', '' ),
				'same' => (array) $this->options->get( 'same_as', array() ),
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
			'local'            => (array) $this->options->get( 'local', array() ),
			'breadcrumbs'      => $ctx->breadcrumbs(),
			'article'          => null,
		);

		if ( PageType::Singular === $ctx->type && $ctx->post && 'post' === $ctx->post->post_type ) {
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
		return match ( $ctx->type ) {
			PageType::Search => 'SearchResultsPage',
			PageType::Author => 'ProfilePage',
			PageType::Home, PageType::PostsPage, PageType::Term, PageType::PostTypeArchive, PageType::Date => 'CollectionPage',
			default => 'WebPage',
		};
	}
}
