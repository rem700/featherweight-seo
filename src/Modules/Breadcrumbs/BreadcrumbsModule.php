<?php
/**
 * Visible breadcrumbs: a block, the [fwseo_breadcrumbs] shortcode and the
 * fwseo_breadcrumbs() template function.
 *
 * The trail is the one the schema module already prints as BreadcrumbList,
 * so what visitors see and what search engines read never differ.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Breadcrumbs;

use Calmora\SEO\Modules\Module;
use Calmora\SEO\Modules\Schema\GraphBuilder;
use Calmora\SEO\Options;
use Calmora\SEO\Support\CurrentContext;

defined( 'ABSPATH' ) || exit;

final class BreadcrumbsModule implements Module {

	/** BreadcrumbList printed by this module, when the schema module is off. */
	private bool $schema_printed = false;

	public function __construct( private readonly Options $options, private readonly CurrentContext $context ) {
	}

	public function register(): void {
		require_once __DIR__ . '/functions.php';
		add_action( 'init', array( $this, 'register_block' ) );
		add_shortcode( 'fwseo_breadcrumbs', array( $this, 'html' ) );
		add_filter( 'fwseo_breadcrumbs', array( $this, 'home_label' ), 5 );
		add_action( 'init', array( $this, 'adopt_shortcodes' ), 99 );
	}

	/**
	 * Breadcrumb shortcodes of other SEO plugins keep working after a move,
	 * instead of showing as plain text. A plugin that is still active keeps its own.
	 */
	public function adopt_shortcodes(): void {
		foreach ( array( 'wpseo_breadcrumb', 'rank_math_breadcrumb', 'aioseo_breadcrumbs', 'seopress_breadcrumbs', 'tsf_breadcrumb', 'slim_seo_breadcrumbs' ) as $tag ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( $this, 'html' ) );
			}
		}
	}

	public function register_block(): void {
		wp_register_script( 'fwseo-breadcrumbs-editor', plugins_url( '/', FWSEO_FILE ) . 'assets/breadcrumbs-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ), FWSEO_VERSION, true );
		wp_set_script_translations( 'fwseo-breadcrumbs-editor', 'calmora-seo' );
		register_block_type( FWSEO_DIR . 'blocks/breadcrumbs', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * @param array<int,array{name:string,url:string}> $crumbs
	 * @return array<int,array{name:string,url:string}>
	 */
	public function home_label( array $crumbs ): array {
		$label = (string) $this->options->get( 'breadcrumbs_home' );
		if ( '' !== $label && isset( $crumbs[0] ) ) {
			$crumbs[0]['name'] = $label;
		}
		return $crumbs;
	}

	public function render_block(): string {
		return $this->build( get_block_wrapper_attributes( array( 'class' => 'fwseo-breadcrumbs' ) ) );
	}

	public function html(): string {
		return $this->build( 'class="fwseo-breadcrumbs"' );
	}

	private function build( string $attributes ): string {
		// Needs the main query: nothing to show in the admin, REST responses and feeds.
		if ( is_admin() || is_feed() || ! did_action( 'wp' ) ) {
			return '';
		}
		$crumbs = $this->context->get()->breadcrumbs();
		$html   = Trail::html( $crumbs, (string) $this->options->get( 'breadcrumbs_separator' ), (bool) $this->options->get( 'breadcrumbs_current' ), $attributes );
		if ( '' !== $html && ! $this->schema_printed && ! $this->options->module_enabled( 'schema' ) ) {
			$this->schema_printed = true;
			$html                .= '<script type="application/ld+json">' . GraphBuilder::encode( array( '@context' => 'https://schema.org' ) + GraphBuilder::breadcrumb_list( $crumbs, $this->context->get()->url() ) ) . '</script>';
		}
		return $html;
	}
}
