<?php
/**
 * SEO fields for categories, tags and custom taxonomy terms, stored as
 * one termmeta row per term. Same fields and rules as PostMeta.
 *
 * WordPress primes term meta for the queried term, so reading this on an
 * archive page costs no extra SQL.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class TermMeta {

	public const KEY = '_fwseo';

	/** Non-autoloaded list of noindexed term IDs, read only by sitemaps. */
	private static ?Support\IdList $noindex = null;

	public const NOINDEX_OPTION = 'fwseo_noindex_terms';

	public static function register(): void {
		register_meta(
			'term',
			self::KEY,
			array(
				'single'            => true,
				'type'              => 'object',
				'sanitize_callback' => array( PostMeta::class, 'sanitize' ),
				'auth_callback'     => static function ( $allowed, $meta_key, $term_id ): bool {
					return current_user_can( 'edit_term', (int) $term_id );
				},
				'show_in_rest'      => false,
			)
		);
		foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'on_meta_change' ), 10, 3 );
		}
	}

	/**
	 * @return array<string,string|bool>
	 */
	public static function get( int $term_id ): array {
		$stored = get_term_meta( $term_id, self::KEY, true );
		return array_merge( PostMeta::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @param array<string,mixed> $values
	 */
	public static function save( int $term_id, array $values ): void {
		if ( $term_id < 1 ) {
			return;
		}
		$clean = PostMeta::sanitize( $values );
		if ( PostMeta::defaults() === $clean ) {
			delete_term_meta( $term_id, self::KEY );
			return;
		}
		update_term_meta( $term_id, self::KEY, $clean );
	}

	/**
	 * @param int|int[] $meta_id
	 * @param int       $term_id
	 * @param string    $meta_key
	 */
	public static function on_meta_change( $meta_id, $term_id, $meta_key ): void {
		if ( self::KEY !== $meta_key ) {
			return;
		}
		$term_id = (int) $term_id;
		self::noindex()->set( $term_id, ! empty( self::get( $term_id )['noindex'] ) );
	}

	/**
	 * @return int[]
	 */
	public static function noindex_ids(): array {
		return self::noindex()->all();
	}

	/**
	 * The noindex ID list. Call begin()/commit() on it around bulk changes.
	 */
	public static function noindex(): Support\IdList {
		if ( null === self::$noindex ) {
			self::$noindex = new Support\IdList( self::NOINDEX_OPTION );
		}
		return self::$noindex;
	}
}
