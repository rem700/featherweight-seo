<?php
/**
 * Edit screen of a location. No JavaScript.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Locations;

use Featherweight\SEO\Modules\Schema\LocalBusiness;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class LocationEditor {

	private const NONCE = 'fwseo_location_nonce';

	public function __construct( private readonly LocationStore $store ) {
	}

	public function register(): void {
		add_action( 'add_meta_boxes_' . LocationStore::POST_TYPE, array( $this, 'add_box' ) );
		add_action( 'save_post_' . LocationStore::POST_TYPE, array( $this, 'save' ) );
		add_filter( 'manage_' . LocationStore::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . LocationStore::POST_TYPE . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
	}

	public function add_box(): void {
		add_meta_box( 'fwseo-location', __( 'Address and opening hours', 'featherweight-seo' ), array( $this, 'render' ), LocationStore::POST_TYPE, 'normal', 'high' );
	}

	public function title_placeholder( string $text, WP_Post $post ): string {
		return LocationStore::POST_TYPE === $post->post_type ? __( 'Name of the location, e.g. "Rose Studio – City Centre"', 'featherweight-seo' ) : $text;
	}

	/**
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public function columns( array $columns ): array {
		unset( $columns['date'] );
		return $columns + array(
			'fwseo_address' => __( 'Address', 'featherweight-seo' ),
			'fwseo_use'     => __( 'Shortcode', 'featherweight-seo' ),
		);
	}

	public function column( string $column, int $post_id ): void {
		if ( 'fwseo_address' === $column ) {
			echo esc_html( Location::address( $this->store->get( $post_id ) ) );
		} elseif ( 'fwseo_use' === $column ) {
			echo '<code>[fwseo_locations id="' . esc_html( (string) $post_id ) . '"]</code>';
		}
	}

	public function render( WP_Post $post ): void {
		$data   = $this->store->get( (int) $post->ID );
		$fields = array(
			'street'      => __( 'Street address', 'featherweight-seo' ),
			'postal'      => __( 'Postal code', 'featherweight-seo' ),
			'city'        => __( 'City', 'featherweight-seo' ),
			'region'      => __( 'Region or state', 'featherweight-seo' ),
			'country'     => __( 'Country code (e.g. UA, US, DE)', 'featherweight-seo' ),
			'phone'       => __( 'Phone', 'featherweight-seo' ),
			'email'       => __( 'Email', 'featherweight-seo' ),
			'price_range' => __( 'Price range (e.g. $$)', 'featherweight-seo' ),
			'lat'         => __( 'Latitude', 'featherweight-seo' ),
			'lng'         => __( 'Longitude', 'featherweight-seo' ),
		);
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="fwseo-location-subtype">' . esc_html__( 'Business type', 'featherweight-seo' ) . '</label></th><td><select id="fwseo-location-subtype" name="fwseo_location[subtype]">';
		foreach ( LocalBusiness::SUBTYPES as $subtype ) {
			echo '<option value="' . esc_attr( $subtype ) . '"' . selected( $data['subtype'], $subtype, false ) . '>' . esc_html( $subtype ) . '</option>';
		}
		echo '</select></td></tr>';
		foreach ( $fields as $key => $label ) {
			$id = 'fwseo-location-' . $key;
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="regular-text" id="' . esc_attr( $id ) . '" name="fwseo_location[' . esc_attr( $key ) . ']" value="' . esc_attr( $data[ $key ] ) . '" />';
			if ( 'lng' === $key ) {
				echo '<p class="description">' . esc_html__( 'Needed for the map. In Google Maps, right-click the place to copy both numbers.', 'featherweight-seo' ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '<tr><th scope="row"><label for="fwseo-location-hours">' . esc_html__( 'Opening hours', 'featherweight-seo' ) . '</label></th><td><textarea class="large-text code" rows="4" id="fwseo-location-hours" name="fwseo_location[hours]" placeholder="Mo-Fr 09:00-18:00&#10;Sa 10:00-16:00">' . esc_textarea( $data['hours'] ) . '</textarea><p class="description">' . esc_html__( 'One rule per line: days (Mo Tu We Th Fr Sa Su, ranges like Mo-Fr or lists like Mo,We) and hours. Days not listed are treated as closed.', 'featherweight-seo' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="fwseo-location-page">' . esc_html__( 'Page about this location', 'featherweight-seo' ) . '</label></th><td>';
		wp_dropdown_pages(
			array(
				'id'                => 'fwseo-location-page',
				'name'              => 'fwseo_location_page',
				'selected'          => absint( $this->store->page_id( (int) $post->ID ) ),
				'show_option_none'  => esc_html__( '— None —', 'featherweight-seo' ),
				'option_none_value' => '0',
			)
		);
		echo '<p class="description">' . esc_html__( 'That page gets the structured data of this location. A page that shows locations with the block or shortcode gets it too.', 'featherweight-seo' ) . '</p></td></tr></table>';
	}

	public function save( int $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$input = isset( $_POST['fwseo_location'] ) && is_array( $_POST['fwseo_location'] ) ? wp_unslash( $_POST['fwseo_location'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in LocationStore::save().
		$this->store->save( $post_id, $input, isset( $_POST['fwseo_location_page'] ) ? absint( $_POST['fwseo_location_page'] ) : 0 );
	}
}
