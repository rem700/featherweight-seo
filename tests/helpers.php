<?php
/**
 * Assertion helpers shared by the unit and integration tests.
 *
 * @package Featherweight\SEO
 */

/** Tiny assertion helpers. */
final class T {
	public static $passed = 0;
	public static $failed = array();
	public static $current = '';

	public static function eq( $expected, $actual, string $msg = '' ): void {
		if ( $expected === $actual ) {
			self::$passed++;
			return;
		}
		self::$failed[] = sprintf(
			"%s%s\n    expected: %s\n    actual:   %s",
			self::$current,
			$msg ? " ($msg)" : '',
			var_export( $expected, true ),
			var_export( $actual, true )
		);
	}

	/** Print the totals and exit with a matching status. */
	public static function finish(): void {
		foreach ( self::$failed as $failure ) {
			fwrite( STDERR, "FAIL: $failure\n" );
		}
		printf( "%d passed, %d failed\n", self::$passed, count( self::$failed ) );
		exit( self::$failed ? 1 : 0 );
	}

	public static function true( $cond, string $msg = '' ): void {
		self::eq( true, (bool) $cond, $msg );
	}
}

function test( string $name, callable $fn ): void {
	T::$current = $name;
	try {
		$fn();
	} catch ( \Throwable $e ) {
		T::$failed[] = $name . ': ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
	}
}
