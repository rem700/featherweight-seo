<?php
/**
 * URL path helpers for redirects. Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Redirects;

defined( 'ABSPATH' ) || exit;

final class Path {

	/** HTTP codes a redirect may use. 410 means "gone", with no target. */
	public const CODES = array( 301, 302, 307, 410 );

	/**
	 * Normalise a URL or path to the form stored in the table:
	 * relative to the site's home path, leading slash, no trailing slash,
	 * no query string or fragment, lowercase, percent-decoded.
	 *
	 * "https://example.com/blog/Old-Post/?utm=1" with home "/blog/" → "/old-post".
	 *
	 * @param string $url       Full URL or path.
	 * @param string $home_path Path part of home_url(), e.g. "/" or "/blog/".
	 */
	public static function normalize( string $url, string $home_path = '/' ): string {
		$url  = trim( $url );
		$path = (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = rawurldecode( $path );
		$path = '/' . ltrim( $path, '/' );

		$home = '/' . trim( $home_path, '/' );
		if ( '/' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
			$path = '' === $path ? '/' : $path;
		}

		$path = '/' === $path ? '/' : rtrim( $path, '/' );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path ) : strtolower( $path );
	}

	/**
	 * Is $target pointing back at $source (which would loop)?
	 */
	public static function is_loop( string $source, string $target, string $home_url ): bool {
		$home_host = (string) parse_url( $home_url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$host      = (string) parse_url( $target, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( '' !== $host && strtolower( $host ) !== strtolower( $home_host ) ) {
			return false;
		}
		$home_path = (string) parse_url( $home_url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return self::normalize( $source, $home_path ) === self::normalize( $target, $home_path );
	}

	/** File types that are never pages, so their 404s are not worth logging. */
	public const ASSET_EXTENSIONS = array( 'js', 'mjs', 'css', 'xsl', 'map', 'ico', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif', 'bmp', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'mp3', 'zip', 'gz', 'tar', 'rar', 'sql', 'bak', 'old', 'orig', 'swp', 'env', 'ini', 'log', 'yml', 'yaml', 'json', 'lock' );

	/** Path fragments that only vulnerability scanners and bots request. */
	public const PROBE_FRAGMENTS = array( '/wp-admin', '/wp-includes', '/wp-content/plugins', '/wp-content/themes', '/wp-login', '/xmlrpc', '/cgi-bin', '/vendor/', '/node_modules/', '/phpmyadmin', '/.' );

	/**
	 * Is a 404 on this normalized path worth a row in the log? Asset files,
	 * hidden files and scanner probes are skipped so bots cannot fill it.
	 */
	public static function loggable( string $path ): bool {
		if ( '/' === $path || strlen( $path ) > 190 ) {
			return false;
		}
		foreach ( self::PROBE_FRAGMENTS as $fragment ) {
			if ( false !== strpos( $path, $fragment ) ) {
				return false;
			}
		}
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		return '' === $ext || ! in_array( $ext, self::ASSET_EXTENSIONS, true );
	}

	public static function valid_code( int $code ): int {
		return in_array( $code, self::CODES, true ) ? $code : 301;
	}
}
