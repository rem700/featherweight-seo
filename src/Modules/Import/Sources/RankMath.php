<?php
/**
 * Rank Math SEO.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

defined( 'ABSPATH' ) || exit;

final class RankMath extends MetaSource {

	public function id(): string {
		return 'rankmath';
	}

	public function label(): string {
		return 'Rank Math';
	}

	protected function keys(): array {
		return array(
			'title'       => 'rank_math_title',
			'description' => 'rank_math_description',
			'canonical'   => 'rank_math_canonical_url',
			'og_title'       => 'rank_math_facebook_title',
			'og_description' => 'rank_math_facebook_description',
			'og_image'       => 'rank_math_facebook_image',
		);
	}

	protected function robots_keys(): array {
		return array( 'rank_math_robots' );
	}

	protected function unsupported_keys(): array {
		return array(
			'focus keyword'    => 'rank_math_focus_keyword',
		);
	}

	protected function robots( array $meta ): array {
		$robots = $meta['rank_math_robots'];
		$robots = is_array( $robots ) ? array_map( 'strval', $robots ) : array();
		return array(
			'noindex'  => in_array( 'noindex', $robots, true ),
			'nofollow' => in_array( 'nofollow', $robots, true ),
		);
	}

	public function redirects(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$table} WHERE status = 'active'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $row ) {
			$sources = maybe_unserialize( $row['sources'] );
			foreach ( is_array( $sources ) ? $sources : array() as $src ) {
				if ( empty( $src['pattern'] ) ) {
					continue;
				}
				$out[] = array(
					'source' => (string) $src['pattern'],
					'target' => (string) $row['url_to'],
					'code'   => (int) $row['header_code'],
					'regex'  => 'exact' !== ( $src['comparison'] ?? 'exact' ),
				);
			}
		}
		return $out;
	}

	public function settings(): array {
		$titles = (array) get_option( 'rank-math-options-titles', array() );
		$values = array();
		if ( ! empty( $titles['twitter_author_names'] ) ) {
			$values['twitter_site'] = (string) $titles['twitter_author_names'];
		}
		if ( ! empty( $titles['open_graph_image'] ) ) {
			$values['og_default_image'] = (string) $titles['open_graph_image'];
		}
		$exclude = array();
		foreach ( (array) get_option( 'rank-math-options-sitemap', array() ) as $key => $value ) {
			if ( 'off' === $value && preg_match( '/^(?:pt|tax)_(.+)_sitemap$/', (string) $key, $m ) ) {
				$exclude[] = sanitize_key( $m[1] );
			}
		}
		if ( $exclude ) {
			$values['sitemap_exclude'] = $exclude;
		}
		return self::knowledge(
			(string) ( $titles['knowledgegraph_type'] ?? '' ),
			(string) ( $titles['knowledgegraph_name'] ?? '' ),
			(string) ( $titles['knowledgegraph_logo'] ?? '' ),
			$values
		);
	}
}
