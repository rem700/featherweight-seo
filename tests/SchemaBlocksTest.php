<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\SchemaBlocks\Nodes;

test( 'FAQ blocks share one FAQPage and skip unfinished questions', function () {
	$nodes = Nodes::build(
		array(
			array( 'type' => 'FAQ', 'items' => array( array( 'title' => 'Why?', 'text' => 'Because <strong>it</strong><br>works' ), array( 'title' => 'Empty', 'text' => '' ) ) ),
			array( 'type' => 'FAQ', 'items' => array( array( 'title' => 'How?', 'text' => 'So' ) ) ),
		),
		'https://e.com/p/',
		new DateTimeZone( 'UTC' )
	);
	T::eq( 1, count( $nodes ) );
	T::eq( array( 'Why?', 'How?' ), array_column( $nodes[0]['mainEntity'], 'name' ) );
	T::eq( 'Because it works', $nodes[0]['mainEntity'][0]['acceptedAnswer']['text'] );
} );

test( 'Event node needs a name, a date and a place', function () {
	$tz     = new DateTimeZone( 'Europe/Budapest' );
	$fields = array( 'name' => 'Run', 'startDate' => '2027-07-01T18:00', 'location' => 'Park', 'price' => '0', 'currency' => 'huf', 'url' => 'javascript:alert(1)', 'status' => 'nonsense' );
	$node   = Nodes::build( array( array( 'type' => 'Event', 'fields' => $fields ) ), 'https://e.com/', $tz )[0];
	T::eq( '2027-07-01T18:00:00+02:00', $node['startDate'] );
	T::eq( 'https://schema.org/EventScheduled', $node['eventStatus'] );
	T::eq( 'https://schema.org/OfflineEventAttendanceMode', $node['eventAttendanceMode'] );
	T::eq( array( '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'HUF', 'availability' => 'https://schema.org/InStock' ), $node['offers'] );
	unset( $fields['location'] );
	T::eq( array(), Nodes::build( array( array( 'type' => 'Event', 'fields' => $fields ) ), '', $tz ), 'no place' );
	$fields['onlineUrl'] = 'https://meet.example/1';
	T::eq( 'VirtualLocation', Nodes::build( array( array( 'type' => 'Event', 'fields' => $fields ) ), '', $tz )[0]['location']['@type'] );
} );

test( 'How-to, person, organization and article type', function () {
	$tz    = new DateTimeZone( 'UTC' );
	$nodes = Nodes::build(
		array(
			array( 'type' => 'HowTo', 'fields' => array( 'name' => 'Plant', 'minutes' => '15' ), 'items' => array( array( 'title' => 'Dig', 'text' => '' ), array( 'title' => 'Water', 'text' => 'Well' ) ) ),
			array( 'type' => 'HowTo', 'fields' => array( 'name' => 'No steps' ) ),
			array( 'type' => 'Person', 'fields' => array( 'name' => 'Ann', 'sameAs' => "https://a.com/x\nnot a url\nhttps://b.com/y" ) ),
			array( 'type' => 'Organization', 'fields' => array( 'name' => 'Org', 'image' => 'https://a.com/l.png' ) ),
		),
		'https://e.com/',
		$tz
	);
	T::eq( array( 'HowTo', 'Person', 'Organization' ), array_column( $nodes, '@type' ) );
	T::eq( 'PT15M', $nodes[0]['totalTime'] );
	T::eq( array( array( '@type' => 'HowToStep', 'text' => 'Dig' ), array( '@type' => 'HowToStep', 'name' => 'Water', 'text' => 'Well' ) ), $nodes[0]['step'] );
	T::eq( array( 'https://a.com/x', 'https://b.com/y' ), $nodes[1]['sameAs'] );
	T::eq( 'https://a.com/l.png', $nodes[2]['logo'] );
	T::eq( 'NewsArticle', Nodes::article_type( array( array( 'type' => 'Article', 'fields' => array( 'articleType' => 'NewsArticle' ) ) ) ) );
	T::eq( 'Article', Nodes::article_type( array( array( 'type' => 'Article' ) ) ) );
	T::eq( '', Nodes::article_type( array( array( 'type' => 'FAQ' ) ) ) );
} );
