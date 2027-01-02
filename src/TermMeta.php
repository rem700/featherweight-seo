<?php
/**
 * Per-term SEO fields for categories, tags and custom taxonomies.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

use Featherweight\SEO\Support\IdList;

defined( 'ABSPATH' ) || exit;

final class TermMeta extends ObjectMeta {

	public const NOINDEX_OPTION = 'fwseo_noindex_terms';

	public function __construct() {
		parent::__construct( 'term', new IdList( self::NOINDEX_OPTION ) );
	}

	protected function register_key(): void {
		register_meta(
			'term',
			self::KEY,
			array(
				'single'            => true,
				'type'              => 'object',
				'sanitize_callback' => array( Fields::class, 'sanitize' ),
				'auth_callback'     => static fn ( $allowed, $meta_key, $term_id ): bool => current_user_can( 'edit_term', (int) $term_id ),
				'show_in_rest'      => false,
			)
		);
	}
}
