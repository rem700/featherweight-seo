<?php
/**
 * Counts kept during an import, and how they read to people.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import;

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
			'redirects_manual'   => array(),
			'redirects_live'     => array(),
			'settings'           => array(),
			'settings_manual'    => array(),
		);
	}

	/**
	 * Human-readable report lines.
	 *
	 * @param array<string,mixed> $r
	 * @return string[]
	 */
	public static function lines( array $r, bool $dry_run ): array {
		$verb  = $dry_run ? __( 'would be updated', 'calmora-seo' ) : __( 'updated', 'calmora-seo' );
		$lines = array(
			/* translators: 1: posts scanned, 2: posts changed, 3: verb, 4: posts kept. */
			sprintf( __( 'Posts with SEO data: %1$d. %2$d %3$s, %4$d already had the same or their own values.', 'calmora-seo' ), $r['posts_scanned'], $r['posts_changed'], $verb, $r['posts_kept'] ),
		);
		if ( $r['terms_scanned'] ) {
			/* translators: 1: terms scanned, 2: terms changed, 3: verb, 4: terms kept. */
			$lines[] = sprintf( __( 'Categories, tags and other terms with SEO data: %1$d. %2$d %3$s, %4$d already had the same or their own values.', 'calmora-seo' ), $r['terms_scanned'], $r['terms_changed'], $verb, $r['terms_kept'] );
		}
		$fields = array();
		foreach ( (array) $r['fields'] as $field => $count ) {
			if ( $count ) {
				$fields[] = ( self::field_labels()[ $field ] ?? $field ) . ': ' . $count;
			}
		}
		if ( $fields ) {
			/* translators: %s: list of field counts. */
			$lines[] = sprintf( __( 'Fields: %s.', 'calmora-seo' ), implode( ', ', $fields ) );
		}
		if ( $r['redirects_found'] ) {
			/* translators: 1: found, 2: imported, 3: skipped. */
			$lines[] = sprintf( __( 'Redirects found: %1$d, imported: %2$d, skipped: %3$d (pattern rules, duplicates or no target).', 'calmora-seo' ), $r['redirects_found'], $r['redirects_imported'], $r['redirects_skipped'] );
		}
		if ( $r['settings'] ) {
			/* translators: %s: setting names. */
			$lines[] = sprintf( __( 'Settings: %s.', 'calmora-seo' ), implode( ', ', self::setting_names( (array) $r['settings'] ) ) );
		}
		if ( in_array( 'noindex_types', (array) $r['settings'], true ) ) {
			$lines[] = __( 'Some post types or taxonomies were hidden from search as a whole, and this is kept. If single pages among them were allowed in search, check the list under Settings → Calmora SEO.', 'calmora-seo' );
		}
		return $lines;
	}

	/**
	 * What the import could not carry over and the owner may want to check.
	 *
	 * @param array<string,mixed> $r
	 * @return string[]
	 */
	public static function warnings( array $r ): array {
		$lines = array();
		if ( $r['settings_manual'] ) {
			/* translators: %s: list of settings. */
			$lines[] = sprintf( __( 'No matching setting here, add by hand if you still need it: %s.', 'calmora-seo' ), implode( ', ', (array) $r['settings_manual'] ) );
		}
		if ( $r['redirects_manual'] ) {
			/* translators: %s: list of redirects. */
			$lines[] = sprintf( __( 'Redirects with patterns are not supported. Add the addresses you need under Tools → Redirects: %s', 'calmora-seo' ), implode( ', ', (array) $r['redirects_manual'] ) );
		}
		if ( $r['redirects_live'] ) {
			/* translators: %s: list of redirects. */
			$lines[] = sprintf( __( 'A published page still exists at these addresses, and redirects work only where there is no page. Unpublish the page to let the redirect work: %s', 'calmora-seo' ), implode( ', ', (array) $r['redirects_live'] ) );
		}
		foreach ( (array) $r['unsupported'] as $label => $count ) {
			/* translators: 1: number of posts, 2: field name. */
			$lines[] = sprintf( __( 'Not carried over: %2$s on %1$d posts or terms (no matching field).', 'calmora-seo' ), $count, $label );
		}
		return $lines;
	}

	/**
	 * @return array<string,string>
	 */
	private static function field_labels(): array {
		return array(
			'title'          => __( 'titles', 'calmora-seo' ),
			'description'    => __( 'descriptions', 'calmora-seo' ),
			'canonical'      => __( 'canonical URLs', 'calmora-seo' ),
			'noindex'        => 'noindex',
			'nofollow'       => 'nofollow',
			'og_title'       => __( 'social titles', 'calmora-seo' ),
			'og_description' => __( 'social descriptions', 'calmora-seo' ),
			'og_image'       => __( 'social images', 'calmora-seo' ),
			'focus_keyword'  => __( 'focus keywords', 'calmora-seo' ),
		);
	}

	/**
	 * @param string[] $keys Setting keys.
	 * @return string[] Readable names without repeats.
	 */
	private static function setting_names( array $keys ): array {
		$names  = array();
		$groups = array(
			'title_types'       => __( 'templates of single content types', 'calmora-seo' ),
			'description_types' => __( 'templates of single content types', 'calmora-seo' ),
			'description_home'  => __( 'home page description', 'calmora-seo' ),
			'separator'         => __( 'title separator', 'calmora-seo' ),
			'og_default_image'  => __( 'default share image', 'calmora-seo' ),
			'twitter_site'      => __( 'X (Twitter) username', 'calmora-seo' ),
			'same_as'           => __( 'social profiles', 'calmora-seo' ),
			'sitemap_exclude'   => __( 'sitemap exclusions', 'calmora-seo' ),
			'local'             => __( 'local business details', 'calmora-seo' ),
		);
		$starts = array(
			'title_'     => __( 'title templates', 'calmora-seo' ),
			'noindex_'   => __( 'sections hidden from search', 'calmora-seo' ),
			'knowledge_' => __( 'organization or person', 'calmora-seo' ),
			'verify_'    => __( 'site verification codes', 'calmora-seo' ),
		);
		foreach ( $keys as $key ) {
			$name = $groups[ $key ] ?? '';
			foreach ( $starts as $start => $label ) {
				$name = '' === $name && str_starts_with( $key, $start ) ? $label : $name;
			}
			$names[] = '' !== $name ? $name : $key;
		}
		return array_values( array_unique( $names ) );
	}
}
