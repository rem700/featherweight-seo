<?php
/**
 * Table of links found in posts, with the result of the last check.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, used only by WP-Cron and the report page.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\LinkReport;

use wpdb;

defined( 'ABSPATH' ) || exit;

final class LinkStore {

	public const DB_VERSION        = '1';
	public const DB_VERSION_OPTION = 'fwseo_links_db';

	/** Working links are checked again after this many days, failing ones after one day. */
	private const RECHECK_DAYS = 14;

	private readonly string $table;

	public function __construct( private readonly wpdb $db ) {
		$this->table = $db->prefix . 'fwseo_links';
	}

	public function installed(): bool {
		return get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION;
	}

	public function maybe_install(): void {
		if ( $this->installed() ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$this->table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				url text NOT NULL,
				hash char(32) NOT NULL,
				target_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status smallint(5) unsigned NOT NULL DEFAULT 0,
				fails smallint(5) unsigned NOT NULL DEFAULT 0,
				broken tinyint(1) unsigned NOT NULL DEFAULT 0,
				checked datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY post_hash (post_id,hash),
				KEY hash (hash),
				KEY target_id (target_id),
				KEY checked (checked)
			) {$this->db->get_charset_collate()};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Replace the links of a post, keeping check results of links that stay.
	 *
	 * @param array<string,int> $links Address => ID of the post it leads to, 0 when unknown.
	 */
	public function replace( int $post_id, array $links ): void {
		$old = array();
		foreach ( (array) $this->db->get_results( $this->db->prepare( 'SELECT id, hash FROM %i WHERE post_id = %d', $this->table, $post_id ), ARRAY_A ) as $row ) {
			$old[ (string) $row['hash'] ] = (int) $row['id'];
		}
		foreach ( $links as $url => $target ) {
			$hash = md5( (string) $url );
			if ( isset( $old[ $hash ] ) ) {
				$this->db->update( $this->table, array( 'target_id' => $target ), array( 'id' => $old[ $hash ] ) );
				unset( $old[ $hash ] );
				continue;
			}
			$this->db->insert(
				$this->table,
				array(
					'post_id'   => $post_id,
					'url'       => (string) $url,
					'hash'      => $hash,
					'target_id' => $target,
				)
			);
		}
		foreach ( $old as $id ) {
			$this->db->delete( $this->table, array( 'id' => $id ) );
		}
	}

	public function remove_post( int $post_id ): void {
		$this->db->delete( $this->table, array( 'post_id' => $post_id ) );
	}

	/**
	 * Addresses due for a check, never checked ones first.
	 *
	 * @return array<int,array{url:string,hash:string,target_id:int,fails:int}>
	 */
	public function due( int $limit ): array {
		$rows = (array) $this->db->get_results(
			$this->db->prepare(
				'SELECT MIN(url) AS url, hash, MAX(target_id) AS target_id, MAX(fails) AS fails FROM %i WHERE checked IS NULL OR checked < %s OR ( fails > 0 AND checked < %s ) GROUP BY hash ORDER BY MIN(COALESCE(checked, %s)) ASC LIMIT %d',
				$this->table,
				gmdate( 'Y-m-d H:i:s', time() - self::RECHECK_DAYS * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'1970-01-01 00:00:00',
				$limit
			),
			ARRAY_A
		);
		return array_map(
			static fn( array $row ): array => array(
				'url'       => (string) $row['url'],
				'hash'      => (string) $row['hash'],
				'target_id' => (int) $row['target_id'],
				'fails'     => (int) $row['fails'],
			),
			$rows
		);
	}

	public function save_check( string $hash, int $status, int $fails, bool $broken ): void {
		$this->db->update(
			$this->table,
			array(
				'status'  => $status,
				'fails'   => $fails,
				'broken'  => $broken ? 1 : 0,
				'checked' => current_time( 'mysql', true ),
			),
			array( 'hash' => $hash )
		);
	}

	/** Ask for a new check of every link, or of one address. */
	public function reset( string $hash = '' ): void {
		if ( '' === $hash ) {
			$this->db->query( (string) $this->db->prepare( 'UPDATE %i SET checked = NULL', $this->table ) );
			return;
		}
		$this->db->query( (string) $this->db->prepare( 'UPDATE %i SET checked = NULL WHERE hash = %s', $this->table, $hash ) );
	}

	public function unchecked(): int {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(DISTINCT hash) FROM %i WHERE checked IS NULL', $this->table ) );
	}

	/**
	 * @return array{links:int,broken:int}
	 */
	public function totals(): array {
		$row = (array) $this->db->get_row( $this->db->prepare( 'SELECT COUNT(DISTINCT hash) AS links, COUNT(DISTINCT CASE WHEN broken = 1 THEN hash END) AS broken FROM %i', $this->table ), ARRAY_A );
		return array(
			'links'  => (int) ( $row['links'] ?? 0 ),
			'broken' => (int) ( $row['broken'] ?? 0 ),
		);
	}

	/**
	 * @return array<int,array<string,string>> Rows with post_id, url, hash, status and checked.
	 */
	public function broken( int $limit ): array {
		return (array) $this->db->get_results( $this->db->prepare( 'SELECT post_id, url, hash, status, checked FROM %i WHERE broken = 1 ORDER BY hash, post_id LIMIT %d', $this->table, $limit ), ARRAY_A );
	}

	/**
	 * Published posts that no other post links to.
	 *
	 * @param string[] $types
	 * @param int[]    $exclude
	 * @return int[]
	 */
	public function orphans( array $types, array $exclude, int $limit ): array {
		if ( ! $types ) {
			return array();
		}
		$exclude   = $exclude ? $exclude : array( 0 );
		$type_list = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$id_list   = implode( ',', array_fill( 0, count( $exclude ), '%d' ) );
		$ids       = $this->db->get_col(
			$this->db->prepare(
				"SELECT p.ID FROM %i p WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($type_list) AND p.ID NOT IN ($id_list) AND NOT EXISTS ( SELECT 1 FROM %i l WHERE l.target_id = p.ID AND l.post_id <> p.ID ) ORDER BY p.post_date DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders are interpolated.
				...array_merge( array( $this->db->posts ), $types, $exclude, array( $this->table, $limit ) )
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Posts linked from classic menus.
	 *
	 * @return int[]
	 */
	public function menu_targets(): array {
		return array_map( 'intval', $this->db->get_col( "SELECT DISTINCT o.meta_value FROM {$this->db->postmeta} o INNER JOIN {$this->db->postmeta} t ON t.post_id = o.post_id AND t.meta_key = '_menu_item_type' AND t.meta_value = 'post_type' WHERE o.meta_key = '_menu_item_object_id'" ) );
	}
}
