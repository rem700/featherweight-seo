<?php
/**
 * IndexNow protocol details. Pure functions, unit-tested.
 *
 * @see https://www.indexnow.org/documentation
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\IndexNow;

defined( 'ABSPATH' ) || exit;

final class Submission {

	/** Shared endpoint: one request reaches every participating search engine. */
	public const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/** Protocol limit per request. */
	public const MAX_URLS = 10000;

	/**
	 * Request body, or null when no address belongs to the site.
	 *
	 * @param string[] $urls
	 * @return array{host:string,key:string,keyLocation:string,urlList:string[]}|null
	 */
	public static function body( array $urls, string $key, string $home_url ): ?array {
		$host = (string) parse_url( $home_url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Kept free of WordPress for unit tests.
		$base = rtrim( $home_url, '/' ) . '/';
		// The key file covers only addresses below its own folder.
		$own = array_values( array_unique( array_filter( $urls, static fn( string $url ): bool => str_starts_with( $url, $base ) ) ) );
		if ( '' === $host || ! $own ) {
			return null;
		}
		return array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => $base . $key . '.txt',
			'urlList'     => array_slice( $own, 0, self::MAX_URLS ),
		);
	}

	/** Key asked for by a request such as /0123…ef.txt, or ''. */
	public static function requested_key( string $request_uri, string $home_url ): string {
		$path = (string) parse_url( $request_uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$home = rtrim( (string) parse_url( $home_url, PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return 1 === preg_match( '#^' . preg_quote( $home, '#' ) . '/([a-f0-9]{32})\.txt$#', $path, $m ) ? $m[1] : '';
	}

	/** Worth sending again later: no answer, too many requests or a server error. */
	public static function should_retry( int $status ): bool {
		return 0 === $status || 429 === $status || $status >= 500;
	}
}
