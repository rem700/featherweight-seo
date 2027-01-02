<?php
/**
 * The SEO Framework. It keeps the Genesis meta keys for posts and one array per term.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

defined( 'ABSPATH' ) || exit;

final class SeoFramework extends MetaSource {

	private const TERM_META = 'autodescription-term-settings';

	/** Our post meta key => key in the term array. */
	private const TERM_KEYS = array(
		'_genesis_title'          => 'doctitle',
		'_genesis_description'    => 'description',
		'_genesis_canonical_uri'  => 'canonical',
		'_open_graph_title'       => 'og_title',
		'_open_graph_description' => 'og_description',
		'_social_image_url'       => 'social_image_url',
		'_genesis_noindex'        => 'noindex',
		'_genesis_nofollow'       => 'nofollow',
		'_tsf_title_no_blogname'  => 'title_no_blog_name',
		'redirect'                => 'redirect',
	);

	private const SEPARATORS = array(
		'hyphen' => '-',
		'pipe'   => '|',
	);

	public function id(): string {
		return 'tsf';
	}

	public function label(): string {
		return 'The SEO Framework';
	}

	public function folders(): array {
		return array( 'autodescription', 'the-seo-framework-extension-manager' );
	}

	protected function keys(): array {
		return array(
			'title'          => '_genesis_title',
			'description'    => '_genesis_description',
			'canonical'      => '_genesis_canonical_uri',
			'og_title'       => '_open_graph_title',
			'og_description' => '_open_graph_description',
			'og_image'       => '_social_image_url',
		);
	}

	protected function robots_keys(): array {
		return array( '_genesis_noindex', '_genesis_nofollow' );
	}

	protected function unsupported_keys(): array {
		return array( 'redirect of an existing page' => 'redirect' );
	}

	protected function stored_keys( string $type ): array {
		return 'term' === $type ? array( self::TERM_META ) : parent::stored_keys( $type );
	}

	protected function read( string $type, int $id, array $keys ): array {
		$keys[] = '_tsf_title_no_blogname';
		if ( 'term' !== $type ) {
			return parent::read( $type, $id, $keys );
		}
		$data = get_term_meta( $id, self::TERM_META, true );
		$data = is_array( $data ) ? $data : array();
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = $data[ self::TERM_KEYS[ $key ] ?? '' ] ?? '';
		}
		return $out;
	}

	protected function robots( array $meta ): array {
		// 1 is on, 0 is the default and -1 forces indexing.
		return array(
			'noindex'  => 1 === (int) $meta['_genesis_noindex'],
			'nofollow' => 1 === (int) $meta['_genesis_nofollow'],
		);
	}

	/** It adds the site name to custom titles unless told not to, so the stored title is only a part. */
	protected function finish( array $fields, array $meta ): array {
		if ( '' !== $fields['title'] && empty( $meta['_tsf_title_no_blogname'] ) ) {
			$fields['title'] = self::branded( $fields['title'], self::options() );
		}
		return $fields;
	}

	/** @return array<string,mixed> */
	private static function options(): array {
		return (array) get_option( 'autodescription-site-settings', array() );
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private static function branded( string $title, array $o ): string {
		if ( ! empty( $o['title_rem_additions'] ) ) {
			return $title;
		}
		return 'left' === ( $o['title_location'] ?? '' ) ? '%sitename% %sep% ' . $title : $title . ' %sep% %sitename%';
	}

	public function settings(): array {
		$o      = self::options();
		$values = self::map_settings( $o );
		if ( $values && empty( $o['title_rem_prefixes'] ) ) {
			// Automatic archive titles start with the kind of archive: "Category: Roses".
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
				$values['title_types'][ $taxonomy->name ] = self::branded( $taxonomy->labels->singular_name . ': %title% %sep% %page%', $o );
			}
			/* translators: %s: author name. */
			$values['title_types']['author'] = self::branded( sprintf( __( 'Author: %s', 'calmora-seo' ), '%title%' ) . ' %sep% %page%', $o );
		}
		return $values;
	}

	/**
	 * @param array<string,mixed> $o The autodescription-site-settings option.
	 * @return array<string,mixed>
	 */
	public static function map_settings( array $o ): array {
		if ( ! $o ) {
			return array();
		}
		$text   = static fn ( string $key ): string => is_scalar( $o[ $key ] ?? '' ) ? trim( (string) ( $o[ $key ] ?? '' ) ) : '';
		$sep    = '' !== $text( 'title_separator' ) ? $text( 'title_separator' ) : 'hyphen';
		$values = Templates::separator( self::SEPARATORS[ $sep ] ?? '&' . $sep . ';' );

		$values['title_singular'] = self::branded( '%title%', $o );
		$values['title_archive']  = self::branded( '%title% %sep% %page%', $o );

		$home    = '' !== $text( 'homepage_title' ) ? $text( 'homepage_title' ) : '%sitename%';
		$tagline = '' !== $text( 'homepage_title_tagline' ) ? $text( 'homepage_title_tagline' ) : '%tagline%';

		$values['title_home'] = empty( $o['homepage_tagline'] ) ? $home : $home . ' %sep% ' . $tagline;
		foreach ( array(
			'homepage_description' => 'description_home',
			'social_image_fb_url'  => 'og_default_image',
			'twitter_site'         => 'twitter_site',
		) as $theirs => $ours ) {
			if ( '' !== $text( $theirs ) ) {
				$values[ $ours ] = $text( $theirs );
			}
		}

		$values['noindex_author'] = ! empty( $o['author_noindex'] );
		$values['noindex_date']   = ! empty( $o['date_noindex'] );
		$values['noindex_paged']  = ! empty( $o['paged_noindex'] );

		$values += LocalData::noindex_types( array_map( 'sanitize_key', array_keys( array_filter( (array) ( $o['noindex_post_types'] ?? array() ) ) + array_filter( (array) ( $o['noindex_taxonomies'] ?? array() ) ) ) ) );
		$values += SiteLinks::verification(
			array(
				'google'    => $text( 'google_verification' ),
				'bing'      => $text( 'bing_verification' ),
				'pinterest' => $text( 'pint_verification' ),
				'yandex'    => $text( 'yandex_verification' ),
				'baidu'     => $text( 'baidu_verification' ),
				'facebook'  => $text( 'facebook_verification' ),
			)
		);
		$values += SiteLinks::profiles( array_map( $text, array( 'knowledge_facebook', 'knowledge_twitter', 'knowledge_instagram', 'knowledge_youtube', 'knowledge_linkedin', 'knowledge_pinterest', 'knowledge_tiktok', 'knowledge_soundcloud', 'knowledge_tumblr' ) ) );
		return self::knowledge( $text( 'knowledge_type' ), $text( 'knowledge_name' ), $text( 'knowledge_logo_url' ), $values );
	}
}
