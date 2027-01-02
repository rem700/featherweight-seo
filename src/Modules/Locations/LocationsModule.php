<?php
/**
 * Local SEO for several locations: address data, a block and shortcode with
 * a map, and one LocalBusiness node per location.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Locations;

use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Support\Context;
use Featherweight\SEO\Support\PageType;
use Featherweight\SEO\Support\Text;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class LocationsModule implements Module {

	private const BLOCK = 'fwseo/locations';

	/** Maps printed on this page, for unique frame names. */
	private int $maps = 0;

	public function __construct( private readonly LocationStore $store ) {
	}

	public function register(): void {
		add_action( 'init', array( $this, 'init' ) );
		add_shortcode( 'fwseo_locations', array( $this, 'shortcode' ) );
		add_filter( 'fwseo_schema_graph', array( $this, 'graph' ), 10, 2 );
		if ( is_admin() ) {
			add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
			( new LocationEditor( $this->store ) )->register();
		}
	}

	public function init(): void {
		register_post_type(
			LocationStore::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Locations', 'featherweight-seo' ),
					'singular_name'      => __( 'Location', 'featherweight-seo' ),
					'add_new'            => __( 'Add location', 'featherweight-seo' ),
					'add_new_item'       => __( 'Add location', 'featherweight-seo' ),
					'edit_item'          => __( 'Edit location', 'featherweight-seo' ),
					'search_items'       => __( 'Search locations', 'featherweight-seo' ),
					'not_found'          => __( 'No locations yet.', 'featherweight-seo' ),
					'not_found_in_trash' => __( 'No locations in the Trash.', 'featherweight-seo' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'options-general.php',
				'capability_type' => 'page',
				'map_meta_cap'    => true,
				'supports'        => array( 'title', 'page-attributes' ),
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
		wp_register_script( 'fwseo-locations-editor', plugins_url( '/', FWSEO_FILE ) . 'assets/locations-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), FWSEO_VERSION, true );
		wp_set_script_translations( 'fwseo-locations-editor', 'featherweight-seo' );
		register_block_type( FWSEO_DIR . 'blocks/locations', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/** Names for the block's location list. */
	public function editor_data(): void {
		$list = array_map(
			static fn( WP_Post $p ): array => array(
				'value' => (int) $p->ID,
				'label' => Text::plain( $p->post_title ),
			),
			$this->store->all()
		);
		wp_add_inline_script( 'fwseo-locations-editor', 'window.fwseoLocations = ' . wp_json_encode( $list, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * @param array<string,mixed> $attributes
	 */
	public function render_block( array $attributes ): string {
		$html = $this->html( (int) ( $attributes['location'] ?? 0 ), (bool) ( $attributes['map'] ?? true ) );
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * [fwseo_locations] shows all, [fwseo_locations id="12" map="no"] one without a map.
	 *
	 * @param array<string,string>|string $atts
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'  => '0',
				'map' => 'yes',
			),
			(array) $atts,
			'fwseo_locations'
		);
		$html = $this->html( (int) $atts['id'], ! in_array( strtolower( $atts['map'] ), array( 'no', '0', 'false' ), true ) );
		return '' === $html ? '' : '<div class="fwseo-locations">' . $html . '</div>';
	}

	/**
	 * @return WP_Post[]
	 */
	private function pick( int $id ): array {
		if ( ! $id ) {
			return $this->store->all();
		}
		$post = get_post( $id );
		return $post && LocationStore::POST_TYPE === $post->post_type && 'publish' === $post->post_status ? array( $post ) : array();
	}

	private function html( int $id, bool $map ): string {
		$locations = $this->pick( $id );
		$items     = '';
		$first_map = '';
		$frame     = 'fwseo-map-' . ( $this->maps + 1 );
		$with_map  = count( array_filter( $locations, fn( WP_Post $p ): bool => '' !== Location::map_url( $this->store->get( (int) $p->ID ) ) ) );
		foreach ( $locations as $post ) {
			$data    = $this->store->get( (int) $post->ID );
			$map_url = $map ? Location::map_url( $data ) : '';
			if ( '' === $first_map ) {
				$first_map = $map_url;
			}
			// With several places on one map, each gets a link that opens it in the same frame. No script needed.
			$items .= $this->item( $post, $data, $with_map > 1 ? $map_url : '', $frame );
		}
		if ( '' !== $first_map ) {
			++$this->maps;
			$items = '<iframe name="' . esc_attr( $frame ) . '" src="' . esc_url( $first_map ) . '" title="' . esc_attr__( 'Map', 'featherweight-seo' ) . '" loading="lazy" style="width:100%;height:350px;border:0"></iframe>' . $items;
		}
		return $items;
	}

	/**
	 * @param array<string,string> $data
	 */
	private function item( WP_Post $post, array $data, string $map_url, string $frame ): string {
		$name = esc_html( Text::plain( $post->post_title ) );
		$page = $this->store->page_id( (int) $post->ID );
		if ( $page && 'publish' === get_post_status( $page ) && get_queried_object_id() !== $page ) {
			$name = '<a href="' . esc_url( (string) get_permalink( $page ) ) . '">' . $name . '</a>';
		}
		$lines   = array( '<strong>' . $name . '</strong>' );
		$address = Location::address( $data );
		if ( '' !== $address ) {
			$lines[] = esc_html( $address );
		}
		if ( '' !== $data['phone'] ) {
			$lines[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $data['phone'] ) ) . '">' . esc_html( $data['phone'] ) . '</a>';
		}
		if ( '' !== $data['email'] ) {
			$lines[] = '<a href="' . esc_url( 'mailto:' . $data['email'] ) . '">' . esc_html( $data['email'] ) . '</a>';
		}
		foreach ( Location::hours( $data['hours'], self::day_names() ) as $line ) {
			$lines[] = esc_html( $line );
		}
		$links = array();
		if ( '' !== $map_url ) {
			$links[] = '<a href="' . esc_url( $map_url ) . '" target="' . esc_attr( $frame ) . '">' . esc_html__( 'Show on the map', 'featherweight-seo' ) . '</a>';
		}
		$directions = Location::directions_url( $data );
		if ( '' !== $directions ) {
			$links[] = '<a href="' . esc_url( $directions ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'featherweight-seo' ) . '</a>';
		}
		if ( $links ) {
			$lines[] = implode( ' · ', $links );
		}
		return '<p class="fwseo-location">' . implode( '<br />', $lines ) . '</p>';
	}

	/**
	 * @return array<string,string>
	 */
	private static function day_names(): array {
		global $wp_locale;
		$out = array();
		foreach ( array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ) as $i => $day ) {
			$out[ $day ] = (string) $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $i ) );
		}
		return $out;
	}

	/**
	 * Add a node for each location this page is about or shows.
	 *
	 * @param array<string,mixed> $graph
	 * @return array<string,mixed>
	 */
	public function graph( array $graph, Context $ctx ): array {
		if ( ! $ctx->post || ! in_array( $ctx->type, array( PageType::Singular, PageType::FrontPage ), true ) || ! is_array( $graph['@graph'] ?? null ) ) {
			return $graph;
		}
		$locations = array();
		foreach ( array_merge( $this->store->all( (int) $ctx->post->ID ), $this->shown( $ctx->post ) ) as $post ) {
			$locations[ (int) $post->ID ] = $post;
		}
		$parent = '';
		foreach ( $graph['@graph'] as $node ) {
			if ( str_ends_with( (string) ( $node['@id'] ?? '' ), '#organization' ) ) {
				$parent = (string) $node['@id'];
			}
		}
		foreach ( $locations as $id => $post ) {
			$page = $this->store->page_id( $id );
			$url  = $page && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : $ctx->url();
			$node = Location::node( $this->store->get( $id ), $id, Text::plain( $post->post_title ), $url, $parent );
			if ( $node ) {
				$graph['@graph'][] = $node;
			}
		}
		return $graph;
	}

	/**
	 * Locations printed by blocks and shortcodes in the content.
	 *
	 * @return WP_Post[]
	 */
	private function shown( WP_Post $post ): array {
		$out = array();
		if ( preg_match_all( '/<!-- wp:' . preg_quote( self::BLOCK, '/' ) . '\s+(\{.*?\})?\s*\/-->/', $post->post_content, $m ) ) {
			foreach ( $m[1] as $json ) {
				$attributes = json_decode( $json, true );
				$out        = array_merge( $out, $this->pick( (int) ( is_array( $attributes ) ? $attributes['location'] ?? 0 : 0 ) ) );
			}
		}
		if ( preg_match_all( '/\[fwseo_locations\b([^\]]*)\]/', $post->post_content, $m ) ) {
			foreach ( $m[1] as $atts ) {
				$atts = (array) shortcode_parse_atts( $atts );
				$out  = array_merge( $out, $this->pick( (int) ( $atts['id'] ?? 0 ) ) );
			}
		}
		return $out;
	}
}
