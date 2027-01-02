<?php
/**
 * Per-post SEO fields.
 *
 * WordPress primes post meta for every post in the main query, so reading
 * this on the front end costs no extra SQL.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

use Featherweight\SEO\Support\IdList;

defined( 'ABSPATH' ) || exit;

final class PostMeta extends ObjectMeta {

	public const NOINDEX_OPTION = 'fwseo_noindex_ids';

	public function __construct() {
		parent::__construct( 'post', new IdList( self::NOINDEX_OPTION ) );
	}

	protected function register_key(): void {
		register_post_meta(
			'',
			self::KEY,
			array(
				'single'            => true,
				'type'              => 'object',
				'default'           => Fields::defaults(),
				'auth_callback'     => static fn ( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
				'show_in_rest'      => array( 'schema' => Fields::rest_schema() ),
				'sanitize_callback' => array( Fields::class, 'sanitize' ),
			)
		);
	}

	protected function changed( int $id ): void {
		/**
		 * Fires when a post's SEO fields change.
		 *
		 * @param int $post_id
		 */
		do_action( 'fwseo_post_meta_changed', $id );
	}
}
