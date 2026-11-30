<?php
/**
 * A list of object IDs kept in one non-autoloaded option.
 *
 * Changes can be batched: between begin() and commit() they stay in
 * memory and are written once, so a bulk import that touches thousands
 * of objects does one option write instead of one per object.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

defined( 'ABSPATH' ) || exit;

final class IdList {

	private string $option;

	/** @var int[]|null Pending IDs while a batch is open. */
	private ?array $pending = null;

	public function __construct( string $option ) {
		$this->option = $option;
	}

	/**
	 * @return int[]
	 */
	public function all(): array {
		if ( null !== $this->pending ) {
			return $this->pending;
		}
		$ids = get_option( $this->option, array() );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/** Add or remove one ID. */
	public function set( int $id, bool $present ): void {
		$ids = array_values( array_diff( $this->all(), array( $id ) ) );
		if ( $present ) {
			$ids[] = $id;
		}
		if ( null !== $this->pending ) {
			$this->pending = $ids;
			return;
		}
		update_option( $this->option, $ids, false );
	}

	/** Hold changes in memory until commit(). */
	public function begin(): void {
		if ( null === $this->pending ) {
			$this->pending = $this->all();
		}
	}

	/** Write held changes, if any, and end the batch. */
	public function commit(): void {
		if ( null === $this->pending ) {
			return;
		}
		$ids           = $this->pending;
		$this->pending = null;
		update_option( $this->option, $ids, false );
	}
}
