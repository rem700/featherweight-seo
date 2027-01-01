<?php
/**
 * Finds a focus keyword in text, tolerating word endings.
 *
 * Inflected languages (Hungarian, Ukrainian, German…) rarely repeat a
 * keyword in its dictionary form, so words match on a shared stem-like
 * prefix instead of letter by letter. Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Analysis;

defined( 'ABSPATH' ) || exit;

final class Keyphrase {

	/** Letters a longer form may add to the keyword ("tréning" → "tréningekkel"). */
	private const MAX_ENDING = 5;

	/**
	 * @return string[] Lowercase words of the text, in order.
	 */
	public static function words( string $text ): array {
		if ( ! preg_match_all( '/[\p{L}\p{N}]+(?:[\'’][\p{L}\p{N}]+)*/u', mb_strtolower( $text ), $m ) ) {
			return array();
		}
		return $m[0];
	}

	/** All words of the phrase occur in the text, in any order. */
	public static function in_text( string $phrase, string $text ): bool {
		$needles = self::words( $phrase );
		$words   = array_unique( self::words( $text ) );
		foreach ( $needles as $needle ) {
			$found = false;
			foreach ( $words as $word ) {
				if ( self::same_word( $needle, $word ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		}
		return array() !== $needles;
	}

	/**
	 * How often the phrase occurs with its words next to each other.
	 *
	 * @param string[] $words Result of words().
	 */
	public static function count( string $phrase, array $words ): int {
		$needles = self::words( $phrase );
		$size    = count( $needles );
		$words   = array_values( $words );
		$count   = 0;
		if ( 0 === $size ) {
			return 0;
		}
		for ( $i = 0, $last = count( $words ) - $size; $i <= $last; $i++ ) {
			$hit = true;
			foreach ( $needles as $j => $needle ) {
				if ( ! self::same_word( $needle, $words[ $i + $j ] ) ) {
					$hit = false;
					break;
				}
			}
			if ( $hit ) {
				++$count;
				$i += $size - 1;
			}
		}
		return $count;
	}

	/**
	 * Same word apart from its ending. Short words and numbers must match exactly.
	 */
	public static function same_word( string $a, string $b ): bool {
		if ( $a === $b ) {
			return true;
		}
		$len_a = mb_strlen( $a );
		$len_b = mb_strlen( $b );
		if ( $len_a < 4 || $len_b < 4 || $len_b - $len_a > self::MAX_ENDING || ctype_digit( $a ) || ctype_digit( $b ) ) {
			return false;
		}
		// Up to two last letters of the keyword may change; four always have to match.
		$stem = max( 4, $len_a - 2 );
		return mb_substr( $a, 0, $stem ) === mb_substr( $b, 0, $stem );
	}
}
