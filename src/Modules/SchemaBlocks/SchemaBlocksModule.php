<?php
/**
 * The SEO Schema block: FAQ, how-to, event, person, organization and article
 * type, added to the page's JSON-LD graph.
 *
 * Visible content is saved as plain HTML in the post, so it stays when the
 * plugin is removed. The block attributes are read only when the page
 * contains the block.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SchemaBlocks;

use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Support\Context;
use Featherweight\SEO\Support\PageType;
use Featherweight\SEO\Support\Text;

defined( 'ABSPATH' ) || exit;

final class SchemaBlocksModule implements Module {

	public const BLOCK = 'fwseo/schema';

	/** @var array<int,array<int,array<string,mixed>>> Block attributes per post ID. */
	private array $found = array();

	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'fwseo_schema_data', array( $this, 'article' ), 10, 2 );
		add_filter( 'fwseo_schema_graph', array( $this, 'graph' ), 10, 2 );
	}

	public function register_block(): void {
		wp_register_script( 'fwseo-schema-editor', plugins_url( '/', FWSEO_FILE ) . 'assets/schema-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-date', 'wp-i18n' ), FWSEO_VERSION, true );
		wp_set_script_translations( 'fwseo-schema-editor', 'featherweight-seo' );
		register_block_type( FWSEO_DIR . 'blocks/schema' );
	}

	/**
	 * An Article block sets the article type, also on pages that have no article node by default.
	 *
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public function article( array $data, Context $ctx ): array {
		$type = Nodes::article_type( $this->blocks( $ctx ) );
		if ( '' !== $type && $ctx->post ) {
			$article         = is_array( $data['article'] ?? null ) ? $data['article'] : array(
				'headline'    => Text::plain( get_the_title( $ctx->post ) ),
				'author_name' => $ctx->author_name(),
				'author_url'  => $ctx->author_url(),
			);
			$data['article'] = array( 'type' => $type ) + $article;
		}
		return $data;
	}

	/**
	 * @param array<string,mixed> $graph
	 * @return array<string,mixed>
	 */
	public function graph( array $graph, Context $ctx ): array {
		$blocks = $this->blocks( $ctx );
		if ( $blocks && is_array( $graph['@graph'] ?? null ) ) {
			$graph['@graph'] = array_merge( $graph['@graph'], Nodes::build( $blocks, $ctx->url(), wp_timezone() ) );
		}
		return $graph;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function blocks( Context $ctx ): array {
		if ( ! $ctx->post || ! in_array( $ctx->type, array( PageType::Singular, PageType::FrontPage ), true ) || post_password_required( $ctx->post ) ) {
			return array();
		}
		$id = (int) $ctx->post->ID;
		if ( ! isset( $this->found[ $id ] ) ) {
			$this->found[ $id ] = self::find( $ctx->post->post_content, 0 );
		}
		return $this->found[ $id ];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function find( string $content, int $depth ): array {
		// Parsing blocks is the slow part; skip it when neither our block nor a synced pattern is there.
		if ( $depth > 2 || ( ! str_contains( $content, '<!-- wp:' . self::BLOCK ) && ! str_contains( $content, '<!-- wp:block ' ) ) ) {
			return array();
		}
		return self::walk( parse_blocks( $content ), $depth );
	}

	/**
	 * @param array<int|string,array<string,mixed>> $blocks
	 * @return array<int,array<string,mixed>>
	 */
	private static function walk( array $blocks, int $depth ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$attrs = (array) ( $block['attrs'] ?? array() );
			if ( self::BLOCK === $block['blockName'] ) {
				$out[] = $attrs + array( 'type' => 'FAQ' ); // Default values are not stored in the post.
			} elseif ( 'core/block' === $block['blockName'] && ! empty( $attrs['ref'] ) ) {
				$pattern = get_post( (int) $attrs['ref'] );
				if ( $pattern && 'publish' === $pattern->post_status ) {
					$out = array_merge( $out, self::find( $pattern->post_content, $depth + 1 ) );
				}
			} elseif ( ! empty( $block['innerBlocks'] ) ) {
				$out = array_merge( $out, self::walk( (array) $block['innerBlocks'], $depth ) );
			}
		}
		return $out;
	}
}
