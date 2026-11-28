<?php
/**
 * Warns when another SEO plugin is active, since both would print the same tags.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Admin;

defined( 'ABSPATH' ) || exit;

final class Notices {

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'conflicts' ) );
	}

	/**
	 * @return string[] Names of active SEO plugins that overlap with ours.
	 */
	public static function conflicting_plugins(): array {
		$checks = array(
			'Yoast SEO'           => defined( 'WPSEO_VERSION' ),
			'Rank Math'           => defined( 'RANK_MATH_VERSION' ),
			'All in One SEO'      => defined( 'AIOSEO_VERSION' ),
			'SEOPress'            => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework'   => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'Slim SEO'            => defined( 'SLIM_SEO_VER' ),
		);
		return array_keys( array_filter( $checks ) );
	}

	public function conflicts(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$found = self::conflicting_plugins();
		if ( ! $found ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: plugin names. */
					__( 'Featherweight SEO is running alongside %s. Both print titles, meta tags and schema, so search engines may see duplicates. Keep only one SEO plugin active.', 'featherweight-seo' ),
					implode( ', ', $found )
				)
			)
		);
	}
}
