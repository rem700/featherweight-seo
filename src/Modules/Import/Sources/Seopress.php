<?php
/**
 * SEOPress.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import\Sources;

defined( 'ABSPATH' ) || exit;

final class Seopress extends MetaSource {

	public function id(): string {
		return 'seopress';
	}

	public function label(): string {
		return 'SEOPress';
	}

	protected function keys(): array {
		return array(
			'title'       => '_seopress_titles_title',
			'description' => '_seopress_titles_desc',
			'canonical'   => '_seopress_robots_canonical',
			'og_title'       => '_seopress_social_fb_title',
			'og_description' => '_seopress_social_fb_desc',
			'og_image'       => '_seopress_social_fb_img',
		);
	}

	protected function robots_keys(): array {
		return array( '_seopress_robots_index', '_seopress_robots_follow' );
	}

	protected function unsupported_keys(): array {
		return array(
			'focus keyword'    => '_seopress_analysis_target_kw',
		);
	}

	protected function robots( array $meta ): array {
		// SEOPress stores "yes" when noindex / nofollow is switched on.
		return array(
			'noindex'  => 'yes' === (string) $meta['_seopress_robots_index'],
			'nofollow' => 'yes' === (string) $meta['_seopress_robots_follow'],
		);
	}

	public function redirects(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'seopress_404',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_key'       => '_seopress_redirections_enabled', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$out = array();
		foreach ( $posts as $p ) {
			$out[] = array(
				'source' => (string) $p->post_title,
				'target' => (string) get_post_meta( $p->ID, '_seopress_redirections_value', true ),
				'code'   => (int) get_post_meta( $p->ID, '_seopress_redirections_type', true ),
				'regex'  => false,
			);
		}
		return $out;
	}
}
