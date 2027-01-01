<?php
/**
 * Breadcrumb markup. Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Breadcrumbs;

defined( 'ABSPATH' ) || exit;

final class Trail {

	/**
	 * Plain inline markup that needs no stylesheet. Returns '' for a trail with only the home page.
	 *
	 * @param array<int,array{name:string,url:string}> $crumbs     From the home page to the current page.
	 * @param string                                   $attributes Extra attributes for <nav>, already escaped.
	 */
	public static function html( array $crumbs, string $separator, bool $show_current, string $attributes = 'class="fwseo-breadcrumbs"' ): string {
		$crumbs = array_values( array_filter( $crumbs, static fn( array $c ): bool => '' !== $c['name'] ) );
		$last   = count( $crumbs ) - 1;
		if ( $last < 1 ) {
			return '';
		}
		$items = array();
		foreach ( $crumbs as $i => $crumb ) {
			if ( $i === $last ) {
				if ( $show_current ) {
					$items[] = '<span aria-current="page">' . esc_html( $crumb['name'] ) . '</span>';
				}
			} elseif ( '' !== $crumb['url'] ) {
				$items[] = '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
			} else {
				$items[] = '<span>' . esc_html( $crumb['name'] ) . '</span>';
			}
		}
		return sprintf(
			'<nav %s aria-label="%s">%s</nav>',
			$attributes,
			esc_attr__( 'Breadcrumbs', 'featherweight-seo' ),
			implode( ' <span class="fwseo-breadcrumbs-sep" aria-hidden="true">' . esc_html( $separator ) . '</span> ', $items )
		);
	}
}
