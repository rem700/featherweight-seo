<?php
/**
 * Database access for redirects and the 404 log.
 *
 * Two small tables with a unique index on the path, so every lookup is
 * one indexed query.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Redirects;

defined( 'ABSPATH' ) || exit;

final class Store {

	public const DB_VERSION        = '1';
	public const DB_VERSION_OPTION = 'fwseo_redirects_db';

	/** How long 404 log rows are kept. */
	public const LOG_DAYS = 30;

	public static function redirects_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fwseo_redirects';
	}

	public static function log_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fwseo_404';
	}

	/** Create or upgrade tables when the schema version changes. */
	public static function maybe_install(): void {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		// Paths are capped at 190 chars so the unique index fits utf8mb4 limits.
		dbDelta(
			'CREATE TABLE ' . self::redirects_table() . " (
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
			'CREATE TABLE ' . self::log_table() . " (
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
	public static function find( string $source ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, source, target, code FROM ' . self::redirects_table() . ' WHERE source = %s LIMIT 1', $source ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
	public static function save( string $source, string $target, int $code ): bool {
		global $wpdb;
		$source = substr( $source, 0, 190 );
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO ' . self::redirects_table() . ' (source, target, code, created) VALUES (%s, %s, %d, %s)
				ON DUPLICATE KEY UPDATE target = VALUES(target), code = VALUES(code)', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$source,
				$target,
				Path::valid_code( $code ),
				current_time( 'mysql', true )
			)
		);
		if ( false !== $result ) {
			// A fixed URL no longer needs to be in the 404 log.
			$wpdb->delete( self::log_table(), array( 'path' => $source ) );
		}
		return false !== $result;
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::redirects_table(), array( 'id' => $id ), array( '%d' ) );
	}

	public static function delete_source( string $source ): void {
		global $wpdb;
		$wpdb->delete( self::redirects_table(), array( 'source' => $source ) );
	}

	public static function hit( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::redirects_table() . ' SET hits = hits + 1, last_hit = %s WHERE id = %d', current_time( 'mysql', true ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Point existing redirects that end at $old_path to $new_target, so a
	 * second URL change never creates a chain.
	 */
	public static function retarget( string $old_url, string $new_target ): void {
		global $wpdb;
		$wpdb->update( self::redirects_table(), array( 'target' => $new_target ), array( 'target' => $old_url ) );
	}

	public static function log_404( string $path, string $referrer ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO ' . self::log_table() . ' (path, referrer, hits, last_seen) VALUES (%s, %s, 1, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) = \'\', referrer, VALUES(referrer))', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				substr( $path, 0, 190 ),
				substr( $referrer, 0, 255 ),
				current_time( 'mysql', true )
			)
		);
	}

	public static function prune_log(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::log_table() . ' WHERE last_seen < %s', gmdate( 'Y-m-d H:i:s', time() - self::LOG_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function clear_log(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public static function list_redirects( int $limit = 200 ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::redirects_table() . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public static function list_log( int $limit = 200 ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::log_table() . ' ORDER BY hits DESC, last_seen DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function drop_tables(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::redirects_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		delete_option( self::DB_VERSION_OPTION );
	}
}
