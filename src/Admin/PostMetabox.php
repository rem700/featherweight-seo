<?php
/**
 * SEO fields on the post edit screen: a sidebar panel in the block editor
 * (assets/editor.js) and a plain HTML meta box in the classic editor.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Admin;

use Featherweight\SEO\PostMeta;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class PostMetabox {

	public const NONCE = 'fwseo_metabox';

	public function __construct( private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		BlockEditor::add_panel( 'editor', array( 'wp-hooks' ) );
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ) );
	}

	public function add(): void {
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			if ( 'attachment' === $post_type ) {
				continue;
			}
			add_meta_box( 'fwseo', __( 'SEO', 'featherweight-seo' ), array( $this, 'render' ), $post_type, 'normal', 'default', BlockEditor::meta_box_args( $post_type ) );
		}
	}

	public function render( WP_Post $post ): void {
		$m = $this->post_meta->get( (int) $post->ID );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p>
			<label for="fwseo-focus-keyword"><strong><?php esc_html_e( 'Focus keyword', 'featherweight-seo' ); ?></strong></label><br />
			<input type="text" id="fwseo-focus-keyword" name="fwseo[focus_keyword]" class="widefat" value="<?php echo esc_attr( (string) $m['focus_keyword'] ); ?>" />
			<span class="description"><?php esc_html_e( 'The search phrase this page should be found for. Used only for the page analysis; separate additional keywords with commas.', 'featherweight-seo' ); ?></span>
		</p>
		<p>
			<label for="fwseo-seo-title"><strong><?php esc_html_e( 'SEO title', 'featherweight-seo' ); ?></strong></label><br />
			<input type="text" id="fwseo-seo-title" name="fwseo[title]" class="widefat" value="<?php echo esc_attr( (string) $m['title'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use the template from settings', 'featherweight-seo' ); ?>" />
		</p>
		<p>
			<label for="fwseo-description"><strong><?php esc_html_e( 'Meta description', 'featherweight-seo' ); ?></strong></label><br />
			<textarea id="fwseo-description" name="fwseo[description]" class="widefat" rows="2" placeholder="<?php esc_attr_e( 'Leave empty to use the excerpt', 'featherweight-seo' ); ?>"><?php echo esc_textarea( (string) $m['description'] ); ?></textarea>
			<span class="description"><?php esc_html_e( 'Around 120–155 characters works best.', 'featherweight-seo' ); ?></span>
		</p>
		<p>
			<label for="fwseo-canonical"><strong><?php esc_html_e( 'Canonical URL', 'featherweight-seo' ); ?></strong></label><br />
			<input type="url" id="fwseo-canonical" name="fwseo[canonical]" class="widefat" value="<?php echo esc_attr( (string) $m['canonical'] ); ?>" placeholder="<?php echo esc_attr( (string) get_permalink( $post ) ); ?>" />
		</p>
		<p>
			<label><input type="checkbox" name="fwseo[noindex]" value="1" <?php checked( ! empty( $m['noindex'] ) ); ?> /> <?php esc_html_e( 'Hide from search engines (noindex); also removes it from sitemaps and llms.txt', 'featherweight-seo' ); ?></label><br />
			<label><input type="checkbox" name="fwseo[nofollow]" value="1" <?php checked( ! empty( $m['nofollow'] ) ); ?> /> <?php esc_html_e( 'Ask search engines not to follow links on this page (nofollow)', 'featherweight-seo' ); ?></label>
		</p>
		<details<?php echo ( '' !== $m['og_title'] . $m['og_description'] . $m['og_image'] ) ? ' open' : ''; ?>>
			<summary><strong><?php esc_html_e( 'Social sharing (Open Graph)', 'featherweight-seo' ); ?></strong></summary>
			<p>
				<label for="fwseo-og-title"><?php esc_html_e( 'Title for Facebook, Telegram, Viber and others', 'featherweight-seo' ); ?></label><br />
				<input type="text" id="fwseo-og-title" name="fwseo[og_title]" class="widefat" value="<?php echo esc_attr( (string) $m['og_title'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use the SEO title', 'featherweight-seo' ); ?>" />
			</p>
			<p>
				<label for="fwseo-og-description"><?php esc_html_e( 'Description for sharing', 'featherweight-seo' ); ?></label><br />
				<textarea id="fwseo-og-description" name="fwseo[og_description]" class="widefat" rows="2" placeholder="<?php esc_attr_e( 'Leave empty to use the meta description', 'featherweight-seo' ); ?>"><?php echo esc_textarea( (string) $m['og_description'] ); ?></textarea>
			</p>
			<p>
				<label for="fwseo-og-image"><?php esc_html_e( 'Image URL for sharing', 'featherweight-seo' ); ?></label><br />
				<input type="url" id="fwseo-og-image" name="fwseo[og_image]" class="widefat" value="<?php echo esc_attr( (string) $m['og_image'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use the featured image', 'featherweight-seo' ); ?>" />
				<span class="description"><?php esc_html_e( 'Copy the file URL from the Media Library. 1200×630 pixels works best.', 'featherweight-seo' ); ?></span>
			</p>
		</details>
		<?php
	}

	/**
	 * @param int $post_id
	 */
	public function save( $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( (int) $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}
		$input = isset( $_POST['fwseo'] ) && is_array( $_POST['fwseo'] ) ? wp_unslash( $_POST['fwseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in PostMeta::save().
		$this->post_meta->save( (int) $post_id, $input );
	}
}
