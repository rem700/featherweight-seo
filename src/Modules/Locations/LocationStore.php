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

	/** On the location: ID of the page about it. */
	public const PAGE_KEY = '_fwseo_location_page';

	/** On that page: IDs of its locations. WordPress loads it with the page, so a page view needs no extra query. */
	public const LINK_KEY = '_fwseo_page_location';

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
		$old = $this->page_id( $id );
		if ( $old > 0 && $old !== $page_id ) {
			delete_post_meta( $old, self::LINK_KEY, $id );
		}
		if ( $page_id > 0 ) {
			update_post_meta( $id, self::PAGE_KEY, $page_id );
			if ( ! in_array( $id, $this->linked_ids( $page_id ), true ) ) {
				add_post_meta( $page_id, self::LINK_KEY, $id );
			}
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
	 * @return int[]
	 */
	private function linked_ids( int $page_id ): array {
		return array_map( 'intval', (array) get_post_meta( $page_id, self::LINK_KEY, false ) );
	}

	/**
	 * Published locations this page is about.
	 *
	 * @return \WP_Post[]
	 */
	public function for_page( int $page_id ): array {
		return array_values( array_filter( array_map( array( $this, 'find' ), $this->linked_ids( $page_id ) ) ) );
	}

	/** A published location, or null for anything else. */
	public function find( int $id ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ? $post : null;
	}

	/**
	 * Published locations in menu order, then by name.
	 *
	 * @return \WP_Post[]
	 */
	public function all(): array {
		return get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => self::LIMIT,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
	}
}
