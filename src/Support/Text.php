<?php
/**
 * Plain-text helpers.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

defined( 'ABSPATH' ) || exit;

final class Text {

	/**
	 * Turn WordPress display text into plain text: strip tags and decode
	 * entities. Site names and titles come HTML-escaped from WordPress
	 * ("Bloom &amp; Petal", "It&#8217;s"), so they must be decoded before
	 * they go into JSON, plain-text files or a second round of escaping.
	 *
	 * @param mixed $text
	 */
	public static function plain( $text ): string {
		$text = is_scalar( $text ) ? (string) $text : '';
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text );
		$text = wp_strip_all_tags( $text );
		// Decode until stable: some values arrive escaped more than once.
		for ( $i = 0; $i < 3; $i++ ) {
			$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $text ) {
				break;
			}
			$text = $decoded;
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
