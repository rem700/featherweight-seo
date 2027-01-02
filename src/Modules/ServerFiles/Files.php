<?php
/**
 * Reads and writes robots.txt and .htaccess in the site root.
 *
 * .htaccess is changed only when the site can be requested before and after
 * the write; if it stops answering, the old file is put back at once.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\ServerFiles;

defined( 'ABSPATH' ) || exit;

final class Files {

	/** Custom text of the virtual robots.txt. Read only when robots.txt is requested, so not autoloaded. */
	public const ROBOTS_OPTION = 'fwseo_robots_txt';

	/** Previous .htaccess: array with text and time. Kept in the database, never in a public folder. */
	public const BACKUP_OPTION = 'fwseo_htaccess_backup';

	public static function path( string $file ): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return get_home_path() . $file;
	}

	public static function exists( string $file ): bool {
		return is_file( self::path( $file ) );
	}

	public static function read( string $file ): string {
		$fs   = self::filesystem();
		$text = $fs && self::exists( $file ) ? $fs->get_contents( self::path( $file ) ) : '';
		return is_string( $text ) ? $text : '';
	}

	/** Whether this user may change a file on this server from the dashboard. */
	public static function editable( string $file ): bool {
		if ( ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ! wp_is_file_mod_allowed( 'fwseo_edit_server_files' ) ) {
			return false;
		}
		if ( is_multisite() && ! is_super_admin() ) {
			return false; // The files are shared by every site of the network.
		}
		$path = self::path( $file );
		return null !== self::filesystem() && wp_is_writable( is_file( $path ) ? $path : dirname( $path ) );
	}

	public static function write( string $file, string $text ): bool {
		$fs = self::filesystem();
		if ( ! $fs ) {
			return false;
		}
		$path = self::path( $file );
		$mode = is_file( $path ) ? fileperms( $path ) : false;
		return $fs->put_contents( $path, $text, false === $mode ? 0644 : $mode & 0777 );
	}

	/**
	 * Save .htaccess and make sure the site still works.
	 *
	 * @return string saved, unchanged, unchecked (site could not be requested, nothing written), failed or reverted.
	 */
	public static function save_htaccess( string $text ): string {
		$text = rtrim( str_replace( "\r\n", "\n", $text ) ) . "\n";
		$had  = self::exists( '.htaccess' );
		$old  = self::read( '.htaccess' );
		if ( $had && rtrim( $old ) === rtrim( $text ) ) {
			return 'unchanged';
		}
		$before = self::statuses();
		if ( ! HtaccessCheck::can_check( $before ) ) {
			return 'unchecked';
		}
		if ( ! self::write( '.htaccess', $text ) ) {
			return 'failed';
		}
		if ( HtaccessCheck::broke( $before, self::statuses() ) ) {
			if ( $had ) {
				self::write( '.htaccess', $old );
			} else {
				wp_delete_file( self::path( '.htaccess' ) );
			}
			return 'reverted';
		}
		update_option(
			self::BACKUP_OPTION,
			array(
				'text' => $old,
				'time' => time(),
			),
			false
		);
		return 'saved';
	}

	/**
	 * @return array{text:string,time:int}|null
	 */
	public static function backup(): ?array {
		$backup = get_option( self::BACKUP_OPTION );
		return is_array( $backup ) && isset( $backup['text'], $backup['time'] ) ? array(
			'text' => (string) $backup['text'],
			'time' => (int) $backup['time'],
		) : null;
	}

	/**
	 * HTTP status of the home page and the login page, 0 when there is no answer.
	 *
	 * @return array<string,int>
	 */
	private static function statuses(): array {
		$out = array();
		foreach ( array( home_url( '/' ), wp_login_url() ) as $url ) {
			$response    = wp_remote_get(
				add_query_arg( 'fwseo_check', wp_rand(), $url ),
				array(
					'timeout'     => 15,
					'redirection' => 0,
					/** This filter is documented in wp-includes/class-wp-http-streams.php */
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
				)
			);
			$out[ $url ] = (int) wp_remote_retrieve_response_code( $response );
		}
		return $out;
	}

	private static function filesystem(): ?\WP_Filesystem_Base {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return null; // Would need FTP details; the host's file manager is the better tool then.
		}
		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}
}
