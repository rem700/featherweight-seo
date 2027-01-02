<?php
/**
 * Builds a single connected Schema.org graph from plain data.
 *
 * No WordPress calls here: SchemaModule gathers the data, this class only
 * shapes it, which keeps it fast and unit-testable.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Schema;

defined( 'ABSPATH' ) || exit;

final class GraphBuilder {

	/**
	 * @param array<string,mixed> $d See SchemaModule::collect() for the shape.
	 * @return array<string,mixed>
	 */
	public static function build( array $d ): array {
		$home     = (string) ( $d['home_url'] ?? '' );
		$site_id  = $home . '#website';
		$graph    = array();
		$language = (string) ( $d['language'] ?? '' );

		$knowledge    = isset( $d['knowledge'] ) && is_array( $d['knowledge'] ) ? $d['knowledge'] : array();
		$publisher_id = '';
		if ( ! empty( $knowledge['name'] ) ) {
			$is_person    = 'Person' === ( $knowledge['type'] ?? '' );
			$publisher_id = $home . ( $is_person ? '#person' : '#organization' );
			$node         = array(
				'@type' => $is_person ? 'Person' : 'Organization',
				'@id'   => $publisher_id,
				'name'  => (string) $knowledge['name'],
				'url'   => $home,
			);
			if ( ! empty( $knowledge['logo'] ) ) {
				$node[ $is_person ? 'image' : 'logo' ] = array(
					'@type' => 'ImageObject',
					'@id'   => $home . '#logo',
					'url'   => (string) $knowledge['logo'],
				);
			}
			if ( ! empty( $knowledge['same'] ) ) {
				$node['sameAs'] = array_values( (array) $knowledge['same'] );
			}
			if ( 'LocalBusiness' === ( $knowledge['type'] ?? '' ) ) {
				$node = LocalBusiness::apply( $node, isset( $d['local'] ) && is_array( $d['local'] ) ? $d['local'] : array() );
			}
			$graph[] = $node;
		}

		$website = array(
			'@type' => 'WebSite',
			'@id'   => $site_id,
			'url'   => $home,
			'name'  => (string) ( $d['site_name'] ?? '' ),
		);
		if ( ! empty( $d['site_description'] ) ) {
			$website['description'] = (string) $d['site_description'];
		}
		if ( '' !== $publisher_id ) {
			$website['publisher'] = array( '@id' => $publisher_id );
		}
		if ( ! empty( $d['search_url'] ) ) {
			$website['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => (string) $d['search_url'],
				),
				'query-input' => 'required name=search_term_string',
			);
		}
		if ( '' !== $language ) {
			$website['inLanguage'] = $language;
		}
		$graph[] = $website;

		$page = isset( $d['page'] ) && is_array( $d['page'] ) ? $d['page'] : null;
		if ( $page && ! empty( $page['url'] ) ) {
			$page_url = (string) $page['url'];
			$page_id  = $page_url . '#webpage';
			$webpage  = array(
				'@type'    => (string) ( $page['type'] ?? 'WebPage' ),
				'@id'      => $page_id,
				'url'      => $page_url,
				'name'     => (string) ( $page['title'] ?? '' ),
				'isPartOf' => array( '@id' => $site_id ),
			);
			if ( ! empty( $page['description'] ) ) {
				$webpage['description'] = (string) $page['description'];
			}
			if ( ! empty( $page['published'] ) ) {
				$webpage['datePublished'] = (string) $page['published'];
			}
			if ( ! empty( $page['modified'] ) ) {
				$webpage['dateModified'] = (string) $page['modified'];
			}
			if ( '' !== $language ) {
				$webpage['inLanguage'] = $language;
			}

			$image_node = null;
			if ( ! empty( $page['image']['url'] ) ) {
				$image_node = array(
					'@type' => 'ImageObject',
					'@id'   => $page_url . '#primaryimage',
					'url'   => (string) $page['image']['url'],
				);
				if ( ! empty( $page['image']['width'] ) && ! empty( $page['image']['height'] ) ) {
					$image_node['width']  = (int) $page['image']['width'];
					$image_node['height'] = (int) $page['image']['height'];
				}
				if ( ! empty( $page['image']['alt'] ) ) {
					$image_node['caption'] = (string) $page['image']['alt'];
				}
				$webpage['primaryImageOfPage'] = array( '@id' => $image_node['@id'] );
			}

			$crumbs          = isset( $d['breadcrumbs'] ) && is_array( $d['breadcrumbs'] ) ? $d['breadcrumbs'] : array();
			$breadcrumb_node = self::breadcrumb_list( $crumbs, $page_url );
			if ( $breadcrumb_node ) {
				$webpage['breadcrumb'] = array( '@id' => $breadcrumb_node['@id'] );
			}

			$graph[] = $webpage;
			if ( $image_node ) {
				$graph[] = $image_node;
			}
			if ( $breadcrumb_node ) {
				$graph[] = $breadcrumb_node;
			}

			$article = isset( $d['article'] ) && is_array( $d['article'] ) ? $d['article'] : null;
			if ( $article ) {
				$node = array(
					'@type'            => (string) ( $article['type'] ?? 'Article' ),
					'@id'              => $page_url . '#article',
					'isPartOf'         => array( '@id' => $page_id ),
					'mainEntityOfPage' => array( '@id' => $page_id ),
					'headline'         => self::headline( (string) ( $article['headline'] ?? '' ) ),
				);
				if ( ! empty( $article['author_name'] ) ) {
					$author = array(
						'@type' => 'Person',
						'name'  => (string) $article['author_name'],
					);
					if ( ! empty( $article['author_url'] ) ) {
						$author['url'] = (string) $article['author_url'];
					}
					$node['author'] = $author;
				}
				if ( ! empty( $page['published'] ) ) {
					$node['datePublished'] = (string) $page['published'];
				}
				if ( ! empty( $page['modified'] ) ) {
					$node['dateModified'] = (string) $page['modified'];
				}
				if ( $image_node ) {
					$node['image'] = array( '@id' => $image_node['@id'] );
				}
				if ( '' !== $publisher_id ) {
					$node['publisher'] = array( '@id' => $publisher_id );
				}
				if ( '' !== $language ) {
					$node['inLanguage'] = $language;
				}
				$graph[] = $node;
			}
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * BreadcrumbList node, or an empty array when the trail has only one step.
	 *
	 * @param array<mixed> $crumbs Steps with name and url, from the home page to the current page.
	 * @return array<string,mixed>
	 */
	public static function breadcrumb_list( array $crumbs, string $page_url ): array {
		$crumbs = array_values(
			array_filter(
				$crumbs,
				static function ( $c ): bool {
					return is_array( $c ) && '' !== (string) ( $c['name'] ?? '' );
				}
			)
		);
		$last   = count( $crumbs ) - 1;
		if ( $last < 1 ) {
			return array();
		}
		$items = array();
		foreach ( $crumbs as $i => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => (string) $crumb['name'],
			);
			// The last item is the current page; Google allows omitting its URL.
			if ( $i !== $last && ! empty( $crumb['url'] ) ) {
				$item['item'] = (string) $crumb['url'];
			}
			$items[] = $item;
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $page_url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}

	/**
	 * Google recommends headlines of at most 110 characters.
	 */
	private static function headline( string $text ): string {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 110 ) {
			return rtrim( mb_substr( $text, 0, 109 ) ) . '…';
		}
		return $text;
	}

	/**
	 * Encode for a <script type="application/ld+json"> block.
	 * JSON_HEX_TAG keeps "</script>" inside values from closing the block.
	 *
	 * @param array<string,mixed> $graph
	 */
	public static function encode( array $graph ): string {
		$json = wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		return false === $json ? '' : $json;
	}
}
