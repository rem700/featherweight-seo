<?php
/**
 * SEO fields of one kind of object, stored as a single meta row per object,
 * plus the list of object IDs marked noindex.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

use Featherweight\SEO\Support\IdList;

defined( 'ABSPATH' ) || exit;

abstract class ObjectMeta {

	public const KEY = '_fwseo';

	/**
	 * @param string $object_type Metadata type: post or term.
	 * @param IdList $noindex     Non-autoloaded list of noindexed IDs, read only by sitemaps, llms.txt and link suggestions.
	 */
	public function __construct( private readonly string $object_type, private readonly IdList $noindex ) {
	}

	/** Register the meta key with WordPress and keep the noindex list in sync. */
	public function register(): void {
		$this->register_key();
		foreach ( array( 'added', 'updated', 'deleted' ) as $event ) {
			add_action( "{$event}_{$this->object_type}_meta", array( $this, 'on_meta_change' ), 10, 3 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hooks.
		}
	}

	abstract protected function register_key(): void;

	/**
	 * @return array<string,string|bool>
	 */
	public function get( int $id ): array {
		$stored = get_metadata( $this->object_type, $id, self::KEY, true );
		return array_merge( Fields::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @param array<string,mixed> $values
	 */
	public function save( int $id, array $values ): void {
		if ( $id < 1 ) {
			return;
		}
		$clean = Fields::sanitize( $values );
		if ( Fields::defaults() === $clean ) {
			delete_metadata( $this->object_type, $id, self::KEY );
			return;
		}
		update_metadata( $this->object_type, $id, self::KEY, $clean );
	}

	/**
	 * Keep the noindex ID list in sync whenever our meta row changes.
	 *
	 * @param int|int[] $meta_id
	 * @param int<0,max> $object_id
	 * @param string    $meta_key
	 */
	public function on_meta_change( $meta_id, $object_id, $meta_key ): void {
		if ( self::KEY !== $meta_key ) {
			return;
		}
		$object_id = absint( $object_id );
		if ( metadata_exists( $this->object_type, $object_id, self::KEY ) && Fields::defaults() === $this->get( $object_id ) ) {
			// The block editor saves through the REST API, which would keep a row of empty values.
			delete_metadata( $this->object_type, $object_id, self::KEY ); // Runs this method again.
			return;
		}
		$this->noindex->set( $object_id, ! empty( $this->get( $object_id )['noindex'] ) );
		$this->changed( $object_id );
	}

	/** Called after the stored fields of an object changed. */
	protected function changed( int $id ): void {
	}

	/**
	 * @return int[]
	 */
	public function noindex_ids(): array {
		return $this->noindex->all();
	}

	/**
	 * Run a bulk change that writes the noindex list once at the end,
	 * not once per object.
	 *
	 * @param callable():void $change
	 */
	public function batch( callable $change ): void {
		$this->noindex->begin();
		try {
			$change();
		} finally {
			$this->noindex->commit();
		}
	}
}
