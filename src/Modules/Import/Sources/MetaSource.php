<?php
/**
 * Base for plugins that keep per-post data in postmeta.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

use Featherweight\SEO\Modules\Import\Variables;

defined( 'ABSPATH' ) || exit;

abstract class MetaSource implements Source {

	/**
	 * Meta keys: title, description, canonical, and optionally og_title,
	 * og_description, og_image (an image URL) and focus_keyword.
	 *
	 * @return array<string,string>
	 */
	abstract protected function keys(): array;

	/**
	 * Source meta we cannot store yet, label => meta key. Reported, not imported.
	 *
	 * @return array<string,string>
	 */
	abstract protected function unsupported_keys(): array;

	/**
	 * @param array<string,mixed> $meta All meta of one post (key => first value).
	 * @return array{noindex:bool,nofollow:bool}
	 */
	abstract protected function robots( array $meta ): array;

	/** @return string[] */
	private function all_keys(): array {
		return array_values( array_merge( $this->keys(), $this->robots_keys() ) );
	}

	/** @return string[] */
	abstract protected function robots_keys(): array;

	public function detected(): bool {
		return array() !== $this->post_ids( 0, 1 ) || array() !== $this->term_ids( 0, 1 );
	}

	public function post_ids( int $after, int $limit ): array {
		return $this->object_ids( 'post', $after, $limit );
	}

	public function posts( array $ids ): array {
		return $this->objects( 'post', $ids );
	}

	public function term_ids( int $after, int $limit ): array {
		return $this->object_ids( 'term', $after, $limit );
	}

	public function terms( array $ids ): array {
		return $this->objects( 'term', $ids );
	}

	/**
	 * @param string $type post|term
	 * @return int[]
	 */
	protected function object_ids( string $type, int $after, int $limit ): array {
		global $wpdb;
		$table        = 'term' === $type ? $wpdb->termmeta : $wpdb->postmeta;
		$column       = 'term' === $type ? 'term_id' : 'post_id';
		$keys         = $this->all_keys();
		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$sql          = "SELECT DISTINCT {$column} FROM {$table} WHERE meta_key IN ($placeholders) AND meta_value <> '' AND {$column} > %d ORDER BY {$column} ASC LIMIT %d";
		$ids          = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $keys, array( $after, $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Names are fixed in code, values are placeholders.
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * @param string $type post|term
	 * @param int[]  $ids
	 * @return array<int,array<string,mixed>>
	 */
	protected function objects( string $type, array $ids ): array {
		update_meta_cache( $type, $ids );
		$keys = $this->keys();
		$out  = array();
		foreach ( $ids as $id ) {
			$meta = array();
			foreach ( array_merge( $this->all_keys(), array_values( $this->unsupported_keys() ) ) as $key ) {
				$meta[ $key ] = get_metadata( $type, $id, $key, true );
			}
			$robots      = $this->robots( $meta );
			$unsupported = array();
			foreach ( $this->unsupported_keys() as $label => $key ) {
				if ( ! empty( $meta[ $key ] ) && '[]' !== $meta[ $key ] ) {
					$unsupported[] = $label;
				}
			}
			$value    = static function ( string $field ) use ( $keys, $meta ): string {
				return isset( $keys[ $field ] ) && is_scalar( $meta[ $keys[ $field ] ] ) ? trim( (string) $meta[ $keys[ $field ] ] ) : '';
			};
			$keywords = self::keywords( $value( 'focus_keyword' ) );
			if ( 'term' === $type && $keywords ) {
				$unsupported[] = 'focus keyword';
			} elseif ( count( $keywords ) > 1 ) {
				$unsupported[] = 'additional focus keywords';
			}
			$out[ $id ] = array(
				'title'          => Variables::convert( $value( 'title' ), $this->id() ),
				'description'    => Variables::convert( $value( 'description' ), $this->id() ),
				'canonical'      => $value( 'canonical' ),
				'noindex'        => $robots['noindex'],
				'nofollow'       => $robots['nofollow'],
				'og_title'       => Variables::convert( $value( 'og_title' ), $this->id() ),
				'og_description' => Variables::convert( $value( 'og_description' ), $this->id() ),
				'og_image'       => $value( 'og_image' ),
				'focus_keyword'  => $keywords[0] ?? '',
				'unsupported'    => $unsupported,
			);
		}
		return $out;
	}

	/**
	 * Rank Math and SEOPress keep several keywords in one field; the first is the main one.
	 *
	 * @return string[]
	 */
	public static function keywords( string $value ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), static fn( string $v ): bool => '' !== $v ) );
	}

	public function redirects(): array {
		return array();
	}

	public function settings(): array {
		return array();
	}

	/**
	 * Map "company"/"person" style values from Yoast and Rank Math.
	 *
	 * @param array<string,mixed> $values
	 * @return array<string,mixed>
	 */
	protected static function knowledge( string $type, string $name, string $logo, array $values = array() ): array {
		$out = $values;
		if ( 'person' === $type ) {
			$out['knowledge_type'] = 'Person';
		} elseif ( '' !== $type && ! isset( $out['knowledge_type'] ) ) {
			$out['knowledge_type'] = 'Organization'; // A local business found by the source wins.
		}
		if ( '' !== $name ) {
			$out['knowledge_name'] = $name;
		}
		if ( '' !== $logo ) {
			$out['knowledge_logo'] = $logo;
		}
		return $out;
	}
}
