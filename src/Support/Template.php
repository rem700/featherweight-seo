<?php
/**
 * Title and description templates with %variable% placeholders.
 *
 * Pure functions with no WordPress calls, so they are unit-tested directly.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

defined( 'ABSPATH' ) || exit;

final class Template {

	/**
	 * Replace %name% placeholders and tidy the result.
	 *
	 * Unknown placeholders are removed. When a value is empty, separators
	 * left hanging at either end or doubled in the middle are dropped,
	 * so "%title% %sep% %tagline%" with no tagline becomes just the title.
	 *
	 * @param array<string,string> $vars Placeholder name (without %) => value. Must include 'sep'.
	 */
	public static function render( string $template, array $vars ): string {
		$sep = isset( $vars['sep'] ) ? (string) $vars['sep'] : '';

		$out = preg_replace_callback(
			'/%([a-z_]+)%/',
			static function ( array $m ) use ( $vars ): string {
				if ( 'sep' === $m[1] ) {
					return "\x1F"; // Placeholder; resolved after empty values are known.
				}
				return isset( $vars[ $m[1] ] ) ? (string) $vars[ $m[1] ] : '';
			},
			$template
		);

		$out = (string) preg_replace( '/\s+/u', ' ', (string) $out );
		// Collapse repeated separators and trim them from the ends.
		$out = (string) preg_replace( '/\x1F(\s*\x1F)+/', "\x1F", $out );
		$out = trim( $out, " \x1F" );
		$out = str_replace( "\x1F", $sep, $out );

		return trim( (string) preg_replace( '/\s+/u', ' ', $out ) );
	}

	/**
	 * Shorten text to a limit on a word boundary, adding an ellipsis when cut.
	 */
	public static function excerpt( string $text, int $limit = 155 ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( self::length( $text ) <= $limit ) {
			return $text;
		}
		$cut   = self::substr( $text, 0, $limit );
		$space = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ' ) : strrpos( $cut, ' ' );
		if ( false !== $space && $space > $limit * 0.6 ) {
			$cut = self::substr( $cut, 0, (int) $space );
		}
		return rtrim( $cut, " ,.;:–—-" ) . '…';
	}

	private static function length( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	}

	private static function substr( string $s, int $start, int $len ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $s, $start, $len ) : substr( $s, $start, $len );
	}
}
