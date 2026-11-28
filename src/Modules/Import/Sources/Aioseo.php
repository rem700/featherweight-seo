<?php
/**
 * All in One SEO (data lives in its own tables).
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

use Featherweight\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

final class Aioseo implements Source {

	public function id(): string {
		return 'aioseo';
	}

	public function label(): string {
		return 'All in One SEO';
	}

	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	public function detected(): bool {
		return self::table_exists( self::table( 'aioseo_posts' ) ) && array() !== $this->post_ids( 0, 1 );
	}

	public function post_ids( int $after, int $limit ): array {
		global $wpdb;
		$table = self::table( 'aioseo_posts' );
		$sql   = "SELECT post_id FROM {$table} WHERE post_id > %d AND ( COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(canonical_url,'') <> '' OR robots_noindex = 1 OR robots_nofollow = 1 ) ORDER BY post_id ASC LIMIT %d";
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $after, $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function posts( array $ids ): array {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$table = self::table( 'aioseo_posts' );
		$in    = implode( ',', array_map( 'intval', $ids ) );
		$rows  = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE post_id IN ($in)", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$unsupported = array();
			if ( ! empty( $row['keyphrases'] ) && false !== strpos( (string) $row['keyphrases'], '"keyphrase":"' ) && false === strpos( (string) $row['keyphrases'], '"keyphrase":""' ) ) {
				$unsupported[] = 'focus keyword';
			}
			if ( ! empty( $row['og_title'] ) ) {
				$unsupported[] = 'Open Graph title';
			}
			$out[ (int) $row['post_id'] ] = array(
				'title'       => Variables::convert( (string) $row['title'], 'aioseo' ),
				'description' => Variables::convert( (string) $row['description'], 'aioseo' ),
				'canonical'   => trim( (string) $row['canonical_url'] ),
				'noindex'     => ! empty( $row['robots_noindex'] ),
				'nofollow'    => ! empty( $row['robots_nofollow'] ),
				'unsupported' => $unsupported,
			);
		}
		return $out;
	}

	public function redirects(): array {
		global $wpdb;
		$table = self::table( 'aioseo_redirects' );
		if ( ! self::table_exists( $table ) ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( "SELECT source_url, target_url, type, regex FROM {$table} WHERE enabled = 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'source' => (string) $row['source_url'],
				'target' => (string) $row['target_url'],
				'code'   => (int) $row['type'],
				'regex'  => ! empty( $row['regex'] ),
			);
		}
		return $out;
	}

	public function settings(): array {
		return array();
	}
}
