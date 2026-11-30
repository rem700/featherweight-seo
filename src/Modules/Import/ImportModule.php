<?php
/**
 * Import SEO data from Yoast SEO, Rank Math, All in One SEO and SEOPress.
 * Admin and WP-CLI only; nothing runs on the front end.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

use Featherweight\SEO\Modules\Import\Sources\Aioseo;
use Featherweight\SEO\Modules\Import\Sources\RankMath;
use Featherweight\SEO\Modules\Import\Sources\Seopress;
use Featherweight\SEO\Modules\Import\Sources\Source;
use Featherweight\SEO\Modules\Import\Sources\Yoast;
use Featherweight\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class ImportModule implements Module {

	/** Posts per batch in the admin screen; WP-CLI can use larger batches. */
	public const BATCH = 200;

	public function register(): void {
		if ( is_admin() ) {
			( new \Featherweight\SEO\Admin\ImportPage() )->register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'fwseo import', array( Cli::class, 'import' ) );
		}
	}

	/**
	 * @return array<string,Source>
	 */
	public static function sources(): array {
		$sources = array();
		foreach ( array( new Yoast(), new RankMath(), new Aioseo(), new Seopress() ) as $source ) {
			$sources[ $source->id() ] = $source;
		}

		/**
		 * Filters the import sources. Add your own Sources\Source implementations here.
		 *
		 * @param array<string,Source> $sources
		 */
		return (array) apply_filters( 'fwseo_import_sources', $sources );
	}

	/**
	 * Run a whole import (used by WP-CLI).
	 *
	 * @param string[]                $parts posts|terms|redirects|settings
	 * @param callable(int):void|null $progress Called after each batch with the posts scanned so far.
	 * @return array<string,mixed>
	 */
	public static function run( Source $source, array $parts, bool $dry_run, bool $overwrite, int $batch, ?callable $progress = null ): array {
		$importer = new Importer( $source, $dry_run, $overwrite );
		$report   = Importer::empty_report();
		if ( in_array( 'settings', $parts, true ) ) {
			$importer->settings( $report );
		}
		if ( in_array( 'redirects', $parts, true ) ) {
			$importer->redirects( $report );
		}
		if ( in_array( 'posts', $parts, true ) ) {
			$after = $importer->posts_batch( 0, $batch, $report );
			while ( null !== $after ) {
				if ( $progress ) {
					$progress( (int) $report['posts_scanned'] );
				}
				wp_cache_flush_runtime();
				$after = $importer->posts_batch( $after, $batch, $report );
			}
		}
		if ( in_array( 'terms', $parts, true ) ) {
			$after = $importer->terms_batch( 0, $batch, $report );
			while ( null !== $after ) {
				wp_cache_flush_runtime();
				$after = $importer->terms_batch( $after, $batch, $report );
			}
		}
		if ( ! $dry_run ) {
			\Featherweight\SEO\Plugin::refresh_rewrites();
		}
		return $report;
	}

	/**
	 * Human-readable report lines.
	 *
	 * @param array<string,mixed> $r
	 * @return string[]
	 */
	public static function report_lines( array $r, bool $dry_run ): array {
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
		foreach ( (array) $r['unsupported'] as $label => $count ) {
			/* translators: 1: number of posts, 2: field name. */
			$lines[] = sprintf( __( 'Not imported yet: %2$s on %1$d posts (no matching field in this version).', 'featherweight-seo' ), $count, $label );
		}
		return $lines;
	}
}
