<?php
/**
 * Database access for redirects and the 404 log.
 *
 * Two small tables with a unique index on the path, so every lookup is
 * one indexed query.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Redirects;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- This class is the only access to the plugin's own tables, which have no WordPress API. Rows are read only on 404s and in the admin.

final class Store {

	public const DB_VERSION        = '1';
	public const DB_VERSION_OPTION = 'fwseo_redirects_db';

	/** How long 404 log rows are kept. */
	public const LOG_DAYS = 30;

	/** Most rows the 404 log may hold; new paths are dropped beyond it. */
	public const LOG_MAX_ROWS = 5000;

	/** Cached row count of the 404 log, so a 404 rarely needs COUNT(*). */
	public const LOG_COUNT_CACHE = 'fwseo_404_count';

	public function __construct( private readonly \wpdb $db ) {
	}

	public function redirects_table(): string {
		$wpdb = $this->db;
		return $wpdb->prefix . 'fwseo_redirects';
	}

	public function log_table(): string {
		$wpdb = $this->db;
		return $wpdb->prefix . 'fwseo_404';
	}

	/** Whether the tables exist in their current version. */
	public function installed(): bool {
		return get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION;
	}

	/** Create or upgrade tables when the schema version changes. */
	public function maybe_install(): void {
		$wpdb = $this->db;
		if ( $this->installed() ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		// Paths are capped at 190 chars so the unique index fits utf8mb4 limits.
		dbDelta(
			'CREATE TABLE ' . $this->redirects_table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(190) NOT NULL,
				target text NOT NULL,
				code smallint(3) unsigned NOT NULL DEFAULT 301,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime NULL DEFAULT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source (source)
			) $charset;"
		);
		dbDelta(
			'CREATE TABLE ' . $this->log_table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				path varchar(190) NOT NULL,
				referrer varchar(255) NOT NULL DEFAULT '',
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY path (path),
				KEY last_seen (last_seen)
			) $charset;"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * @return array{id:int,source:string,target:string,code:int}|null
	 */
	public function find( string $source ): ?array {
		$wpdb = $this->db;
		$row  = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, source, target, code FROM %i WHERE source = %s LIMIT 1', $this->redirects_table(), $source ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'     => (int) $row['id'],
			'source' => (string) $row['source'],
			'target' => (string) $row['target'],
			'code'   => (int) $row['code'],
		);
	}

	/**
	 * Insert or replace the redirect for a source path.
	 */
	public function save( string $source, string $target, int $code ): bool {
		$wpdb   = $this->db;
		$source = substr( $source, 0, 190 );
		$result = $wpdb->query(
			(string) $wpdb->prepare(
				'INSERT INTO %i (source, target, code, created) VALUES (%s, %s, %d, %s)
				ON DUPLICATE KEY UPDATE target = VALUES(target), code = VALUES(code)',
				$this->redirects_table(),
				$source,
				$target,
				Path::valid_code( $code ),
				current_time( 'mysql', true )
			)
		);
		if ( false !== $result ) {
			// A fixed URL no longer needs to be in the 404 log.
			$wpdb->delete( $this->log_table(), array( 'path' => $source ) );
		}
		return false !== $result;
	}

	public function delete( int $id ): void {
		$wpdb = $this->db;
		$wpdb->delete( $this->redirects_table(), array( 'id' => $id ), array( '%d' ) );
	}

	public function delete_source( string $source ): void {
		$wpdb = $this->db;
		$wpdb->delete( $this->redirects_table(), array( 'source' => $source ) );
	}

	public function hit( int $id ): void {
		$wpdb = $this->db;
		$wpdb->query( (string) $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', $this->redirects_table(), current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Point existing redirects that end at $old_path to $new_target, so a
	 * second URL change never creates a chain.
	 */
	public function retarget( string $old_url, string $new_target ): void {
		$wpdb = $this->db;
		$wpdb->update( $this->redirects_table(), array( 'target' => $new_target ), array( 'target' => $old_url ) );
	}

	/**
	 * Count a 404. Known paths are one UPDATE; a new path is inserted only
	 * while the log holds fewer than LOG_MAX_ROWS rows.
	 */
	public function log_404( string $path, string $referrer ): void {
		$wpdb     = $this->db;
		$path     = substr( $path, 0, 190 );
		$referrer = substr( $referrer, 0, 255 );
		$now      = current_time( 'mysql', true );

		$updated = $wpdb->query(
			(string) $wpdb->prepare(
				'UPDATE %i SET hits = hits + 1, last_seen = %s, referrer = IF(%s = \'\', referrer, %s) WHERE path = %s',
				$this->log_table(),
				$now,
				$referrer,
				$referrer,
				$path
			)
		);
		if ( $updated ) {
			return;
		}

		$count = $this->log_count();
		if ( $count >= self::LOG_MAX_ROWS ) {
			return;
		}
		$wpdb->query(
			(string) $wpdb->prepare(
				'INSERT INTO %i (path, referrer, hits, last_seen) VALUES (%s, %s, 1, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)',
				$this->log_table(),
				$path,
				$referrer,
				$now
			)
		);
		set_transient( self::LOG_COUNT_CACHE, $count + 1, 10 * MINUTE_IN_SECONDS );
	}

	/** Rows in the 404 log, cached for a few minutes. */
	public function log_count(): int {
		$wpdb  = $this->db;
		$count = get_transient( self::LOG_COUNT_CACHE );
		if ( false === $count ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->log_table() ) );
			set_transient( self::LOG_COUNT_CACHE, $count, 10 * MINUTE_IN_SECONDS );
		}
		return (int) $count;
	}

	/**
	 * Daily cleanup: drop rows older than LOG_DAYS, then the least-hit rows
	 * above LOG_MAX_ROWS.
	 */
	public function prune_log(): void {
		$wpdb  = $this->db;
		$table = $this->log_table();
		$wpdb->query( (string) $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', $table, gmdate( 'Y-m-d H:i:s', time() - self::LOG_DAYS * DAY_IN_SECONDS ) ) );
		$excess = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) - self::LOG_MAX_ROWS;
		if ( $excess > 0 ) {
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i ORDER BY hits ASC, last_seen ASC LIMIT %d', $table, $excess ) ) );
			if ( $ids ) {
				$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				$wpdb->query( (string) $wpdb->prepare( "DELETE FROM %i WHERE id IN ($placeholders)", $table, ...$ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only %d placeholders are interpolated.
			}
		}
		delete_transient( self::LOG_COUNT_CACHE );
	}

	public function clear_log(): void {
		$wpdb = $this->db;
		$wpdb->query( (string) $wpdb->prepare( 'TRUNCATE TABLE %i', $this->log_table() ) );
		delete_transient( self::LOG_COUNT_CACHE );
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public function list_redirects( int $limit = 200 ): array {
		$wpdb = $this->db;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $this->redirects_table(), $limit ), ARRAY_A );
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public function list_log( int $limit = 200 ): array {
		$wpdb = $this->db;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC, last_seen DESC LIMIT %d', $this->log_table(), $limit ), ARRAY_A );
	}

	public function drop_tables(): void {
		$wpdb = $this->db;
		$wpdb->query( (string) $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->redirects_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( (string) $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->log_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		delete_option( self::DB_VERSION_OPTION );
	}
}
