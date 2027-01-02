<?php
/**
 * Counts kept during an import, and how they read to people.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

defined( 'ABSPATH' ) || exit;

final class Report {

	/**
	 * @return array<string,mixed>
	 */
	public static function start(): array {
		return array(
			'posts_scanned'      => 0,
			'posts_changed'      => 0,
			'posts_kept'         => 0,
			'terms_scanned'      => 0,
			'terms_changed'      => 0,
			'terms_kept'         => 0,
			'fields'             => array_fill_keys( Importer::FIELDS, 0 ),
			'unsupported'        => array(),
			'redirects_found'    => 0,
			'redirects_imported' => 0,
			'redirects_skipped'  => 0,
			'settings'           => array(),
		);
	}

	/**
	 * Human-readable report lines.
	 *
	 * @param array<string,mixed> $r
	 * @return string[]
	 */
	public static function lines( array $r, bool $dry_run ): array {
		$verb  = $dry_run ? __( 'would be updated', 'featherweight-seo' ) : __( 'updated', 'featherweight-seo' );
		$lines = array(
			/* translators: 1: posts scanned, 2: posts changed, 3: verb, 4: posts kept. */
			sprintf( __( 'Posts with SEO data: %1$d. %2$d %3$s, %4$d already had the same or their own values.', 'featherweight-seo' ), $r['posts_scanned'], $r['posts_changed'], $verb, $r['posts_kept'] ),
		);
		if ( $r['terms_scanned'] ) {
			/* translators: 1: terms scanned, 2: terms changed, 3: verb, 4: terms kept. */
			$lines[] = sprintf( __( 'Categories, tags and other terms with SEO data: %1$d. %2$d %3$s, %4$d already had the same or their own values.', 'featherweight-seo' ), $r['terms_scanned'], $r['terms_changed'], $verb, $r['terms_kept'] );
		}
		$fields = array();
		foreach ( (array) $r['fields'] as $field => $count ) {
			if ( $count ) {
				$fields[] = $field . ': ' . $count;
			}
		}
		if ( $fields ) {
			/* translators: %s: list of field counts. */
			$lines[] = sprintf( __( 'Fields: %s.', 'featherweight-seo' ), implode( ', ', $fields ) );
		}
		/* translators: 1: found, 2: imported, 3: skipped. */
		$lines[] = sprintf( __( 'Redirects found: %1$d, imported: %2$d, skipped: %3$d (regex rules, duplicates or no target).', 'featherweight-seo' ), $r['redirects_found'], $r['redirects_imported'], $r['redirects_skipped'] );
		if ( $r['settings'] ) {
			/* translators: %s: setting names. */
			$lines[] = sprintf( __( 'Settings: %s.', 'featherweight-seo' ), implode( ', ', (array) $r['settings'] ) );
		}
		if ( in_array( 'noindex_types', (array) $r['settings'], true ) ) {
			$lines[] = __( 'Some post types or taxonomies were hidden from search as a whole, and this is kept. If single pages among them were allowed in search, check the list under Settings → Featherweight SEO.', 'featherweight-seo' );
		}
		foreach ( (array) $r['unsupported'] as $label => $count ) {
			/* translators: 1: number of posts, 2: field name. */
			$lines[] = sprintf( __( 'Not imported yet: %2$s on %1$d posts (no matching field in this version).', 'featherweight-seo' ), $count, $label );
		}
		return $lines;
	}
}
