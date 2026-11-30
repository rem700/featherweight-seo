<?php
/**
 * Runs an import in batches and builds a report. Works the same for a
 * dry run, which only counts what would change.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

use Featherweight\SEO\Modules\Import\Sources\Source;
use Featherweight\SEO\Modules\Redirects\Path;
use Featherweight\SEO\Modules\Redirects\RedirectsModule;
use Featherweight\SEO\Modules\Redirects\Store;
use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\TermMeta;

defined( 'ABSPATH' ) || exit;

final class Importer {

	public const FIELDS = array( 'title', 'description', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_description', 'og_image' );

	private Source $source;

	private bool $dry_run;

	private bool $overwrite;

	public function __construct( Source $source, bool $dry_run, bool $overwrite ) {
		$this->source    = $source;
		$this->dry_run   = $dry_run;
		$this->overwrite = $overwrite;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function empty_report(): array {
		return array(
			'posts_scanned'      => 0,
			'posts_changed'      => 0,
			'posts_kept'         => 0,
			'terms_scanned'      => 0,
			'terms_changed'      => 0,
			'terms_kept'         => 0,
			'fields'             => array_fill_keys( self::FIELDS, 0 ),
			'unsupported'        => array(),
			'redirects_found'    => 0,
			'redirects_imported' => 0,
			'redirects_skipped'  => 0,
			'settings'           => array(),
		);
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

		// Write the noindex list once per batch, not once per object.
		$noindex = $is_term ? TermMeta::noindex() : PostMeta::noindex();
		$noindex->begin();
		try {
			$this->import_rows( $kind, $rows, $report );
		} finally {
			$noindex->commit();
		}
		return (int) end( $ids );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @param array<string,mixed>            $report
	 */
	private function import_rows( string $kind, array $rows, array &$report ): void {
		$is_term = 'terms' === $kind;
		foreach ( $rows as $id => $incoming ) {
			$report[ $kind . '_scanned' ]++;
			foreach ( (array) ( $incoming['unsupported'] ?? array() ) as $label ) {
				$report['unsupported'][ $label ] = ( $report['unsupported'][ $label ] ?? 0 ) + 1;
			}
			$exists = $is_term ? get_term( $id ) instanceof \WP_Term : null !== get_post( $id );
			if ( ! $exists ) {
				continue;
			}
			$current                  = $is_term ? TermMeta::get( $id ) : PostMeta::get( $id );
			$incoming                 = array_intersect_key( $incoming, $current ); // Only fields this object type stores.
			list( $merged, $changed ) = self::merge( $current, $incoming, $this->overwrite );
			if ( ! $changed ) {
				$report[ $kind . '_kept' ]++;
				continue;
			}
			$report[ $kind . '_changed' ]++;
			foreach ( $changed as $field ) {
				$report['fields'][ $field ] = ( $report['fields'][ $field ] ?? 0 ) + 1;
			}
			if ( ! $this->dry_run ) {
				if ( $is_term ) {
					TermMeta::save( $id, $merged );
				} else {
					PostMeta::save( $id, $merged );
				}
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
			Store::maybe_install();
		}
		foreach ( $this->source->redirects() as $r ) {
			$report['redirects_found']++;
			$source = Path::normalize( $r['source'], $home );
			$code   = Path::valid_code( $r['code'] );
			if ( $r['regex'] || '/' === $source || ( 410 !== $code && '' === $r['target'] ) || ( ! $this->overwrite && $this->redirect_exists( $source ) ) ) {
				$report['redirects_skipped']++;
				continue;
			}
			$report['redirects_imported']++;
			if ( ! $this->dry_run ) {
				Store::save( $source, 410 === $code ? '' : $r['target'], $code );
			}
		}
	}

	private function redirect_exists( string $source ): bool {
		return get_option( Store::DB_VERSION_OPTION ) === Store::DB_VERSION && null !== Store::find( $source );
	}

	/**
	 * Copy site settings that are still empty or at their defaults here
	 * (or all of them when overwriting).
	 *
	 * @param array<string,mixed> $report
	 */
	public function settings( array &$report ): void {
		$current  = Options::all();
		$defaults = Options::defaults();
		$update   = array();
		foreach ( $this->source->settings() as $key => $value ) {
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
			Options::flush_cache();
		}
	}
}
