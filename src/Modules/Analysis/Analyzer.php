<?php
/**
 * Rule-based page checks: focus keyword, headings, text length, images, links.
 *
 * Works on plain values, no database access, so it is fast and unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Analysis;

use Featherweight\SEO\Support\Text;

defined( 'ABSPATH' ) || exit;

final class Analyzer {

	public const GOOD = 'good';
	public const WARN = 'warn';
	public const BAD  = 'bad';

	private const TITLE_MAX       = 60;
	private const TITLE_MIN       = 30;
	private const DESCRIPTION_MAX = 160;
	private const DESCRIPTION_MIN = 100;
	private const WORDS_MIN       = 300;
	private const WORDS_SHORT     = 150;
	private const DENSITY_MAX     = 3.0;

	/**
	 * @param array{keyword:string,title:string,description:string,slug:string,content:string,home_url:string} $page
	 *        Title and description as search engines will see them; content as stored in the editor.
	 * @return array<int,array{id:string,status:string,text:string}>
	 */
	public static function check( array $page ): array {
		$html    = self::clean( $page['content'] );
		$words   = Keyphrase::words( Text::plain( self::spaced( $html ) ) );
		$phrases = array_values( array_filter( array_map( 'trim', explode( ',', $page['keyword'] ) ), static fn( string $p ): bool => '' !== $p ) );

		$checks = array();
		if ( $phrases ) {
			$checks = self::keyword_checks( $phrases[0], $page, $html, $words );
			foreach ( array_slice( $phrases, 1 ) as $i => $extra ) {
				$found    = Keyphrase::in_text( $extra, implode( ' ', $words ) );
				$checks[] = self::row(
					'keyword_extra_' . ( $i + 1 ),
					$found ? self::GOOD : self::WARN,
					/* translators: %s: keyword. */
					sprintf( $found ? __( 'The text mentions the additional keyword "%s".', 'featherweight-seo' ) : __( 'The text does not mention the additional keyword "%s".', 'featherweight-seo' ), $extra )
				);
			}
		} else {
			$checks[] = self::row( 'keyword', self::WARN, __( 'Set a focus keyword to check how well the page covers it.', 'featherweight-seo' ) );
		}

		return array_merge(
			$checks,
			self::snippet_checks( $page['title'], $page['description'] ),
			self::text_checks( $html, count( $words ) ),
			self::image_checks( $html ),
			self::link_checks( $html, $page['home_url'] )
		);
	}

	/**
	 * @param array<int,array{id:string,status:string,text:string}> $checks
	 * @return array{good:int,total:int}
	 */
	public static function summary( array $checks ): array {
		return array(
			'good'  => count( array_filter( $checks, static fn( array $c ): bool => self::GOOD === $c['status'] ) ),
			'total' => count( $checks ),
		);
	}

	/**
	 * @param array<string,string> $page
	 * @param string[]             $words
	 * @return array<int,array{id:string,status:string,text:string}>
	 */
	private static function keyword_checks( string $keyword, array $page, string $html, array $words ): array {
		$checks   = array();
		$in_title = Keyphrase::in_text( $keyword, $page['title'] );
		$checks[] = self::row( 'keyword_title', $in_title ? self::GOOD : self::BAD, $in_title ? __( 'The focus keyword is in the SEO title.', 'featherweight-seo' ) : __( 'Add the focus keyword to the SEO title.', 'featherweight-seo' ) );

		$in_desc  = Keyphrase::in_text( $keyword, $page['description'] );
		$checks[] = self::row( 'keyword_description', $in_desc ? self::GOOD : self::WARN, $in_desc ? __( 'The focus keyword is in the meta description.', 'featherweight-seo' ) : __( 'Add the focus keyword to the meta description.', 'featherweight-seo' ) );

		$in_slug = self::in_slug( $keyword, $page['slug'] );
		if ( null !== $in_slug ) {
			$checks[] = self::row( 'keyword_slug', $in_slug ? self::GOOD : self::WARN, $in_slug ? __( 'The focus keyword is in the page address.', 'featherweight-seo' ) : __( 'The focus keyword is not in the page address. Worth changing only for a page that is not published yet.', 'featherweight-seo' ) );
		}

		if ( ! $words ) {
			return $checks;
		}
		$in_intro = Keyphrase::in_text( $keyword, implode( ' ', array_slice( $words, 0, 100 ) ) );
		$checks[] = self::row( 'keyword_intro', $in_intro ? self::GOOD : self::WARN, $in_intro ? __( 'The focus keyword appears early in the text.', 'featherweight-seo' ) : __( 'Mention the focus keyword in the first 100 words.', 'featherweight-seo' ) );

		$subheadings = self::headings( $html, '2-6' );
		if ( $subheadings ) {
			$hit      = self::any_contains( $keyword, $subheadings );
			$checks[] = self::row( 'keyword_heading', $hit ? self::GOOD : self::WARN, $hit ? __( 'A subheading contains the focus keyword.', 'featherweight-seo' ) : __( 'Use the focus keyword in at least one subheading.', 'featherweight-seo' ) );
		}

		$alts = array_filter( array_map( static fn( array $img ): string => $img['alt'], self::images( $html ) ), static fn( string $alt ): bool => '' !== $alt );
		if ( $alts ) {
			$hit      = self::any_contains( $keyword, $alts );
			$checks[] = self::row( 'keyword_alt', $hit ? self::GOOD : self::WARN, $hit ? __( 'An image alt text contains the focus keyword.', 'featherweight-seo' ) : __( 'No image alt text contains the focus keyword. Add it where it describes the picture.', 'featherweight-seo' ) );
		}

		$count   = Keyphrase::count( $keyword, $words );
		$density = 100 * $count * count( Keyphrase::words( $keyword ) ) / count( $words );
		if ( 0 === $count ) {
			$checks[] = self::row( 'keyword_density', self::BAD, __( 'The exact focus keyword does not appear in the text.', 'featherweight-seo' ) );
		} elseif ( $density > self::DENSITY_MAX && $count > 3 ) {
			/* translators: 1: number of times, 2: percentage. */
			$checks[] = self::row( 'keyword_density', self::BAD, sprintf( __( 'The focus keyword appears %1$d times (%2$s%% of the text). That reads as keyword stuffing.', 'featherweight-seo' ), $count, number_format( $density, 1 ) ) );
		} else {
			/* translators: 1: number of times, 2: percentage. */
			$checks[] = self::row( 'keyword_density', self::GOOD, sprintf( __( 'The focus keyword appears in the text: %1$d (%2$s%%).', 'featherweight-seo' ), $count, number_format( $density, 1 ) ) );
		}
		return $checks;
	}

	/**
	 * @return array<int,array{id:string,status:string,text:string}>
	 */
	private static function snippet_checks( string $title, string $description ): array {
		$checks = array();
		$len    = mb_strlen( $title );
		if ( 0 === $len ) {
			$checks[] = self::row( 'title_length', self::BAD, __( 'The page has no title.', 'featherweight-seo' ) );
		} elseif ( $len > self::TITLE_MAX ) {
			/* translators: 1: length, 2: maximum. */
			$checks[] = self::row( 'title_length', self::WARN, sprintf( __( 'The SEO title has %1$d characters and may be cut in search results. Aim for %2$d or fewer.', 'featherweight-seo' ), $len, self::TITLE_MAX ) );
		} elseif ( $len < self::TITLE_MIN ) {
			/* translators: %d: length. */
			$checks[] = self::row( 'title_length', self::WARN, sprintf( __( 'The SEO title is short (%d characters). There is room to say more.', 'featherweight-seo' ), $len ) );
		} else {
			/* translators: %d: length. */
			$checks[] = self::row( 'title_length', self::GOOD, sprintf( __( 'The SEO title length is good (%d characters).', 'featherweight-seo' ), $len ) );
		}

		$len = mb_strlen( $description );
		if ( 0 === $len ) {
			$checks[] = self::row( 'description_length', self::BAD, __( 'The page has no meta description.', 'featherweight-seo' ) );
		} elseif ( $len > self::DESCRIPTION_MAX ) {
			/* translators: 1: length, 2: maximum. */
			$checks[] = self::row( 'description_length', self::WARN, sprintf( __( 'The meta description has %1$d characters and may be cut. Aim for %2$d or fewer.', 'featherweight-seo' ), $len, self::DESCRIPTION_MAX ) );
		} elseif ( $len < self::DESCRIPTION_MIN ) {
			/* translators: %d: length. */
			$checks[] = self::row( 'description_length', self::WARN, sprintf( __( 'The meta description is short (%d characters). There is room to say more.', 'featherweight-seo' ), $len ) );
		} else {
			/* translators: %d: length. */
			$checks[] = self::row( 'description_length', self::GOOD, sprintf( __( 'The meta description length is good (%d characters).', 'featherweight-seo' ), $len ) );
		}
		return $checks;
	}

	/**
	 * @return array<int,array{id:string,status:string,text:string}>
	 */
	private static function text_checks( string $html, int $words ): array {
		$checks = array();
		if ( $words >= self::WORDS_MIN ) {
			/* translators: %d: number of words. */
			$checks[] = self::row( 'text_length', self::GOOD, sprintf( __( 'The text has %d words.', 'featherweight-seo' ), $words ) );
		} else {
			/* translators: 1: number of words, 2: recommended minimum. */
			$checks[] = self::row( 'text_length', $words < self::WORDS_SHORT ? self::BAD : self::WARN, sprintf( __( 'The text has %1$d words. %2$d or more usually covers a topic better; short pages such as contacts are fine as they are.', 'featherweight-seo' ), $words, self::WORDS_MIN ) );
		}

		if ( self::headings( $html, '1' ) ) {
			$checks[] = self::row( 'h1', self::WARN, __( 'The text contains an H1 heading. Themes already print the page title as H1, so use H2 and lower inside the text.', 'featherweight-seo' ) );
		}

		$longest = self::longest_section( $html );
		if ( $longest > self::WORDS_MIN ) {
			/* translators: %d: number of words. */
			$checks[] = self::row( 'subheadings', self::WARN, sprintf( __( 'A part of %d words has no subheading. Split it up with H2 or H3 headings.', 'featherweight-seo' ), $longest ) );
		} elseif ( $words >= self::WORDS_MIN ) {
			$checks[] = self::row( 'subheadings', self::GOOD, __( 'Subheadings split the text well.', 'featherweight-seo' ) );
		}

		$jump = self::skipped_level( $html );
		if ( '' !== $jump ) {
			/* translators: %s: heading levels, e.g. "H2 → H4". */
			$checks[] = self::row( 'heading_order', self::WARN, sprintf( __( 'Heading levels skip a step: %s.', 'featherweight-seo' ), $jump ) );
		}
		return $checks;
	}

	/**
	 * @return array<int,array{id:string,status:string,text:string}>
	 */
	private static function image_checks( string $html ): array {
		$images = self::images( $html );
		if ( ! $images ) {
			return array( self::row( 'images', self::WARN, __( 'The text has no images.', 'featherweight-seo' ) ) );
		}
		$missing = count( array_filter( $images, static fn( array $img ): bool => '' === $img['alt'] && ! $img['decorative'] ) );
		if ( $missing ) {
			/* translators: 1: images without alt, 2: all images. */
			return array( self::row( 'image_alt', self::BAD, sprintf( __( 'Images without alt text: %1$d of %2$d.', 'featherweight-seo' ), $missing, count( $images ) ) ) );
		}
		return array( self::row( 'image_alt', self::GOOD, __( 'All images have alt text.', 'featherweight-seo' ) ) );
	}

	/**
	 * @return array<int,array{id:string,status:string,text:string}>
	 */
	private static function link_checks( string $html, string $home_url ): array {
		$home     = self::host( $home_url );
		$internal = 0;
		$external = 0;
		preg_match_all( '/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/is', $html, $m );
		foreach ( $m[2] as $href ) {
			$href = trim( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $href || '#' === $href[0] || ( preg_match( '/^[a-z][a-z0-9+.-]*:/i', $href ) && ! preg_match( '/^https?:/i', $href ) ) ) {
				continue;
			}
			$host = self::host( $href );
			if ( '' === $host || $host === $home ) {
				++$internal;
			} else {
				++$external;
			}
		}
		return array(
			/* translators: %d: number of links. */
			self::row( 'links_internal', $internal ? self::GOOD : self::WARN, $internal ? sprintf( __( 'Links to other pages of this site: %d.', 'featherweight-seo' ), $internal ) : __( 'The text does not link to other pages of this site.', 'featherweight-seo' ) ),
			/* translators: %d: number of links. */
			self::row( 'links_external', $external ? self::GOOD : self::WARN, $external ? sprintf( __( 'Links to other sites: %d.', 'featherweight-seo' ), $external ) : __( 'The text does not link to other sites. A link to a source helps readers check facts.', 'featherweight-seo' ) ),
		);
	}

	/**
	 * Null when the slug cannot be compared, e.g. a Cyrillic keyword with a transliterated slug.
	 */
	private static function in_slug( string $keyword, string $slug ): ?bool {
		$slug = rawurldecode( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$keyword    = remove_accents( $keyword );
		$slug       = remove_accents( $slug );
		$only_ascii = static fn( string $s ): bool => 1 === preg_match( '/^[\x00-\x7F]*$/', $s );
		if ( $only_ascii( $slug ) && ! $only_ascii( $keyword ) ) {
			return null;
		}
		return Keyphrase::in_text( $keyword, str_replace( array( '-', '_' ), ' ', $slug ) );
	}

	/** Drop block comments, scripts and shortcode tags, keeping the text between shortcodes. */
	private static function clean( string $content ): string {
		$content = (string) preg_replace( '/<!--.*?-->/s', '', $content );
		$content = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $content );
		return (string) preg_replace( '/\[\/?[a-z][\w-]*(?:\s[^\]]*)?\]/i', ' ', $content );
	}

	/** Keep words of neighbouring blocks apart once the tags are gone. */
	private static function spaced( string $html ): string {
		return (string) preg_replace( '#(</(?:p|h[1-6]|li|td|th|div|figcaption|blockquote|dt|dd)>|<br\s*/?>)#i', '$1 ', $html );
	}

	/**
	 * @param string $levels Digit or range for a character class, e.g. "2-6".
	 * @return string[]
	 */
	private static function headings( string $html, string $levels ): array {
		preg_match_all( '#<h([' . $levels . '])\b[^>]*>(.*?)</h\1>#is', $html, $m );
		return array_map( array( Text::class, 'plain' ), $m[2] );
	}

	/**
	 * @return array<int,array{alt:string,decorative:bool}>
	 */
	private static function images( string $html ): array {
		preg_match_all( '/<img\b[^>]*>/i', $html, $m );
		$out = array();
		foreach ( $m[0] as $tag ) {
			$alt   = preg_match( '/\salt\s*=\s*(["\'])(.*?)\1/is', $tag, $a ) ? trim( $a[2] ) : '';
			$out[] = array(
				'alt'        => Text::plain( $alt ),
				'decorative' => 1 === preg_match( '/\srole\s*=\s*["\']?(?:presentation|none)\b|\saria-hidden\s*=\s*["\']?true/i', $tag ),
			);
		}
		return $out;
	}

	/** Most words between two H2–H6 headings, counting the start and end of the text. */
	private static function longest_section( string $html ): int {
		$parts = preg_split( '#<h[2-6]\b[^>]*>.*?</h[2-6]>#is', $html );
		$max   = 0;
		foreach ( false === $parts ? array() : $parts as $part ) {
			$max = max( $max, count( Keyphrase::words( Text::plain( self::spaced( $part ) ) ) ) );
		}
		return $max;
	}

	/** First place where headings go down by more than one level, or ''. */
	private static function skipped_level( string $html ): string {
		preg_match_all( '/<h([1-6])\b/i', $html, $m );
		$previous = 1; // The page title.
		foreach ( array_map( 'intval', $m[1] ) as $level ) {
			if ( $level > $previous + 1 ) {
				return 'H' . $previous . ' → H' . $level;
			}
			$previous = $level;
		}
		return '';
	}

	/**
	 * @param string[] $texts
	 */
	private static function any_contains( string $keyword, array $texts ): bool {
		foreach ( $texts as $text ) {
			if ( Keyphrase::in_text( $keyword, $text ) ) {
				return true;
			}
		}
		return false;
	}

	private static function host( string $url ): string {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Kept free of WordPress for unit tests.
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * @return array{id:string,status:string,text:string}
	 */
	private static function row( string $id, string $status, string $text ): array {
		return array(
			'id'     => $id,
			'status' => $status,
			'text'   => $text,
		);
	}
}
