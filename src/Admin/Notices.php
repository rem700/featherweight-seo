<?php
/**
 * Warns when another SEO plugin is active, since both would print the same tags.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Admin;

use Calmora\SEO\Modules\Import\Runner;
use Calmora\SEO\Options;

defined( 'ABSPATH' ) || exit;

final class Notices {

	public function __construct( private readonly Options $options ) {
	}

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'conflicts' ) );
		add_action( 'admin_notices', array( $this, 'offer_import' ) );
		add_action( 'admin_post_fwseo_import_decline', array( $this, 'decline_import' ) );
	}

	/** After activation on a site with data from another SEO plugin: one click leads to the import. */
	public function offer_import(): void {
		$label  = (string) get_option( Runner::OFFER_OPTION, '' );
		$screen = get_current_screen();
		if ( '' === $label || ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . SettingsPage::SLUG ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || ! $this->options->module_enabled( 'import' ) || self::conflicting_plugins() ) {
			return; // With the other plugin active, conflicts() shows the same link.
		}
		printf(
			'<div class="notice notice-info"><p>%s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
			/* translators: %s: plugin name. */
			esc_html( sprintf( __( 'Calmora SEO found SEO data from %s. Import titles, descriptions, redirects and settings so that search results stay the same.', 'calmora-seo' ), $label ) ),
			esc_url( admin_url( 'tools.php?page=' . ImportPage::SLUG ) ),
			esc_html__( 'Import', 'calmora-seo' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fwseo_import_decline' ), 'fwseo_import_decline' ) ),
			esc_html__( 'No, thanks', 'calmora-seo' )
		);
	}

	public function decline_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'calmora-seo' ), 403 );
		}
		check_admin_referer( 'fwseo_import_decline' );
		delete_option( Runner::OFFER_OPTION );
		update_option( Runner::DONE_OPTION, 1, false );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * @return string[] Names of active SEO plugins that overlap with ours.
	 */
	public static function conflicting_plugins(): array {
		$checks = array(
			'Yoast SEO'         => defined( 'WPSEO_VERSION' ),
			'Rank Math'         => defined( 'RANK_MATH_VERSION' ),
			'All in One SEO'    => defined( 'AIOSEO_VERSION' ),
			'SEOPress'          => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework' => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'Slim SEO'          => defined( 'SLIM_SEO_VER' ),
		);
		return array_keys( array_filter( $checks ) );
	}

	public function conflicts(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$found  = self::conflicting_plugins();
		$screen = get_current_screen();
		if ( ! $found || ( $screen && 'tools_page_' . ImportPage::SLUG === $screen->id ) ) {
			return;
		}
		$import = '';
		if ( $this->options->module_enabled( 'import' ) ) {
			$import = sprintf(
				'</p><p><a class="button button-primary" href="%s">%s</a>',
				esc_url( admin_url( 'tools.php?page=' . ImportPage::SLUG ) ),
				/* translators: %s: plugin name. */
				esc_html( sprintf( __( 'Move from %s to Calmora SEO', 'calmora-seo' ), $found[0] ) )
			);
		}
		printf(
			'<div class="notice notice-warning"><p>%s%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: plugin names. */
					__( 'Calmora SEO is running alongside %s. Both print titles, meta tags and schema, so search engines may see duplicates. Keep only one SEO plugin active.', 'calmora-seo' ),
					implode( ', ', $found )
				)
			),
			$import // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
	}
}
