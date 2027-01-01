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

T::finish();
