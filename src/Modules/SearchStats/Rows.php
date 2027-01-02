<?php
/**
 * Turns answers of Google and Bing into one table of pages. Unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

defined( 'ABSPATH' ) || exit;

final class Rows {

	/** Host without "www.", in lower case. */
	private static function host( string $url ): string {
		return (string) preg_replace( '/^www\./', '', strtolower( (string) parse_url( $url, PHP_URL_HOST ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Runs in unit tests without WordPress.
	}

	/**
	 * Path and query of a page of this site, or null for other sites. Makes
	 * http, https, www and #fragment variants of a page the same row.
	 */
	public static function key( string $url, string $home ): ?string {
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Runs in unit tests without WordPress.
		if ( ! is_array( $parts ) || self::host( $url ) !== self::host( $home ) ) {
			return null;
		}
		$path = $parts['path'] ?? '/';
		$base = rtrim( (string) parse_url( $home, PHP_URL_PATH ), '/' ) . '/'; // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Runs in unit tests without WordPress.
		if ( ! str_starts_with( rtrim( $path, '/' ) . '/', $base ) ) {
			return null;
		}
		return $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * The Search Console property that covers this site: the domain property
	 * if there is one, else the longest matching address. '' when none fits.
	 *
	 * @param string[] $properties
	 */
	public static function property( array $properties, string $home ): string {
		$host = strtolower( (string) parse_url( $home, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Runs in unit tests without WordPress.
		$best = '';
		foreach ( $properties as $property ) {
			if ( str_starts_with( $property, 'sc-domain:' ) ) {
				if ( '' !== $host && str_ends_with( '.' . $host, '.' . strtolower( substr( $property, 10 ) ) ) ) {
					return $property;
				}
			} elseif ( str_starts_with( rtrim( $home, '/' ) . '/', $property ) && strlen( $property ) > strlen( $best ) ) {
				$best = $property;
			}
		}
		return $best;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows of a Search Analytics answer with the dimension "page".
	 * @return array<string,array{0:int,1:int,2:float}> Page => clicks, impressions, average position.
	 */
	public static function google( array $rows, string $home ): array {
		$out = array();
		foreach ( $rows as $row ) {
			self::add( $out, self::key( (string) ( $row['keys'][0] ?? '' ), $home ), (int) ( $row['clicks'] ?? 0 ), (int) ( $row['impressions'] ?? 0 ), (float) ( $row['position'] ?? 0 ) );
		}
		return self::finish( $out );
	}

	/**
	 * Bing answers with one row per page and week, for as long as it has data.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @param int                            $now  Unix time.
	 * @return array<string,array{0:int,1:int,2:float}>
	 */
	public static function bing( array $rows, string $home, int $now ): array {
		$newest = $now - 14 * 86400; // Bing is some days behind, but older data must not pass for current.
		$times  = array();
		foreach ( $rows as $i => $row ) {
			$times[ $i ] = preg_match( '#/Date\((-?\d+)#', (string) ( $row['Date'] ?? '' ), $m ) ? intdiv( (int) $m[1], 1000 ) : 0;
			$newest      = max( $newest, $times[ $i ] );
		}
		$out = array();
		foreach ( $rows as $i => $row ) {
			if ( $times[ $i ] > $newest - 28 * 86400 ) {
				self::add( $out, self::key( (string) ( $row['Query'] ?? '' ), $home ), (int) ( $row['Clicks'] ?? 0 ), (int) ( $row['Impressions'] ?? 0 ), max( 0.0, (float) ( $row['AvgImpressionPosition'] ?? 0 ) ) );
			}
		}
		return self::finish( $out );
	}

	/**
	 * @param array<string,array{0:int,1:int,2:float,3:int}> $out
	 */
	private static function add( array &$out, ?string $key, int $clicks, int $impressions, float $position ): void {
		if ( null === $key ) {
			return;
		}
		$row         = $out[ $key ] ?? array( 0, 0, 0.0, 0 );
		$weight      = $position > 0 ? max( 1, $impressions ) : 0;
		$out[ $key ] = array( $row[0] + $clicks, $row[1] + $impressions, $row[2] + $position * $weight, $row[3] + $weight );
	}

	/**
	 * @param array<string,array{0:int,1:int,2:float,3:int}> $rows
	 * @return array<string,array{0:int,1:int,2:float}>
	 */
	private static function finish( array $rows ): array {
		return array_map( static fn( array $r ): array => array( $r[0], $r[1], $r[3] ? round( $r[2] / $r[3], 1 ) : 0.0 ), $rows );
	}

	/**
	 * One row per page with both engines.
	 *
	 * @param array<string,array{0:int,1:int,2:float}> $google
	 * @param array<string,array{0:int,1:int,2:float}> $bing
	 * @param string                                   $order google_clicks, google_impressions, google_position, bing_clicks, …
	 * @return array<string,array<string,int|float>>
	 */
	public static function table( array $google, array $bing, string $order ): array {
		$out = array();
		foreach ( array_keys( $google + $bing ) as $page ) {
			$g                     = $google[ $page ] ?? array( 0, 0, 0.0 );
			$b                     = $bing[ $page ] ?? array( 0, 0, 0.0 );
			$out[ (string) $page ] = array(
				'google_clicks'      => $g[0],
				'google_impressions' => $g[1],
				'google_position'    => $g[2],
				'bing_clicks'        => $b[0],
				'bing_impressions'   => $b[1],
				'bing_position'      => $b[2],
			);
		}
		$is_position = str_ends_with( $order, '_position' );
		uasort(
			$out,
			static function ( array $a, array $b ) use ( $order, $is_position ): int {
				$x = $a[ $order ] ?? 0;
				$y = $b[ $order ] ?? 0;
				if ( $is_position ) { // Best position first, pages without one last.
					$x = $x > 0 ? -$x : -PHP_INT_MAX;
					$y = $y > 0 ? -$y : -PHP_INT_MAX;
				}
				return array( $y, $b['google_impressions'] + $b['bing_impressions'] ) <=> array( $x, $a['google_impressions'] + $a['bing_impressions'] );
			}
		);
		return $out;
	}
}
