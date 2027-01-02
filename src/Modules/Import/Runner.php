<?php
/**
 * Creates importers and runs whole imports.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

use Featherweight\SEO\Modules\Import\Sources\Source;
use Featherweight\SEO\Modules\Redirects\Store;
use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\Rewrites;
use Featherweight\SEO\TermMeta;

defined( 'ABSPATH' ) || exit;

final class Runner {

	public function __construct(
		private readonly Options $options,
		private readonly PostMeta $post_meta,
		private readonly TermMeta $term_meta,
		private readonly Store $redirects,
		private readonly Rewrites $rewrites
	) {
	}

	public function importer( Source $source, bool $dry_run, bool $overwrite ): Importer {
		return new Importer( $source, $dry_run, $overwrite, $this->options, $this->post_meta, $this->term_meta, $this->redirects );
	}

	/**
	 * Run a whole import in one go (used by WP-CLI).
	 *
	 * @param string[]                $parts posts|terms|redirects|settings
	 * @param callable(int):void|null $progress Called after each batch with the posts scanned so far.
	 * @return array<string,mixed>
	 */
	public function run( Source $source, array $parts, bool $dry_run, bool $overwrite, int $batch, ?callable $progress = null ): array {
		$importer = $this->importer( $source, $dry_run, $overwrite );
		$report   = Report::start();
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
			$this->finish();
		}
		return $report;
	}

	/** Call after the last batch of an import that wrote data. */
	public function finish(): void {
		$this->rewrites->refresh();
	}
}
