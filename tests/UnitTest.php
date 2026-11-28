<?php
/**
 * Unit tests for the WordPress-independent parts of the plugin.
 *
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\AiVisibility\AiVisibilityModule;
use Featherweight\SEO\Modules\AiVisibility\Crawlers;
use Featherweight\SEO\Modules\AiVisibility\LlmsTxt;
use Featherweight\SEO\Modules\Meta\MetaModule;
use Featherweight\SEO\Modules\Schema\GraphBuilder;
use Featherweight\SEO\Modules\Sitemap\SitemapModule;
use Featherweight\SEO\Options;
use Featherweight\SEO\Support\Template;

test( 'Template renders variables and separator', function () {
	$vars = array( 'title' => 'Hello', 'sitename' => 'Site', 'sep' => '–' );
	T::eq( 'Hello – Site', Template::render( '%title% %sep% %sitename%', $vars ) );
} );

test( 'Template drops dangling and doubled separators', function () {
	$vars = array( 'title' => 'Hello', 'sitename' => 'Site', 'tagline' => '', 'page' => '', 'sep' => '|' );
	T::eq( 'Site', Template::render( '%sitename% %sep% %tagline%', $vars ), 'trailing' );
	T::eq( 'Hello | Site', Template::render( '%title% %sep% %page% %sep% %sitename%', $vars ), 'middle' );
	T::eq( 'Site', Template::render( '%sep% %sitename%', $vars ), 'leading' );
	$vars['page'] = 'Page 2';
	T::eq( 'Hello | Page 2 | Site', Template::render( '%title% %sep% %page% %sep% %sitename%', $vars ), 'with page' );
} );

test( 'Template removes unknown placeholders and keeps literal text', function () {
	T::eq( 'Buy now – Shop', Template::render( 'Buy now %nope% %sep% Shop', array( 'sep' => '–' ) ) );
	T::eq( '50% off', Template::render( '50% off', array( 'sep' => '-' ) ) );
} );

test( 'Template excerpt cuts on word boundary', function () {
	T::eq( 'short text', Template::excerpt( "  short \n text " ) );
	$long = str_repeat( 'слово ', 50 );
	$cut  = Template::excerpt( $long, 30 );
	T::true( mb_strlen( $cut ) <= 31, 'length' );
	T::true( '…' === mb_substr( $cut, -1 ), 'ellipsis' );
	T::true( false === strpos( $cut, 'сло…' ), 'no broken word' );
} );

test( 'Options merge keeps defaults for missing and unknown keys', function () {
	$merged = Options::merge( Options::defaults(), array( 'separator' => '|', 'modules' => array( 'schema' => false ), 'bogus' => 1 ) );
	T::eq( '|', $merged['separator'] );
	T::eq( false, $merged['modules']['schema'] );
	T::eq( true, $merged['modules']['meta'], 'other modules stay on' );
	T::true( ! isset( $merged['bogus'] ), 'unknown key dropped' );
	$merged = Options::merge( Options::defaults(), array( 'ai_block' => array( 'GPTBot' ) ) );
	T::eq( array( 'GPTBot' ), $merged['ai_block'], 'lists replace, not merge' );
} );

test( 'Meta render prints tags and escapes values', function () {
	$html = MetaModule::render(
		array(
			'description' => 'A "quoted" <desc>',
			'canonical'   => 'https://example.com/post/',
			'og_type'     => 'article',
			'og_title'    => 'Post',
			'og_url'      => 'https://example.com/post/',
			'site_name'   => 'Example',
			'locale'      => 'en_US',
			'image'       => array( 'url' => 'https://example.com/a.jpg', 'width' => 1200, 'height' => 630, 'alt' => '' ),
			'published'   => '2026-01-01T00:00:00+00:00',
			'modified'    => '',
			'twitter_site' => '@example',
		)
	);
	T::true( false !== strpos( $html, '<meta name="description" content="A &quot;quoted&quot; &lt;desc&gt;" />' ), 'description escaped' );
	T::true( false !== strpos( $html, '<link rel="canonical" href="https://example.com/post/" />' ), 'canonical' );
	T::true( false !== strpos( $html, 'og:image:width" content="1200"' ), 'image width' );
	T::true( false !== strpos( $html, 'twitter:card" content="summary_large_image"' ), 'large card' );
	T::true( false !== strpos( $html, 'twitter:site" content="@example"' ), 'no double @' );
	T::true( false === strpos( $html, 'article:modified_time' ), 'empty values skipped' );
	T::true( false === strpos( $html, 'og:image:alt' ), 'empty alt skipped' );
} );

test( 'Meta render without canonical or image', function () {
	$html = MetaModule::render( array( 'description' => '', 'canonical' => '', 'og_title' => 'X', 'image' => null ) );
	T::true( false === strpos( $html, 'canonical' ), 'no canonical' );
	T::true( false !== strpos( $html, 'twitter:card" content="summary"' ), 'small card' );
} );

function sample_schema_data(): array {
	return array(
		'home_url'         => 'https://example.com/',
		'site_name'        => 'Example',
		'site_description' => 'Tagline',
		'search_url'       => 'https://example.com/?s={search_term_string}',
		'language'         => 'en-US',
		'knowledge'        => array( 'type' => 'Organization', 'name' => 'Example Inc', 'logo' => 'https://example.com/logo.png' ),
		'page'             => array(
			'url'         => 'https://example.com/post/',
			'title'       => 'Post – Example',
			'description' => 'Desc',
			'type'        => 'WebPage',
			'published'   => '2026-01-01T00:00:00+00:00',
			'modified'    => '2026-01-02T00:00:00+00:00',
			'image'       => array( 'url' => 'https://example.com/a.jpg', 'width' => 1200, 'height' => 630, 'alt' => 'Alt' ),
		),
		'breadcrumbs'      => array(
			array( 'name' => 'Home', 'url' => 'https://example.com/' ),
			array( 'name' => 'News', 'url' => 'https://example.com/news/' ),
			array( 'name' => 'Post', 'url' => 'https://example.com/post/' ),
		),
		'article'          => array( 'type' => 'BlogPosting', 'headline' => 'Post', 'author_name' => 'Ann', 'author_url' => 'https://example.com/author/ann/' ),
	);
}

function nodes_by_type( array $graph ): array {
	$out = array();
	foreach ( $graph['@graph'] as $node ) {
		$out[ $node['@type'] ] = $node;
	}
	return $out;
}

test( 'Schema graph links nodes by @id', function () {
	$graph = GraphBuilder::build( sample_schema_data() );
	$n     = nodes_by_type( $graph );
	T::eq( 'https://schema.org', $graph['@context'] );
	T::eq( array( 'Organization', 'WebSite', 'WebPage', 'ImageObject', 'BreadcrumbList', 'BlogPosting' ), array_keys( $n ) );
	T::eq( 'https://example.com/#organization', $n['WebSite']['publisher']['@id'] );
	T::eq( 'https://example.com/#website', $n['WebPage']['isPartOf']['@id'] );
	T::eq( 'https://example.com/post/#breadcrumb', $n['WebPage']['breadcrumb']['@id'] );
	T::eq( 'https://example.com/post/#primaryimage', $n['BlogPosting']['image']['@id'] );
	T::eq( 'https://example.com/post/#webpage', $n['BlogPosting']['mainEntityOfPage']['@id'] );
	T::eq( 'Ann', $n['BlogPosting']['author']['name'] );
	T::eq( 'https://example.com/logo.png', $n['Organization']['logo']['url'] );
	T::eq( 'required name=search_term_string', $n['WebSite']['potentialAction']['query-input'] );
} );

test( 'Schema breadcrumbs: positions, last item without URL', function () {
	$n     = nodes_by_type( GraphBuilder::build( sample_schema_data() ) );
	$items = $n['BreadcrumbList']['itemListElement'];
	T::eq( array( 1, 2, 3 ), array_column( $items, 'position' ) );
	T::eq( 'https://example.com/news/', $items[1]['item'] );
	T::true( ! isset( $items[2]['item'] ), 'last item has no URL' );
} );

test( 'Schema for a person, no article, single crumb', function () {
	$d                      = sample_schema_data();
	$d['knowledge']['type'] = 'Person';
	$d['article']           = null;
	$d['breadcrumbs']       = array( array( 'name' => 'Home', 'url' => 'https://example.com/' ) );
	$n                      = nodes_by_type( GraphBuilder::build( $d ) );
	T::true( isset( $n['Person'] ), 'person node' );
	T::eq( 'https://example.com/#person', $n['WebSite']['publisher']['@id'] );
	T::true( isset( $n['Person']['image'] ) && ! isset( $n['Person']['logo'] ), 'person uses image' );
	T::true( ! isset( $n['BreadcrumbList'] ), 'no breadcrumb for one item' );
	T::true( ! isset( $n['BlogPosting'] ), 'no article' );
} );

test( 'Schema JSON is safe inside a script tag', function () {
	$d                  = sample_schema_data();
	$d['page']['title'] = 'Evil </script><script>alert(1)</script> & "x"';
	$json               = GraphBuilder::encode( GraphBuilder::build( $d ) );
	T::true( false === strpos( $json, '</script' ), 'no closing tag' );
	T::true( false === stripos( $json, '<script' ), 'no opening tag' );
	T::true( false !== strpos( $json, 'https://example.com/post/' ), 'slashes unescaped' );
	T::true( null !== json_decode( $json, true ), 'valid JSON' );
	T::eq( $d['page']['title'], json_decode( $json, true )['@graph'][2]['name'], 'round trip' );
} );

test( 'Sitemap lastmod format', function () {
	T::eq( '2026-03-04T05:06:07Z', SitemapModule::lastmod( '2026-03-04 05:06:07', '2026-01-01 00:00:00' ) );
	T::eq( '2026-01-01T00:00:00Z', SitemapModule::lastmod( '0000-00-00 00:00:00', '2026-01-01 00:00:00' ), 'fallback to date' );
	T::eq( '', SitemapModule::lastmod( '', '' ), 'no dates' );
} );

test( 'AI crawler robots rules', function () {
	T::eq( '', Crawlers::robots_rules( array() ), 'nothing blocked' );
	T::eq( '', Crawlers::robots_rules( array( 'NotARealBot' ) ), 'unknown ignored' );
	T::eq( "# Featherweight SEO: AI crawlers\nUser-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n", Crawlers::robots_rules( array( 'CCBot', 'GPTBot' ) ) );
} );

test( 'llms.txt request detection', function () {
	T::true( AiVisibilityModule::is_llms_request( '/llms.txt', 'https://example.com/' ), 'root' );
	T::true( AiVisibilityModule::is_llms_request( '/llms.txt?x=1', 'https://example.com' ), 'query string' );
	T::true( AiVisibilityModule::is_llms_request( '/blog/llms.txt', 'https://example.com/blog/' ), 'subdirectory' );
	T::true( ! AiVisibilityModule::is_llms_request( '/llms.txt', 'https://example.com/blog/' ), 'outside subdirectory' );
	T::true( ! AiVisibilityModule::is_llms_request( '/foo/llms.txt', 'https://example.com/' ), 'nested path' );
	T::true( ! AiVisibilityModule::is_llms_request( '/llms.txt.bak', 'https://example.com/' ), 'other file' );
} );

test( 'llms.txt builder', function () {
	$txt = LlmsTxt::build(
		'Example',
		'Tagline',
		'',
		array(
			'Pages' => array(
				array( 'title' => 'About [us]', 'url' => 'https://example.com/about/', 'description' => 'Who we are' ),
				array( 'title' => '', 'url' => 'https://example.com/x/' ),
				array( 'title' => 'No URL', 'url' => '' ),
			),
			'Empty' => array(),
		)
	);
	$expected = "# Example\n\n> Tagline\n\n## Pages\n\n- [About (us)](https://example.com/about/): Who we are\n- [https://example.com/x/](https://example.com/x/)\n";
	T::eq( $expected, $txt );
} );
