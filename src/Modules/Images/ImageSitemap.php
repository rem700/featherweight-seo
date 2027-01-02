<?php
/**
 * Image sitemap XML. WordPress sitemaps cannot carry image entries, so this
 * is a separate file. Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Images;

defined( 'ABSPATH' ) || exit;

final class ImageSitemap {

	/** Limit from the sitemap protocol extension. */
	private const MAX_PER_PAGE = 1000;

	/**
	 * Page number asked for: 0 for the index, null when the request is for something else.
	 */
	public static function requested( string $request_uri, string $home_url ): ?int {
		$path = (string) parse_url( $request_uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Kept free of WordPress for unit tests.
		$home = rtrim( (string) parse_url( $home_url, PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( 1 !== preg_match( '#^' . preg_quote( $home, '#' ) . '/image-sitemap(?:-([1-9]\d{0,4}))?\.xml$#', $path, $m ) ) {
			return null;
		}
		return (int) ( $m[1] ?? 0 );
	}

	/**
	 * Image addresses in post content, in order and without duplicates.
	 *
	 * @return string[]
	 */
	public static function extract( string $content, string $home_url ): array {
		preg_match_all( '/<img\b[^>]*?\ssrc\s*=\s*(["\'])(.*?)\1/is', $content, $m );
		$origin = (string) preg_replace( '#^(https?://[^/]+).*$#i', '$1', $home_url );
		$out    = array();
		foreach ( $m[2] as $src ) {
			$src = trim( html_entity_decode( $src, ENT_QUOTES, 'UTF-8' ) );
			if ( str_starts_with( $src, '//' ) ) {
				$src = strtok( $home_url, ':' ) . ':' . $src;
			} elseif ( str_starts_with( $src, '/' ) ) {
				$src = $origin . $src;
			}
			if ( preg_match( '#^https?://#i', $src ) ) {
				$out[ $src ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * @param array<int,array{url:string,images:string[]}> $pages
	 */
	public static function urlset( array $pages ): string {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		foreach ( $pages as $page ) {
			if ( ! $page['images'] ) {
				continue;
			}
			$xml .= '<url><loc>' . self::esc( $page['url'] ) . '</loc>';
			foreach ( array_slice( $page['images'], 0, self::MAX_PER_PAGE ) as $image ) {
				$xml .= '<image:image><image:loc>' . self::esc( $image ) . '</image:loc></image:image>';
			}
			$xml .= "</url>\n";
		}
		return $xml . "</urlset>\n";
	}

	/** Index of the sitemap pages. */
	public static function index( string $home_url, int $pages ): string {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		for ( $i = 1; $i <= $pages; $i++ ) {
			$xml .= '<sitemap><loc>' . self::esc( rtrim( $home_url, '/' ) . '/image-sitemap-' . $i . '.xml' ) . "</loc></sitemap>\n";
		}
		return $xml . "</sitemapindex>\n";
	}

	private static function esc( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
