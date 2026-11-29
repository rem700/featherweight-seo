<?php
/**
 * Converts title/description variables from other SEO plugins to ours.
 * Pure functions, unit-tested. Unknown variables are dropped later by
 * Support\Template, so a converted template never prints raw placeholders.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

defined( 'ABSPATH' ) || exit;

final class Variables {

	/** Source variable name => our variable name. */
	public const MAP = array(
		'title'              => 'title',
		'post_title'         => 'title',
		'term_title'         => 'title',
		'term'               => 'title',
		'sitename'           => 'sitename',
		'sitetitle'          => 'sitename',
		'site_title'         => 'sitename',
		'sitedesc'           => 'tagline',
		'tagline'            => 'tagline',
		'sep'                => 'sep',
		'separator_sa'       => 'sep',
		'page'               => 'page',
		'pagenumber'         => 'page',
		'page_number'        => 'page',
		'current_pagination' => 'page',
		'excerpt'            => 'excerpt',
		'excerpt_only'       => 'excerpt',
		'post_excerpt'       => 'excerpt',
		'searchphrase'       => 'searchphrase',
		'search_query'       => 'searchphrase',
		'search_keywords'    => 'searchphrase',
	);

	/**
	 * @param string $source yoast|rankmath|aioseo|seopress
	 */
	public static function convert( string $text, string $source ): string {
		if ( '' === $text ) {
			return '';
		}
		switch ( $source ) {
			case 'yoast':
			case 'seopress':
				$pattern = '/%%([a-z_]+)%%/i';
				break;
			case 'aioseo':
				$pattern = '/#([a-z_]+)/i';
				break;
			default: // Rank Math uses %name%, like us.
				$pattern = '/%([a-z_]+)%/i';
		}
		$out = preg_replace_callback(
			$pattern,
			static function ( array $m ): string {
				$name = strtolower( $m[1] );
				return isset( self::MAP[ $name ] ) ? '%' . self::MAP[ $name ] . '%' : '';
			},
			$text
		);
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $out ) );
	}
}
