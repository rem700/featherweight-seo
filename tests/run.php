<?php
/**
 * Runs every tests/*Test.php file. Usage: php tests/run.php
 *
 * @package Featherweight\SEO
 */

require __DIR__ . '/bootstrap.php';

foreach ( glob( __DIR__ . '/*Test.php' ) as $file ) {
	require $file;
}

foreach ( T::$failed as $failure ) {
	fwrite( STDERR, "FAIL: $failure\n" );
}
printf( "%d passed, %d failed\n", T::$passed, count( T::$failed ) );
exit( T::$failed ? 1 : 0 );
