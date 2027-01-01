<?php
/**
 * Turns the attributes of SEO Schema blocks into Schema.org nodes.
 * Pure functions, unit-tested.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SchemaBlocks;

use Featherweight\SEO\Support\Text;

defined( 'ABSPATH' ) || exit;

final class Nodes {

	public const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );

	private const EVENT_STATUS = array( 'EventScheduled', 'EventPostponed', 'EventCancelled', 'EventRescheduled', 'EventMovedOnline' );

	/**
	 * Build nodes for all blocks of a page. Blocks with required values
	 * missing are left out, because incomplete markup is an error for
	 * search engines. All FAQ blocks share one FAQPage node.
	 *
	 * @param array<int,array<string,mixed>> $blocks   Block attributes: type, fields, items.
	 * @param \DateTimeZone                  $timezone Time zone of event dates.
	 * @return array<int,array<string,mixed>>
	 */
	public static function build( array $blocks, string $page_url, \DateTimeZone $timezone ): array {
		$nodes     = array();
		$questions = array();
		foreach ( $blocks as $i => $block ) {
			$fields = self::fields( $block );
			$items  = self::items( $block );
			$id     = $page_url . '#schema-' . ( $i + 1 );
			switch ( $block['type'] ?? '' ) {
				case 'FAQ':
					foreach ( $items as $item ) {
						if ( '' !== $item['title'] && '' !== $item['text'] ) {
							$questions[] = array(
								'@type'          => 'Question',
								'name'           => $item['title'],
								'acceptedAnswer' => array(
									'@type' => 'Answer',
									'text'  => $item['text'],
								),
							);
						}
					}
					break;
				case 'HowTo':
					$nodes[] = self::how_to( $fields, $items, $id );
					break;
				case 'Event':
					$nodes[] = self::event( $fields, $id, $timezone );
					break;
				case 'Person':
					$nodes[] = self::person( $fields, $id );
					break;
				case 'Organization':
					$nodes[] = self::organization( $fields, $id );
					break;
			}
		}
		if ( $questions ) {
			$nodes[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $page_url . '#faq',
				'isPartOf'   => array( '@id' => $page_url . '#webpage' ),
				'mainEntity' => $questions,
			);
		}
		return array_values( array_filter( $nodes ) );
	}

	/**
	 * Article type chosen in an Article block, or '' when there is none.
	 *
	 * @param array<int,array<string,mixed>> $blocks
	 */
	public static function article_type( array $blocks ): string {
		foreach ( $blocks as $block ) {
			if ( 'Article' === ( $block['type'] ?? '' ) ) {
				$type = self::fields( $block )['articleType'] ?? '';
				return in_array( $type, self::ARTICLE_TYPES, true ) ? $type : 'Article';
			}
		}
		return '';
	}

	/**
	 * @param array<string,string>                        $f
	 * @param array<int,array{title:string,text:string}> $items
	 * @return array<string,mixed>
	 */
	private static function how_to( array $f, array $items, string $id ): array {
		$steps = array();
		foreach ( $items as $item ) {
			if ( '' === $item['title'] . $item['text'] ) {
				continue;
			}
			$steps[] = self::compact(
				array(
					'@type' => 'HowToStep',
					'name'  => '' !== $item['text'] ? $item['title'] : '',
					'text'  => '' !== $item['text'] ? $item['text'] : $item['title'],
				)
			);
		}
		if ( empty( $f['name'] ) || ! $steps ) {
			return array();
		}
		$minutes = (int) ( $f['minutes'] ?? 0 );
		return self::compact(
			array(
				'@type'       => 'HowTo',
				'@id'         => $id,
				'name'        => $f['name'],
				'description' => $f['description'] ?? '',
				'totalTime'   => $minutes > 0 ? 'PT' . $minutes . 'M' : '',
				'step'        => $steps,
			)
		);
	}

	/**
	 * @param array<string,string> $f
	 * @return array<string,mixed>
	 */
	private static function event( array $f, string $id, \DateTimeZone $timezone ): array {
		$start = self::date( $f['startDate'] ?? '', $timezone );
		$url   = self::url( $f['onlineUrl'] ?? '' );
		$place = array();
		if ( ! empty( $f['location'] ) || ! empty( $f['address'] ) ) {
			$place = self::compact(
				array(
					'@type'   => 'Place',
					'name'    => $f['location'] ?? '',
					'address' => $f['address'] ?? '',
				)
			);
		}
		$virtual = '' === $url ? array() : array(
			'@type' => 'VirtualLocation',
			'url'   => $url,
		);
		if ( empty( $f['name'] ) || '' === $start || ( ! $place && ! $virtual ) ) {
			return array();
		}
		$mode   = $place ? ( $virtual ? 'Mixed' : 'Offline' ) : 'Online';
		$status = $f['status'] ?? '';
		$offer  = array();
		if ( isset( $f['price'] ) && is_numeric( $f['price'] ) && ! empty( $f['currency'] ) ) {
			$offer = self::compact(
				array(
					'@type'         => 'Offer',
					'price'         => $f['price'],
					'priceCurrency' => strtoupper( $f['currency'] ),
					'url'           => self::url( $f['url'] ?? '' ),
					'availability'  => 'https://schema.org/InStock',
				)
			);
		}
		return self::compact(
			array(
				'@type'               => 'Event',
				'@id'                 => $id,
				'name'                => $f['name'],
				'startDate'           => $start,
				'endDate'             => self::date( $f['endDate'] ?? '', $timezone ),
				'eventStatus'         => 'https://schema.org/' . ( in_array( $status, self::EVENT_STATUS, true ) ? $status : 'EventScheduled' ),
				'eventAttendanceMode' => 'https://schema.org/' . $mode . 'EventAttendanceMode',
				'location'            => $place && $virtual ? array( $place, $virtual ) : ( $place ? $place : $virtual ),
				'description'         => $f['description'] ?? '',
				'image'               => self::url( $f['image'] ?? '' ),
				'organizer'           => empty( $f['organizer'] ) ? array() : array(
					'@type' => 'Organization',
					'name'  => $f['organizer'],
				),
				'offers'              => $offer,
			)
		);
	}

	/**
	 * @param array<string,string> $f
	 * @return array<string,mixed>
	 */
	private static function person( array $f, string $id ): array {
		if ( empty( $f['name'] ) ) {
			return array();
		}
		return self::compact(
			array(
				'@type'       => 'Person',
				'@id'         => $id,
				'name'        => $f['name'],
				'jobTitle'    => $f['jobTitle'] ?? '',
				'description' => $f['description'] ?? '',
				'image'       => self::url( $f['image'] ?? '' ),
				'url'         => self::url( $f['url'] ?? '' ),
				'sameAs'      => self::urls( $f['sameAs'] ?? '' ),
			)
		);
	}

	/**
	 * @param array<string,string> $f
	 * @return array<string,mixed>
	 */
	private static function organization( array $f, string $id ): array {
		if ( empty( $f['name'] ) ) {
			return array();
		}
		return self::compact(
			array(
				'@type'       => 'Organization',
				'@id'         => $id,
				'name'        => $f['name'],
				'description' => $f['description'] ?? '',
				'logo'        => self::url( $f['image'] ?? '' ),
				'url'         => self::url( $f['url'] ?? '' ),
				'telephone'   => $f['phone'] ?? '',
				'email'       => $f['email'] ?? '',
				'address'     => $f['address'] ?? '',
				'sameAs'      => self::urls( $f['sameAs'] ?? '' ),
			)
		);
	}

	/**
	 * Plain-text field values. Line breaks are kept because "sameAs" lists one URL per line.
	 *
	 * @param array<string,mixed> $block
	 * @return array<string,string>
	 */
	private static function fields( array $block ): array {
		$out = array();
		foreach ( is_array( $block['fields'] ?? null ) ? $block['fields'] : array() as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ (string) $key ] = 'sameAs' === $key ? trim( (string) $value ) : Text::plain( (string) $value );
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $block
	 * @return array<int,array{title:string,text:string}>
	 */
	private static function items( array $block ): array {
		$out = array();
		foreach ( is_array( $block['items'] ?? null ) ? $block['items'] : array() as $item ) {
			if ( is_array( $item ) ) {
				$out[] = array(
					'title' => Text::plain( $item['title'] ?? '' ),
					'text'  => Text::plain( str_replace( '<br>', ' ', is_string( $item['text'] ?? null ) ? $item['text'] : '' ) ),
				);
			}
		}
		return $out;
	}

	/** "2027-05-01T18:00" in the site time zone → ISO 8601 with offset; a date without time stays a date. */
	private static function date( string $value, \DateTimeZone $timezone ): string {
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value;
		}
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value ) ) {
			return '';
		}
		$date = date_create_immutable( substr( $value, 0, 16 ), $timezone );
		return $date ? $date->format( 'c' ) : '';
	}

	private static function url( string $value ): string {
		return 1 === preg_match( '#^https?://[^\s<>"]+$#i', $value ) ? $value : '';
	}

	/**
	 * @return string[]
	 */
	private static function urls( string $lines ): array {
		$parts = preg_split( '/\s+/', $lines );
		return array_values( array_filter( array_map( array( self::class, 'url' ), false === $parts ? array() : $parts ), static fn( string $u ): bool => '' !== $u ) );
	}

	/**
	 * @param array<string,mixed> $node
	 * @return array<string,mixed>
	 */
	private static function compact( array $node ): array {
		return array_filter( $node, static fn( $v ): bool => '' !== $v && array() !== $v );
	}
}
