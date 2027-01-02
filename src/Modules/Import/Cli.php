<?php
/**
 * WP-CLI: wp fwseo import <source> [--dry-run] [--overwrite] [--only=<parts>] [--batch=<n>]
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

use Featherweight\SEO\Modules\Import\Sources\Registry;

defined( 'ABSPATH' ) || exit;

final class Cli {

	public function __construct( private readonly Registry $sources, private readonly Runner $runner ) {
	}

	/**
	 * Import SEO data from another plugin.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : yoast, rankmath, aioseo or seopress.
	 *
	 * [--dry-run]
	 * : Report what would change without writing anything.
	 *
	 * [--overwrite]
	 * : Replace values already set in Featherweight SEO.
	 *
	 * [--only=<parts>]
	 * : Comma-separated: posts, terms, redirects, settings. Default: all.
	 *
	 * [--batch=<n>]
	 * : Posts per batch. Default: 500.
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function import( array $args, array $assoc ): void {
		$sources = $this->sources->all();
		$id      = (string) ( $args[0] ?? '' );
		if ( ! isset( $sources[ $id ] ) ) {
			\WP_CLI::error( 'Unknown source. Use one of: ' . implode( ', ', array_keys( $sources ) ) );
		}
		$parts  = isset( $assoc['only'] ) ? array_map( 'trim', explode( ',', $assoc['only'] ) ) : array( 'posts', 'terms', 'redirects', 'settings' );
		$dry    = isset( $assoc['dry-run'] );
		$report = $this->runner->run(
			$sources[ $id ],
			$parts,
			$dry,
			isset( $assoc['overwrite'] ),
			max( 1, (int) ( $assoc['batch'] ?? 500 ) ),
			static function ( int $done ): void {
				\WP_CLI::log( 'Posts processed: ' . $done );
			}
		);
		foreach ( Report::lines( $report, $dry ) as $line ) {
			\WP_CLI::log( $line );
		}
		\WP_CLI::success( $dry ? 'Dry run finished, nothing was written.' : 'Import finished.' );
	}
}
