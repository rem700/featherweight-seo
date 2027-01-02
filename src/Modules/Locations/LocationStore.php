<?php
/**
 * Locations are posts of a private post type with one meta row each.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Locations;

use Featherweight\SEO\Modules\Schema\LocalBusiness;

defined( 'ABSPATH' ) || exit;

final class LocationStore {

	public const POST_TYPE = 'fwseo_location';

	public const KEY = '_fwseo_location';

	/** ID of the page about this location, kept in its own row so it can be looked up. */
	public const PAGE_KEY = '_fwseo_location_page';

	private const LIMIT = 200;

	/**
	 * @param mixed $values
	 * @return array<string,string>
	 */
	public static function sanitize( $values ): array {
		$values = is_array( $values ) ? $values : array();
		$out    = array();
		foreach ( array_keys( Location::defaults() ) as $key ) {
			$value       = is_scalar( $values[ $key ] ?? null ) ? (string) $values[ $key ] : '';
			$out[ $key ] = 'hours' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		}
		$out['subtype'] = LocalBusiness::subtype( $out['subtype'] );
		$out['email']   = sanitize_email( $out['email'] );
		return $out;
	}

	/**
	 * @param array<string,mixed> $values
	 */
	public function save( int $id, array $values, int $page_id ): void {
		if ( $id < 1 ) {
			return;
		}
		update_post_meta( $id, self::KEY, self::sanitize( $values ) );
		if ( $page_id > 0 ) {
			update_post_meta( $id, self::PAGE_KEY, $page_id );
		} else {
			delete_post_meta( $id, self::PAGE_KEY );
		}
	}

	/**
	 * @return array<string,string>
	 */
	public function get( int $id ): array {
		$stored = get_post_meta( $id, self::KEY, true );
		return array_merge( Location::defaults(), is_array( $stored ) ? array_map( 'strval', $stored ) : array() );
	}

	public function page_id( int $id ): int {
		return (int) get_post_meta( $id, self::PAGE_KEY, true );
	}

	/**
	 * Published locations in menu order, then by name.
	 *
	 * @param int $page_id Only locations linked to this page; 0 for all.
	 * @return \WP_Post[]
	 */
	public function all( int $page_id = 0 ): array {
		$args = array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => self::LIMIT,
			'orderby'                => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( $page_id ) {
			$args['meta_key']   = self::PAGE_KEY; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = (string) $page_id; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The table of locations is tiny.
		}
		return get_posts( $args );
	}
}
