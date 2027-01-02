<?php
/**
 * Runs an import in batches and builds a report. Works the same for a
 * dry run, which only counts what would change.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import;

use Calmora\SEO\Modules\Import\Sources\Source;
use Calmora\SEO\Modules\Redirects\Path;
use Calmora\SEO\Modules\Redirects\RedirectsModule;
use Calmora\SEO\Modules\Redirects\Store;
use Calmora\SEO\ObjectMeta;
use Calmora\SEO\Options;
use Calmora\SEO\PostMeta;
use Calmora\SEO\TermMeta;

defined( 'ABSPATH' ) || exit;

final class Importer {

	public const FIELDS = array( 'title', 'description', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_description', 'og_image', 'focus_keyword' );

	/** Redirects named one by one in the report. */
	private const NOTES = 20;

	/** Redirects checked for an existing page at the same address; each check is a query. */
	private const LIVE_CHECKS = 300;

	public function __construct(
		private readonly Source $source,
		private readonly bool $dry_run,
		private readonly bool $overwrite,
		private readonly Options $options,
		private readonly PostMeta $post_meta,
		private readonly TermMeta $term_meta,
		private readonly Store $redirects
	) {
	}

	/**
	 * Process one batch of posts after $after.
	 *
	 * @param array<string,mixed> $report Accumulated report, updated in place.
	 * @return int|null Last processed post ID, or null when done.
	 */
	public function posts_batch( int $after, int $limit, array &$report ): ?int {
		return $this->batch( 'posts', $after, $limit, $report );
	}

	/**
	 * Process one batch of taxonomy terms after $after.
	 *
	 * @param array<string,mixed> $report
	 */
	public function terms_batch( int $after, int $limit, array &$report ): ?int {
		return $this->batch( 'terms', $after, $limit, $report );
	}

	/**
	 * @param string              $kind posts|terms
	 * @param array<string,mixed> $report
	 */
	private function batch( string $kind, int $after, int $limit, array &$report ): ?int {
		$is_term = 'terms' === $kind;
		$ids     = $is_term ? $this->source->term_ids( $after, $limit ) : $this->source->post_ids( $after, $limit );
		if ( ! $ids ) {
			return null;
		}
		$rows = $is_term ? $this->source->terms( $ids ) : $this->source->posts( $ids );

		$this->meta( $kind )->batch(
			function () use ( $kind, $rows, &$report ): void {
				$this->import_rows( $kind, $rows, $report );
			}
		);
		return (int) end( $ids );
	}

	private function meta( string $kind ): ObjectMeta {
		return 'terms' === $kind ? $this->term_meta : $this->post_meta;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @param array<string,mixed>            $report
	 */
	private function import_rows( string $kind, array $rows, array &$report ): void {
		$meta = $this->meta( $kind );
		foreach ( $rows as $id => $incoming ) {
			++$report[ $kind . '_scanned' ];
			foreach ( (array) ( $incoming['unsupported'] ?? array() ) as $label ) {
				$report['unsupported'][ $label ] = ( $report['unsupported'][ $label ] ?? 0 ) + 1;
			}
			$exists = 'terms' === $kind ? get_term( $id ) instanceof \WP_Term : null !== get_post( $id );
			if ( ! $exists ) {
				continue;
			}
			$current                  = $meta->get( $id );
			$incoming                 = array_intersect_key( $incoming, $current ); // Only fields this object type stores.
			list( $merged, $changed ) = self::merge( $current, $incoming, $this->overwrite );
			if ( ! $changed ) {
				++$report[ $kind . '_kept' ];
				continue;
			}
			++$report[ $kind . '_changed' ];
			foreach ( $changed as $field ) {
				$report['fields'][ $field ] = ( $report['fields'][ $field ] ?? 0 ) + 1;
			}
			if ( ! $this->dry_run ) {
				$meta->save( $id, $merged );
			}
		}
	}

	/**
	 * Merge imported fields into existing ones.
	 *
	 * @param array<string,mixed> $existing
	 * @param array<string,mixed> $incoming
	 * @return array{0:array<string,mixed>,1:string[]} Merged values and the fields that changed.
	 */
	public static function merge( array $existing, array $incoming, bool $overwrite ): array {
		$merged  = $existing;
		$changed = array();
		foreach ( self::FIELDS as $field ) {
			$new = $incoming[ $field ] ?? null;
			if ( null === $new || '' === $new || false === $new ) {
				continue; // Nothing set in the source.
			}
			$old = $existing[ $field ] ?? '';
			if ( $old === $new ) {
				continue;
			}
			if ( ! $overwrite && '' !== $old && false !== $old ) {
				continue; // Keep what the user already set here.
			}
			$merged[ $field ] = $new;
			$changed[]        = $field;
		}
		return array( $merged, $changed );
	}

	/**
	 * @param array<string,mixed> $report
	 */
	public function redirects( array &$report ): void {
		$home = RedirectsModule::home_path();
		if ( ! $this->dry_run ) {
			$this->redirects->maybe_install();
		}
		foreach ( $this->source->redirects() as $r ) {
			++$report['redirects_found'];
			$source = Path::normalize( $r['source'], $home );
			$code   = Path::valid_code( $r['code'] );
			if ( $r['regex'] ) {
				self::note( $report, 'redirects_manual', $r['source'] );
			} elseif ( $report['redirects_found'] <= self::LIVE_CHECKS && '/' !== $source && url_to_postid( home_url( $source ) ) ) {
				self::note( $report, 'redirects_live', $r['source'] ); // Ours run only where no page exists.
			}
			if ( $r['regex'] || '/' === $source || ( 410 !== $code && '' === $r['target'] ) || ( ! $this->overwrite && $this->redirect_exists( $source ) ) ) {
				++$report['redirects_skipped'];
				continue;
			}
			++$report['redirects_imported'];
			if ( ! $this->dry_run ) {
				$this->redirects->save( $source, 410 === $code ? '' : $r['target'], $code );
			}
		}
	}

	/**
	 * @param array<string,mixed> $report
	 */
	private static function note( array &$report, string $key, string $text ): void {
		if ( count( $report[ $key ] ) < self::NOTES ) {
			$report[ $key ][] = $text;
		}
	}

	private function redirect_exists( string $source ): bool {
		return $this->redirects->installed() && null !== $this->redirects->find( $source );
	}

	/**
	 * Copy site settings that are still empty or at their defaults here
	 * (or all of them when overwriting).
	 *
	 * @param array<string,mixed> $report
	 */
	public function settings( array &$report ): void {
		$current  = $this->options->all();
		$defaults = Options::defaults();
		$update   = array();
		$incoming = $this->source->settings();

		$report['settings_manual'] = array_values( (array) ( $incoming['unsupported'] ?? array() ) );
		foreach ( $incoming as $key => $value ) {
			if ( ! array_key_exists( $key, $current ) || $current[ $key ] === $value ) {
				continue;
			}
			if ( $this->overwrite || $current[ $key ] === $defaults[ $key ] ) {
				$update[ $key ] = $value;
			}
		}
		$report['settings'] = array_keys( $update );
		if ( $update && ! $this->dry_run ) {
			update_option( Options::OPTION, array_merge( $current, $update ) );
			$this->options->flush_cache();
		}
	}
}
