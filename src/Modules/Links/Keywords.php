<?php
/**
 * Rule-based keyword extraction and scoring for link suggestions.
 * No AI, no external services; pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Links;

defined( 'ABSPATH' ) || exit;

final class Keywords {

	/** Common English words that carry no topic. Words under 4 letters are dropped anyway. */
	public const STOPWORDS = array(
		'about',
		'after',
		'again',
		'also',
		'among',
		'been',
		'before',
		'being',
		'between',
		'both',
		'could',
		'does',
		'doing',
		'down',
		'during',
		'each',
		'even',
		'every',
		'from',
		'further',
		'have',
		'having',
		'here',
		'into',
		'just',
		'like',
		'many',
		'more',
		'most',
		'much',
		'must',
		'only',
		'other',
		'over',
		'same',
		'should',
		'some',
		'such',
		'than',
		'that',
		'their',
		'them',
		'then',
		'there',
		'these',
		'they',
		'this',
		'those',
		'through',
		'under',
		'until',
		'very',
		'want',
		'were',
		'what',
		'when',
		'where',
		'which',
		'while',
		'will',
		'with',
		'within',
		'without',
		'would',
		'your',
		'yours',
		'make',
		'made',
		'need',
		'used',
		'using',
		'well',
		'still',
		'because',
		'how',
		'why',
		'best',
		'good',
		'great',
		'new',
	);

	/**
	 * Lowercase word tokens of 4+ letters, without stopwords.
	 *
	 * @return string[]
	 */
	public static function tokens( string $text ): array {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		preg_match_all( '/[\p{L}\p{N}]{4,}/u', $text, $m );
		return array_values( array_diff( $m[0], self::STOPWORDS ) );
	}

	/**
	 * Weighted keywords for a document. Title words count three times.
	 *
	 * @return array<string,int> word => weight, highest first.
	 */
	public static function extract( string $title, string $content, int $limit = 12 ): array {
		$weights = array();
		// Title words first, so ties keep title order.
		foreach ( self::tokens( $title ) as $word ) {
			$weights[ $word ] = ( $weights[ $word ] ?? 0 ) + 3;
		}
		foreach ( self::tokens( $content ) as $word ) {
			$weights[ $word ] = ( $weights[ $word ] ?? 0 ) + 1;
		}
		// Ignore numbers-only tokens such as years.
		$weights = array_filter(
			$weights,
			static function ( $w, $word ): bool {
				return ! ctype_digit( (string) $word );
			},
			ARRAY_FILTER_USE_BOTH
		);
		// Stable sort by weight (arsort is not stable before PHP 8).
		$order = array_flip( array_keys( $weights ) );
		uksort(
			$weights,
			static function ( $a, $b ) use ( $weights, $order ): int {
				$by_weight = $weights[ $b ] <=> $weights[ $a ];
				return 0 !== $by_weight ? $by_weight : $order[ $a ] <=> $order[ $b ];
			}
		);
		return array_slice( $weights, 0, $limit, true );
	}

	/**
	 * Score a candidate by the keywords its title (and, at lower weight, excerpt) shares with ours.
	 *
	 * @param array<string,int> $keywords
	 * @return array{score:int,matched:string[]}
	 */
	public static function score( array $keywords, string $candidate_title, string $candidate_excerpt = '' ): array {
		$title_words   = array_unique( self::tokens( $candidate_title ) );
		$excerpt_words = array_unique( self::tokens( $candidate_excerpt ) );
		$score         = 0;
		$matched       = array();
		foreach ( $keywords as $word => $weight ) {
			$word = (string) $word;
			if ( in_array( $word, $title_words, true ) ) {
				$score    += 3 * $weight;
				$matched[] = $word;
			} elseif ( in_array( $word, $excerpt_words, true ) ) {
				$score += $weight;
			}
		}
		return array(
			'score'   => $score,
			'matched' => $matched,
		);
	}

	/**
	 * URLs already linked from HTML content, without fragments or trailing slashes.
	 *
	 * @return string[]
	 */
	public static function linked_urls( string $html ): array {
		preg_match_all( '/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', $html, $m );
		$out = array();
		foreach ( $m[2] as $href ) {
			$out[] = self::clean_url( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) );
		}
		return array_values( array_unique( $out ) );
	}

	public static function clean_url( string $url ): string {
		$url = (string) preg_replace( '/#.*$/', '', trim( $url ) );
		$url = (string) preg_replace( '#^https?://#i', '//', $url );
		return rtrim( strtolower( $url ), '/' );
	}
}
