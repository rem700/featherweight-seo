<?php
/**
 * Template function for themes.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'fwseo_breadcrumbs' ) ) {
	/**
	 * Print the breadcrumb trail of the current page.
	 *
	 * Usage in a theme: if ( function_exists( 'fwseo_breadcrumbs' ) ) { fwseo_breadcrumbs(); }
	 */
	function fwseo_breadcrumbs(): void {
		echo do_shortcode( '[fwseo_breadcrumbs]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Trail::html().
	}
}
