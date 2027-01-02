<?php
/**
 * Multilingual sites with Polylang or WPML.
 *
 * The language plugin keeps printing hreflang links; this module cleans
 * them (no noindex pages, x-default added), adds og:locale:alternate and
 * makes sure translated settings are read in the visitor's language.
 * Settings are translated through wpml-config.xml, which both plugins read.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Languages;

use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\Support\Context;
use Featherweight\SEO\Support\CurrentContext;
use Featherweight\SEO\Support\PageType;

defined( 'ABSPATH' ) || exit;

final class LanguagesModule implements Module {

	public function __construct(
		private readonly Options $options,
		private readonly PostMeta $post_meta,
		private readonly CurrentContext $current
	) {
	}

	public function register(): void {
		// Settings may have been read before the language was known.
		add_action( 'pll_language_defined', array( $this->options, 'flush_cache' ) );
		add_action( 'wpml_language_has_switched', array( $this->options, 'flush_cache' ) );

		if ( is_admin() ) {
			return;
		}
		add_filter( 'pll_rel_hreflang_attributes', array( $this, 'polylang_hreflangs' ) );
		add_filter( 'wpml_hreflangs', array( $this, 'wpml_hreflangs' ) );
		add_filter( 'fwseo_head_data', array( $this, 'head_data' ), 10, 2 );
	}

	public static function polylang_active(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_current_language' );
	}

	public static function wpml_active(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * @param mixed $hreflangs
	 * @return array<string,string>
	 */
	public function polylang_hreflangs( $hreflangs ): array {
		$default = function_exists( 'pll_home_url' ) && function_exists( 'pll_default_language' ) ? (string) pll_home_url( (string) pll_default_language() ) : '';
		return $this->clean( (array) $hreflangs, is_front_page() ? $default : '' );
	}

	/**
	 * @param mixed $hreflangs
	 * @return array<string,string>
	 */
	public function wpml_hreflangs( $hreflangs ): array {
		return $this->clean( (array) $hreflangs, '' );
	}

	/**
	 * @param array<string,string> $hreflangs
	 * @return array<string,string>
	 */
	private function clean( array $hreflangs, string $x_default ): array {
		if ( ! empty( $this->current->get()->robots()['noindex'] ) ) {
			return array(); // Never point other languages at a page hidden from search.
		}
		$blocked = array();
		$post    = $this->current->get()->post;
		if ( $post && function_exists( 'pll_get_post_translations' ) ) {
			$hidden = array_intersect( array_map( 'intval', (array) pll_get_post_translations( (int) $post->ID ) ), $this->post_meta->noindex_ids() );
			foreach ( $hidden as $id ) {
				$blocked[] = (string) get_permalink( $id );
			}
		}
		/**
		 * Filters hreflang links before the language plugin prints them.
		 *
		 * @param array<string,string> $hreflangs hreflang => URL.
		 */
		return (array) apply_filters( 'fwseo_hreflangs', Alternates::hreflangs( $hreflangs, $blocked, $x_default ) );
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public function head_data( array $data, Context $ctx ): array {
		$data['locale_alternates'] = Alternates::og_locales( $this->translation_locales( $ctx ), (string) ( $data['locale'] ?? '' ) );
		return $data;
	}

	/**
	 * Locales that have a translation of the current page.
	 *
	 * @return string[]
	 */
	private function translation_locales( Context $ctx ): array {
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs   = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$locales = (array) pll_languages_list( array( 'fields' => 'locale' ) );
			$map     = count( $slugs ) === count( $locales ) ? array_combine( $slugs, $locales ) : array();
			if ( $ctx->post && function_exists( 'pll_get_post_translations' ) ) {
				$have = array_keys( (array) pll_get_post_translations( (int) $ctx->post->ID ) );
			} elseif ( $ctx->term && function_exists( 'pll_get_term_translations' ) ) {
				$have = array_keys( (array) pll_get_term_translations( (int) $ctx->term->term_id ) );
			} elseif ( PageType::Home === $ctx->type ) {
				$have = $slugs;
			} else {
				return array();
			}
			return array_values( array_intersect_key( (array) $map, array_flip( $have ) ) );
		}
		if ( self::wpml_active() ) {
			$out = array();
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 1 ) ) as $lang ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API filter.
				if ( is_array( $lang ) && empty( $lang['missing'] ) && ! empty( $lang['default_locale'] ) ) {
					$out[] = (string) $lang['default_locale'];
				}
			}
			return $out;
		}
		return array();
	}
}
