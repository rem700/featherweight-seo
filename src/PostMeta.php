<?php
/**
 * Per-post SEO fields, stored as one meta row per post.
 *
 * WordPress primes post meta for every post in the main query, so reading
 * this on the front end costs no extra SQL.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class PostMeta {

	public const KEY = '_fwseo';

	/** Non-autoloaded list of noindexed post IDs, read only by sitemaps and llms.txt. */
	private static ?Support\IdList $noindex = null;

	public const NOINDEX_OPTION = 'fwseo_noindex_ids';

	/**
	 * @return array<string,string|bool>
	 */
	public static function defaults(): array {
		return array(
			'title'          => '',
			'description'    => '',
			'canonical'      => '',
			'noindex'        => false,
			'nofollow'       => false,
			'og_title'       => '',
			'og_description' => '',
			'og_image'       => '',
		);
	}

	public static function register(): void {
		register_post_meta(
			'',
			self::KEY,
			array(
				'single'            => true,
				'type'              => 'object',
				'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'title'          => array( 'type' => 'string' ),
							'description'    => array( 'type' => 'string' ),
							'canonical'      => array( 'type' => 'string' ),
							'noindex'        => array( 'type' => 'boolean' ),
							'nofollow'       => array( 'type' => 'boolean' ),
							'og_title'       => array( 'type' => 'string' ),
							'og_description' => array( 'type' => 'string' ),
							'og_image'       => array( 'type' => 'string' ),
						),
					),
				),
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);

		add_action( 'updated_post_meta', array( self::class, 'on_meta_change' ), 10, 3 );
		add_action( 'added_post_meta', array( self::class, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( self::class, 'on_meta_change' ), 10, 3 );
	}

	/**
	 * @return array<string,string|bool>
	 */
	public static function get( int $post_id ): array {
		$stored = get_post_meta( $post_id, self::KEY, true );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @param array<string,mixed> $values
	 */
	public static function save( int $post_id, array $values ): void {
		if ( $post_id < 1 ) {
			return;
		}
		$clean = self::sanitize( $values );
		if ( self::defaults() === $clean ) {
			delete_post_meta( $post_id, self::KEY );
			return;
		}
		update_post_meta( $post_id, self::KEY, $clean );
	}

	/**
	 * @param mixed $values
	 * @return array<string,string|bool>
	 */
	public static function sanitize( $values ): array {
		$values = is_array( $values ) ? $values : array();
		return array(
			'title'          => sanitize_text_field( (string) ( $values['title'] ?? '' ) ),
			'description'    => sanitize_textarea_field( (string) ( $values['description'] ?? '' ) ),
			'canonical'      => esc_url_raw( (string) ( $values['canonical'] ?? '' ) ),
			'noindex'        => ! empty( $values['noindex'] ),
			'nofollow'       => ! empty( $values['nofollow'] ),
			'og_title'       => sanitize_text_field( (string) ( $values['og_title'] ?? '' ) ),
			'og_description' => sanitize_textarea_field( (string) ( $values['og_description'] ?? '' ) ),
			'og_image'       => esc_url_raw( (string) ( $values['og_image'] ?? '' ) ),
		);
	}

	/**
	 * Keep the noindex ID list in sync whenever our meta row changes.
	 *
	 * @param int|int[] $meta_id
	 * @param int       $post_id
	 * @param string    $meta_key
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( self::KEY !== $meta_key ) {
			return;
		}
		$post_id = (int) $post_id;
		self::noindex()->set( $post_id, ! empty( self::get( $post_id )['noindex'] ) );

		/**
		 * Fires when a post's SEO fields change.
		 *
		 * @param int $post_id
		 */
		do_action( 'fwseo_post_meta_changed', $post_id );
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
