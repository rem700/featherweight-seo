<?php
/**
 * The plugins SEO data can be imported from.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

defined( 'ABSPATH' ) || exit;

final class Registry {

	/**
	 * @return array<string,Source>
	 */
	public function all(): array {
		$sources = array();
		foreach ( array( new Yoast(), new RankMath(), new Aioseo(), new Seopress() ) as $source ) {
			$sources[ $source->id() ] = $source;
		}

		/**
		 * Filters the import sources. Add your own Sources\Source implementations here.
		 *
		 * @param array<string,Source> $sources
		 */
		return (array) apply_filters( 'fwseo_import_sources', $sources );
	}
}
