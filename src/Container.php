<?php
/**
 * Minimal service container: lazy, shared services built by factories.
 *
 * Nothing is constructed until first requested, so services a request
 * never touches cost nothing.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

defined( 'ABSPATH' ) || exit;

final class Container {

	/** @var array<string,mixed> */
	private array $instances = array();

	/**
	 * @param array<string,callable(Container):mixed> $factories Service id => factory.
	 */
	public function __construct( private array $factories = array() ) {
	}

	/**
	 * @param callable(Container):mixed $factory
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || array_key_exists( $id, $this->instances );
	}

	/**
	 * @template T of object
	 * @param string|class-string<T> $id
	 * @return ($id is class-string<T> ? T : mixed)
	 * @throws \OutOfBoundsException When the service is unknown.
	 */
	public function get( string $id ) {
		if ( ! array_key_exists( $id, $this->instances ) ) {
			if ( ! isset( $this->factories[ $id ] ) ) {
				throw new \OutOfBoundsException( 'Unknown service: ' . $id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error, never printed as HTML.
			}
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		}
		return $this->instances[ $id ];
	}

	/** Drop a built instance so the next get() builds it again. */
	public function forget( string $id ): void {
		unset( $this->instances[ $id ] );
	}
}
