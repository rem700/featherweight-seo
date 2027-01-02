<?php
/**
 * SEO fields on the term edit screen of every public taxonomy. No JavaScript.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Admin;

use Calmora\SEO\TermMeta;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class TermFields {

	public const NONCE = 'fwseo_term';

	public function __construct( private readonly TermMeta $term_meta ) {
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'hook_taxonomies' ) );
	}

	public function hook_taxonomies(): void {
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			if ( 'post_format' === $taxonomy ) {
				continue;
			}
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'render' ), 20 );
			add_action( 'edited_' . $taxonomy, array( $this, 'save' ) );
		}
	}

	public function render( WP_Term $term ): void {
		$m    = $this->term_meta->get( (int) $term->term_id );
		$link = get_term_link( $term );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<tr class="form-field"><th colspan="2"><h2><?php esc_html_e( 'SEO', 'calmora-seo' ); ?></h2></th></tr>
		<tr class="form-field">
			<th scope="row"><label for="fwseo-title"><?php esc_html_e( 'SEO title', 'calmora-seo' ); ?></label></th>
			<td><input type="text" id="fwseo-title" name="fwseo[title]" value="<?php echo esc_attr( (string) $m['title'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use the archive template from settings', 'calmora-seo' ); ?>" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="fwseo-description"><?php esc_html_e( 'Meta description', 'calmora-seo' ); ?></label></th>
			<td><textarea id="fwseo-description" name="fwseo[description]" rows="2" placeholder="<?php esc_attr_e( 'Leave empty to use the term description', 'calmora-seo' ); ?>"><?php echo esc_textarea( (string) $m['description'] ); ?></textarea></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="fwseo-canonical"><?php esc_html_e( 'Canonical URL', 'calmora-seo' ); ?></label></th>
			<td><input type="url" id="fwseo-canonical" name="fwseo[canonical]" value="<?php echo esc_attr( (string) $m['canonical'] ); ?>" placeholder="<?php echo esc_attr( is_string( $link ) ? $link : '' ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Search engines', 'calmora-seo' ); ?></th>
			<td>
				<label><input type="checkbox" name="fwseo[noindex]" value="1" <?php checked( ! empty( $m['noindex'] ) ); ?> /> <?php esc_html_e( 'Hide this archive from search engines (noindex); also removes it from sitemaps', 'calmora-seo' ); ?></label><br />
				<label><input type="checkbox" name="fwseo[nofollow]" value="1" <?php checked( ! empty( $m['nofollow'] ) ); ?> /> <?php esc_html_e( 'Ask search engines not to follow links (nofollow)', 'calmora-seo' ); ?></label>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param int $term_id
	 */
	public function save( $term_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', (int) $term_id ) ) {
			return;
		}
		$input = isset( $_POST['fwseo'] ) && is_array( $_POST['fwseo'] ) ? wp_unslash( $_POST['fwseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in TermMeta::save().
		$this->term_meta->save( (int) $term_id, $input );
	}
}
