<?php
/**
 * Tools → robots.txt and .htaccess. No JavaScript.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\ServerFiles;

defined( 'ABSPATH' ) || exit;

final class FilesPage {

	public const SLUG = 'fwseo-files';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_fwseo_robots_save', array( $this, 'save_robots' ) );
		add_action( 'admin_post_fwseo_htaccess_save', array( $this, 'save_htaccess' ) );
		add_action( 'admin_post_fwseo_htaccess_restore', array( $this, 'restore_htaccess' ) );
	}

	public function menu(): void {
		$title = __( 'robots.txt and .htaccess', 'featherweight-seo' );
		add_management_page( $title, $title, 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'featherweight-seo' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * @return never
	 */
	private static function back( string $message ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'message' => $message,
				),
				admin_url( 'tools.php' )
			)
		);
		exit;
	}

	/** Server configuration is code: keep it exactly as typed, without control characters. */
	private static function posted( string $name ): string {
		$text = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in guard(); tags such as <IfModule> must survive.
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', str_replace( "\r\n", "\n", wp_check_invalid_utf8( $text ) ) );
	}

	public function save_robots(): void {
		self::guard( 'fwseo_robots_save' );
		$text = trim( wp_strip_all_tags( self::posted( 'robots' ) ) );
		if ( Files::exists( 'robots.txt' ) ) {
			if ( ! Files::editable( 'robots.txt' ) || ! Files::write( 'robots.txt', $text . "\n" ) ) {
				self::back( 'failed' );
			}
		} elseif ( '' === $text ) {
			delete_option( Files::ROBOTS_OPTION );
		} else {
			update_option( Files::ROBOTS_OPTION, $text, false );
		}
		self::back( HtaccessCheck::blocks_site( $text ) ? 'robots_blocked' : 'saved' );
	}

	public function save_htaccess(): void {
		self::guard( 'fwseo_htaccess_save' );
		if ( ! Files::editable( '.htaccess' ) ) {
			self::back( 'failed' );
		}
		self::back( Files::save_htaccess( self::posted( 'htaccess' ) ) );
	}

	public function restore_htaccess(): void {
		self::guard( 'fwseo_htaccess_restore' );
		$backup = Files::backup();
		if ( ! $backup || ! Files::editable( '.htaccess' ) ) {
			self::back( 'failed' );
		}
		self::back( Files::save_htaccess( $backup['text'] ) );
	}

	private static function notice(): void {
		$messages = array(
			'saved'          => array( 'success', __( 'Saved.', 'featherweight-seo' ) ),
			'unchanged'      => array( 'info', __( 'Nothing to save: the text is the same as in the file.', 'featherweight-seo' ) ),
			'failed'         => array( 'error', __( 'The file could not be written. Nothing was changed.', 'featherweight-seo' ) ),
			'unchecked'      => array( 'error', __( 'Nothing was changed. The site could not open its own pages, so a mistake in .htaccess could not be detected and undone. Edit the file through your host instead.', 'featherweight-seo' ) ),
			'reverted'       => array( 'error', __( 'The site stopped working with this .htaccess, so the previous file was restored. Check the rules for mistakes.', 'featherweight-seo' ) ),
			'robots_blocked' => array( 'warning', __( 'Saved, but these rules stop all search engines from reading the whole site ("Disallow: /" for every crawler).', 'featherweight-seo' ) ),
		);
		$key      = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message.
		if ( isset( $messages[ $key ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $key ][0] ) . '"><p>' . esc_html( $messages[ $key ][1] ) . '</p></div>';
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'robots.txt and .htaccess', 'featherweight-seo' ) . '</h1>';
		self::notice();
		self::render_robots();
		self::render_htaccess();
		echo '</div>';
	}

	private static function render_robots(): void {
		$url      = home_url( '/robots.txt' );
		$physical = Files::exists( 'robots.txt' );
		echo '<h2>robots.txt</h2><p><a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>';
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Search engines are discouraged in Settings → Reading, so custom rules are not used.', 'featherweight-seo' ) . '</p></div>';
		}
		if ( '' !== (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This site is in a subfolder. Crawlers read robots.txt only from the root of the domain, so these rules have no effect there.', 'featherweight-seo' ) . '</p></div>';
		}
		if ( $physical ) {
			echo '<p>' . esc_html__( 'There is a robots.txt file in the site root. This form edits that file; sitemap addresses and AI crawler rules are not added to it automatically.', 'featherweight-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'These rules replace the WordPress default. Sitemap addresses and the AI crawler rules from the settings are added below them. Leave empty to go back to the default.', 'featherweight-seo' ) . '</p>';
		}
		$disabled = $physical && ! Files::editable( 'robots.txt' );
		$text     = $physical ? Files::read( 'robots.txt' ) : (string) get_option( Files::ROBOTS_OPTION, '' );
		self::form( 'fwseo_robots_save', 'robots', $text, $disabled, "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php" );
	}

	private static function render_htaccess(): void {
		global $is_apache;
		if ( ! $is_apache && ! Files::exists( '.htaccess' ) ) {
			return; // Nginx and others do not read the file.
		}
		echo '<h2>.htaccess</h2>';
		echo '<p>' . esc_html__( 'Server rules for Apache and LiteSpeed. After saving, the plugin opens the home page and the login page; if one of them stops working, the previous file is restored at once. Leave the lines between "# BEGIN WordPress" and "# END WordPress" as they are: WordPress rewrites them.', 'featherweight-seo' ) . '</p>';
		self::form( 'fwseo_htaccess_save', 'htaccess', Files::read( '.htaccess' ), ! Files::editable( '.htaccess' ), '' );

		$backup = Files::backup();
		if ( $backup && Files::editable( '.htaccess' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fwseo_htaccess_restore" />';
			wp_nonce_field( 'fwseo_htaccess_restore' );
			/* translators: %s: date and time. */
			echo '<p>' . esc_html( sprintf( __( 'Previous version, replaced on %s:', 'featherweight-seo' ), (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $backup['time'] ) ) ) . ' <button type="submit" class="button">' . esc_html__( 'Restore the previous version', 'featherweight-seo' ) . '</button></p></form>';
		}
	}

	private static function form( string $action, string $name, string $text, bool $disabled, string $placeholder ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
		echo '<textarea name="' . esc_attr( $name ) . '" class="large-text code" rows="14" spellcheck="false" aria-label="' . esc_attr( 'robots' === $name ? 'robots.txt' : '.htaccess' ) . '" placeholder="' . esc_attr( $placeholder ) . '"' . ( $disabled ? ' readonly' : '' ) . '>' . esc_textarea( $text ) . '</textarea>';
		if ( $disabled ) {
			echo '<p class="description">' . esc_html__( 'This file cannot be changed from the dashboard: it is not writable, or file editing is turned off in wp-config.php.', 'featherweight-seo' ) . '</p>';
		} else {
			submit_button( __( 'Save', 'featherweight-seo' ) );
		}
		echo '</form>';
	}
}
