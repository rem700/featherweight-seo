<?php
/**
 * Finds links in content and judges check results. Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\LinkReport;

defined( 'ABSPATH' ) || exit;

final class Rules {

	public const OK      = 'ok';
	public const BROKEN  = 'broken';
	public const UNKNOWN = 'unknown';

	/**
	 * Absolute http(s) addresses of links in content, without fragments and duplicates.
	 *
	 * @param string $page_url Address of the page, for relative links.
	 * @return string[]
	 */
	public static function links( string $content, string $page_url ): array {
		preg_match_all( '/<a\b[^>]*?\shref\s*=\s*(["\'])(.*?)\1/is', $content, $m );
		// Navigation link blocks keep the address in the block comment.
		preg_match_all( '/<!-- wp:navigation-(?:link|submenu) [^>]*?"url":"((?:[^"\\\\]|\\\\.)*)"/', $content, $nav );
		$hrefs = array_merge( $m[2], array_map( static fn( string $u ): string => (string) json_decode( '"' . $u . '"' ), $nav[1] ) );
		$out   = array();
		foreach ( $hrefs as $href ) {
			$url = self::absolute( trim( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) ), $page_url );
			if ( '' !== $url ) {
				$out[ $url ] = true;
			}
		}
		return array_keys( $out );
	}

	/** Resolve a link address, or '' for anchors, mailto:, tel: and similar. */
	public static function absolute( string $href, string $page_url ): string {
		$href = (string) preg_replace( '/#.*$/s', '', $href );
		if ( '' === $href ) {
			return '';
		}
		if ( preg_match( '#^https?://[^/\s]#i', $href ) ) {
			return $href;
		}
		if ( preg_match( '/^[a-z][a-z0-9+.-]*:/i', $href ) || ! preg_match( '#^(https?:)//[^/?]+#i', $page_url, $origin ) ) {
			return '';
		}
		if ( str_starts_with( $href, '//' ) ) {
			return $origin[1] . $href;
		}
		if ( '/' === $href[0] ) {
			return $origin[0] . $href;
		}
		$path = (string) parse_url( $page_url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Kept free of WordPress for unit tests.
		if ( '?' === $href[0] ) {
			return $origin[0] . ( '' === $path ? '/' : $path ) . $href;
		}
		$segments = explode( '/', ltrim( (string) preg_replace( '#[^/]*$#', '', $path ), '/' ) );
		array_pop( $segments );
		list( $relative, $query ) = array_pad( explode( '?', $href, 2 ), 2, null );
		foreach ( explode( '/', (string) $relative ) as $part ) {
			if ( '..' === $part ) {
				array_pop( $segments );
			} elseif ( '.' !== $part ) {
				$segments[] = $part;
			}
		}
		return $origin[0] . '/' . implode( '/', $segments ) . ( null === $query ? '' : '?' . $query );
	}

	/**
	 * Judge a check. Servers that refuse automated requests (401, 403, 429…)
	 * are not reported, and a server that is down must fail twice first.
	 *
	 * @param int $status HTTP status, 0 when there was no answer.
	 * @param int $fails  Failed checks in a row, this one included.
	 */
	public static function verdict( int $status, int $fails ): string {
		if ( $status >= 200 && $status < 400 ) {
			return self::OK;
		}
		if ( 404 === $status || 410 === $status ) {
			return self::BROKEN;
		}
		if ( ( 0 === $status || $status >= 500 ) && 999 !== $status ) {
			return $fails >= 2 ? self::BROKEN : self::UNKNOWN;
		}
		return self::UNKNOWN;
	}

	public static function same_site( string $url, string $home_url ): bool {
		$host = static fn( string $u ): string => (string) preg_replace( '/^www\./', '', strtolower( (string) parse_url( $u, PHP_URL_HOST ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return $host( $url ) === $host( $home_url );
	}
}
