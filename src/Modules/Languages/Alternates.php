<?php
/**
 * Pure helpers for language alternates (hreflang and og:locale:alternate).
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Languages;

defined( 'ABSPATH' ) || exit;

final class Alternates {

	/**
	 * Clean an hreflang => URL list: drop blocked (noindex) URLs, add
	 * x-default when missing, and return nothing when only one language is left.
	 *
	 * @param array<string,string> $hreflangs
	 * @param string[]             $blocked   URLs that must not be listed.
	 * @return array<string,string>
	 */
	public static function hreflangs( array $hreflangs, array $blocked, string $x_default ): array {
		$blocked = array_map( array( self::class, 'key' ), $blocked );
		$out     = array();
		foreach ( $hreflangs as $lang => $url ) {
			$url = (string) $url;
			if ( '' === $url || in_array( self::key( $url ), $blocked, true ) ) {
				continue;
			}
			$out[ (string) $lang ] = $url;
		}
		$languages = array_diff( array_keys( $out ), array( 'x-default' ) );
		if ( count( $languages ) < 2 ) {
			return array();
		}
		if ( ! isset( $out['x-default'] ) && '' !== $x_default ) {
			$match = array_search( self::key( $x_default ), array_map( array( self::class, 'key' ), $out ), true );
			if ( false !== $match ) {
				$out['x-default'] = $out[ $match ]; // Same spelling as the language's own link.
			}
		}
		return $out;
	}

	/**
	 * Locales for og:locale:alternate: Facebook format (xx_XX), without the current one.
	 *
	 * @param string[] $locales
	 * @return string[]
	 */
	public static function og_locales( array $locales, string $current ): array {
		$current = self::og_locale( $current );
		$out     = array();
		foreach ( $locales as $locale ) {
			$locale = self::og_locale( (string) $locale );
			if ( '' !== $locale && $locale !== $current && ! in_array( $locale, $out, true ) ) {
				$out[] = $locale;
			}
		}
		return $out;
	}

	/** "ru-ru", "ru_RU" → "ru_RU"; "hu" → "hu_HU". */
	public static function og_locale( string $locale ): string {
		$parts = preg_split( '/[-_]/', trim( $locale ) );
		if ( ! $parts || '' === $parts[0] || ! preg_match( '/^[a-z]{2,3}$/i', $parts[0] ) ) {
			return '';
		}
		$lang   = strtolower( $parts[0] );
		$region = isset( $parts[1] ) && preg_match( '/^[a-z]{2}$/i', $parts[1] ) ? strtoupper( $parts[1] ) : strtoupper( $lang );
		return $lang . '_' . $region;
	}

	private static function key( string $url ): string {
		return untrailingslashit( strtolower( (string) preg_replace( '#^https?://#i', '', $url ) ) );
	}
}
