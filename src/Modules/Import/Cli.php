<?php
/**
 * WP-CLI: wp fwseo import [<source>] [--dry-run] [--switch] [--overwrite] [--only=<parts>] [--batch=<n>]
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import;

use Calmora\SEO\Modules\Import\Sources\Registry;

defined( 'ABSPATH' ) || exit;

final class Cli {

	public function __construct( private readonly Registry $sources, private readonly Runner $runner ) {
	}

	/**
	 * Import SEO data from another plugin.
	 *
	 * ## OPTIONS
	 *
	 * [<source>]
	 * : yoast, rankmath, aioseo, seopress, tsf or slimseo. Default: the active SEO plugin, or the only one with data.
	 *
	 * [--dry-run]
	 * : Report what would change without writing anything.
	 *
	 * [--switch]
	 * : Deactivate the other plugin after the import.
	 *
	 * [--overwrite]
	 * : Replace values already set in Calmora SEO.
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
		$id      = (string) ( $args[0] ?? $this->guess() );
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
		foreach ( Report::warnings( $report ) as $line ) {
			\WP_CLI::warning( $line );
		}
		if ( ! $dry && isset( $assoc['switch'] ) ) {
			if ( OldPlugin::deactivate( $sources[ $id ] ) ) {
				\WP_CLI::log( $sources[ $id ]->label() . ' deactivated.' );
			} else {
				\WP_CLI::warning( $sources[ $id ]->label() . ' was not deactivated: it is not active on this site, or it is active for the whole network.' );
			}
		}
		\WP_CLI::success( $dry ? 'Dry run finished, nothing was written.' : 'Import finished.' );
	}

	private function guess(): string {
		$found = $this->sources->detected();
		if ( 1 === count( $found ) || ( $found && OldPlugin::active_files( reset( $found ) ) ) ) {
			return reset( $found )->id();
		}
		return '';
	}
}
