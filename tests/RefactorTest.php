<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Container;
use Featherweight\SEO\Modules\AiVisibility\LlmsTxt;
use Featherweight\SEO\Modules\Schema\GraphBuilder;
use Featherweight\SEO\Modules\Schema\LocalBusiness;
use Featherweight\SEO\Support\Text;

test( 'Text::plain decodes entities, even when escaped twice', function () {
	T::eq( 'Bloom & Petal', Text::plain( 'Bloom &amp; Petal' ) );
	T::eq( 'Bloom & Petal', Text::plain( 'Bloom &amp;amp;amp; Petal' ), 'triple escaped' );
	T::eq( 'It’s here', Text::plain( 'It&#8217;s <b>here</b>' ) );
	T::eq( 'a b', Text::plain( "a <script>x()</script>\n b" ) );
	T::eq( '', Text::plain( null ) );
} );

test( 'llms.txt gets a decoded site name', function () {
	$txt = LlmsTxt::build( Text::plain( 'Bloom &amp; Petal' ), '', '', array() );
	T::eq( "# Bloom & Petal\n", $txt );
} );

test( 'Opening hours parser', function () {
	$h = LocalBusiness::parse_hours( "Mo-Fr 09:00-18:00\nSa 10:00 – 16:00\nSu closed\nnonsense\nMo,We 8:00-12:30\nSa-Mo 07:00-09:00" );
	T::eq( 4, count( $h ) );
	T::eq( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ), $h[0]['dayOfWeek'] );
	T::eq( '09:00', $h[0]['opens'] );
	T::eq( '18:00', $h[0]['closes'] );
	T::eq( array( 'Saturday' ), $h[1]['dayOfWeek'] );
	T::eq( array( 'Monday', 'Wednesday' ), $h[2]['dayOfWeek'] );
	T::eq( '08:00', $h[2]['opens'] );
	T::eq( array( 'Saturday', 'Sunday', 'Monday' ), $h[3]['dayOfWeek'], 'range across the week end' );
	T::eq( 7, count( LocalBusiness::parse_hours( 'Mo-Su 00:00-23:59' )[0]['dayOfWeek'] ), 'whole week' );
} );

test( 'LocalBusiness node in the schema graph', function () {
	$graph = GraphBuilder::build(
		array(
			'home_url'  => 'https://example.com/',
			'site_name' => 'Bloom & Petal',
			'knowledge' => array( 'type' => 'LocalBusiness', 'name' => 'Bloom & Petal', 'logo' => 'https://example.com/logo.png' ),
			'local'     => array(
				'subtype' => 'Florist',
				'street'  => '1 Rose St',
				'city'    => 'Kyiv',
				'country' => 'ua',
				'phone'   => '+380 44 000 0000',
				'hours'   => 'Mo-Sa 09:00-19:00',
				'lat'     => '50.45',
				'lng'     => '30.52',
			),
		)
	);
	$node = $graph['@graph'][0];
	T::eq( 'Florist', $node['@type'] );
	T::eq( 'https://example.com/#organization', $node['@id'] );
	T::eq( 'https://example.com/#organization', $graph['@graph'][1]['publisher']['@id'], 'website publisher' );
	T::eq( array( '@type' => 'PostalAddress', 'streetAddress' => '1 Rose St', 'addressLocality' => 'Kyiv', 'addressCountry' => 'UA' ), $node['address'] );
	T::eq( '+380 44 000 0000', $node['telephone'] );
	T::eq( 50.45, $node['geo']['latitude'] );
	T::eq( 6, count( $node['openingHoursSpecification'][0]['dayOfWeek'] ) );
	T::eq( 'https://example.com/#logo', $node['image']['@id'], 'logo reused as image' );
	T::eq( 'LocalBusiness', LocalBusiness::subtype( 'NotAType' ), 'unknown subtype falls back' );
} );

test( 'Container builds services lazily and shares them', function () {
	$c     = new Container();
	$built = 0;
	$c->set(
		'svc',
		function () use ( &$built ) {
			$built++;
			return new stdClass();
		}
	);
	T::eq( 0, $built, 'lazy' );
	T::true( $c->get( 'svc' ) === $c->get( 'svc' ), 'shared' );
	T::eq( 1, $built );
	$c->forget( 'svc' );
	$c->get( 'svc' );
	T::eq( 2, $built, 'forget rebuilds' );
	T::true( ! $c->has( 'nope' ) );
	$threw = false;
	try {
		$c->get( 'nope' );
	} catch ( OutOfBoundsException $e ) {
		$threw = true;
	}
	T::true( $threw, 'unknown service throws' );
} );

test( 'Every module and service can be built by the container, without loading the others', function () {
	$services = require FWSEO_DIR . 'src/services.php';
	$manifest = require FWSEO_DIR . 'src/modules.php';
	foreach ( $manifest as $id => $class ) {
		T::true( isset( $services[ $class ] ), "module $id has a service definition" );
	}
	$GLOBALS['wpdb'] = new wpdb();
	$c               = new Container( $services );
	foreach ( array_keys( $services ) as $id ) {
		if ( \Featherweight\SEO\Support\Context::class !== $id ) { // Needs the main query.
			T::true( $c->get( $id ) instanceof $id, $id );
		}
	}
	unset( $GLOBALS['wpdb'] );
} );

test( 'The REST schema covers every SEO field', function () {
	$schema = \Featherweight\SEO\Fields::rest_schema();
	T::eq( array_keys( \Featherweight\SEO\Fields::defaults() ), array_keys( $schema['properties'] ) );
	T::eq( 'boolean', $schema['properties']['noindex']['type'] );
	T::eq( 'string', $schema['properties']['title']['type'] );
} );
