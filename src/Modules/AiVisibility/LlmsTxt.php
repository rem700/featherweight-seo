<?php
/**
 * Builds an llms.txt file (https://llmstxt.org) from plain data.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\AiVisibility;

defined( 'ABSPATH' ) || exit;

final class LlmsTxt {

	/**
	 * @param string                                                                      $name     Site name (H1).
	 * @param string                                                                      $summary  One-line summary (blockquote).
	 * @param string                                                                      $intro    Optional free text after the summary.
	 * @param array<string,array<int,array<string,mixed>>>                                     $sections Heading => links with title, url and optional description; filterable, so not trusted.
	 */
	public static function build( string $name, string $summary, string $intro, array $sections ): string {
		$out = '# ' . self::line( $name ) . "\n";
		if ( '' !== trim( $summary ) ) {
			$out .= "\n> " . self::line( $summary ) . "\n";
		}
		if ( '' !== trim( $intro ) ) {
			$out .= "\n" . trim( str_replace( "\r", '', $intro ) ) . "\n";
		}
		foreach ( $sections as $heading => $links ) {
			if ( ! $links ) {
				continue;
			}
			$out .= "\n## " . self::line( (string) $heading ) . "\n\n";
			foreach ( $links as $link ) {
				$title = self::line( (string) ( $link['title'] ?? '' ) );
				$url   = (string) ( $link['url'] ?? '' );
				if ( '' === $url ) {
					continue;
				}
				if ( '' === $title ) {
					$title = $url;
				}
				$out .= '- [' . str_replace( array( '[', ']' ), array( '(', ')' ), $title ) . '](' . str_replace( array( ' ', ')' ), array( '%20', '%29' ), $url ) . ')';
				$desc = self::line( (string) ( $link['description'] ?? '' ) );
				if ( '' !== $desc ) {
					$out .= ': ' . $desc;
				}
				$out .= "\n";
			}
		}
		return $out;
	}

	private static function line( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
