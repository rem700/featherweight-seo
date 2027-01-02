<?php
/**
 * Loads the plugin's panels in the block editor.
 *
 * The panels save through the REST API together with the post. Meta boxes
 * cover the classic editor and post types the panels cannot serve.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Admin;

defined( 'ABSPATH' ) || exit;

final class BlockEditor {

	/**
	 * Load a panel script from assets/ on the block editor's post screen.
	 *
	 * @param string                 $name Script file name without extension.
	 * @param list<non-empty-string> $deps Script handles it needs on top of the common ones.
	 */
	public static function add_panel( string $name, array $deps = array() ): void {
		add_action(
			'enqueue_block_editor_assets',
			static function () use ( $name, $deps ): void {
				$screen = get_current_screen();
				if ( ! $screen || 'post' !== $screen->base || ! self::has_panels( $screen->post_type ) ) {
					return; // The site and widget editors fire this hook too.
				}
				$handle = 'fwseo-' . $name;
				wp_enqueue_script(
					$handle,
					plugins_url( 'assets/' . $name . '.js', FWSEO_FILE ),
					array_merge( array( 'wp-components', 'wp-data', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ), $deps ),
					FWSEO_VERSION,
					true
				);
				wp_set_script_translations( $handle, 'featherweight-seo' );
			}
		);
	}

	/**
	 * Whether the panels work for a post type: it must be public and expose
	 * its meta in the REST API, which needs "custom-fields" support.
	 */
	public static function has_panels( string $post_type ): bool {
		$type = get_post_type_object( $post_type );
		return $type && $type->public && $type->show_in_rest && 'attachment' !== $post_type && post_type_supports( $post_type, 'custom-fields' );
	}

	/**
	 * Arguments for add_meta_box(): keep the box out of the block editor
	 * when a panel replaces it there.
	 *
	 * @return array<string,bool>
	 */
	public static function meta_box_args( string $post_type ): array {
		return array( '__back_compat_meta_box' => self::has_panels( $post_type ) );
	}
}
