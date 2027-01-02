<?php
/**
 * The plugins SEO data can be imported from.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

use Calmora\SEO\Modules\Import\OldPlugin;

defined( 'ABSPATH' ) || exit;

final class Registry {

	/**
	 * @return array<string,Source>
	 */
	public function all(): array {
		$sources = array();
		foreach ( array( new Yoast(), new RankMath(), new Aioseo(), new Seopress(), new SeoFramework(), new SlimSeo() ) as $source ) {
			$sources[ $source->id() ] = $source;
		}

		/**
		 * Filters the import sources. Add your own Sources\Source implementations here.
		 *
		 * @param array<string,Source> $sources
		 */
		return (array) apply_filters( 'fwseo_import_sources', $sources );
	}

	/**
	 * Sources with data in the database, active plugins first.
	 *
	 * @return array<string,Source>
	 */
	public function detected(): array {
		$found = array_filter( $this->all(), static fn ( Source $source ): bool => $source->detected() );
		uasort( $found, array( OldPlugin::class, 'compare' ) );
		return $found;
	}
}
