<?php
/**
 * Moving from another SEO plugin: templates, variables and site-wide settings.
 *
 * @package Calmora\SEO
 */

use Calmora\SEO\Modules\Import\OldPlugin;
use Calmora\SEO\Modules\Import\Sources\Aioseo;
use Calmora\SEO\Modules\Import\Sources\RankMath;
use Calmora\SEO\Modules\Import\Sources\SeoFramework;
use Calmora\SEO\Modules\Import\Sources\Seopress;
use Calmora\SEO\Modules\Import\Sources\SiteLinks;
use Calmora\SEO\Modules\Import\Sources\SlimSeo;
use Calmora\SEO\Modules\Import\Sources\Yoast;
use Calmora\SEO\Modules\Import\Variables;

test( 'Variables with arguments, and those without a match', function () {
	T::eq( '%title% %currentyear%', Variables::convert( '%title% %customfield(price)% %currentyear%', 'rankmath' ) );
	T::eq( array( 'variable "customfield(price)"' ), Variables::dropped( '%title% %customfield(price)%', 'rankmath' ) );
	T::eq( 'Roses %sep% %primary_category%', Variables::convert( 'Roses %%cf_field-1%% %%sep%% %%category%%', 'yoast' ) );
	T::eq( 'We are #one in %sitename%', Variables::convert( 'We are #one in #site_title', 'aioseo' ), 'plain text with # stays' );
	T::eq( '%title%', Variables::convert( '#post_title #custom_field-price', 'aioseo' ) );
	T::eq( '%title% %sep% %sitename%', Variables::convert( '{{ post.title }} {{ sep }} {{site.title}}', 'slimseo' ) );
	T::eq( '50% off %title%', Variables::convert( '50% off %title%', 'rankmath' ) );
	foreach ( array_unique( Variables::MAP ) as $name ) {
		T::eq( 0, preg_match( '/^[a-f0-9]{2}/i', $name ), "sanitize_text_field() keeps %$name%" );
	}
} );

test( 'Yoast title templates and separator', function () {
	$got = Yoast::templates(
		array(
			'separator'            => 'sc-pipe',
			'title-home-wpseo'     => '%%sitename%% %%sep%% %%sitedesc%%',
			'title-author-wpseo'   => '%%name%%, Author at %%sitename%%',
			'title-404-wpseo'      => 'Oops',
			'social-title-post'    => 'ignored',
			'title-post'           => '%%title%% %%page%% %%sep%% %%sitename%%',
			'title-page'           => '%%title%%',
			'title-tax-category'   => '%%term_title%% Archives',
			'title-tax-post_tag'   => '%%term_title%% Archives',
			'title-ptarchive-book' => 'Books',
			'metadesc-post'        => '',
			'metadesc-page'        => 'About %%title%%',
		)
	);
	T::eq( '|', $got['separator'] );
	T::eq( array( '%sitename% %sep% %tagline%', '%title% %page% %sep% %sitename%', '%title% Archives', 'Oops' ), array( $got['title_home'], $got['title_singular'], $got['title_archive'], $got['title_404'] ) );
	T::eq( array( 'page' => '%title%', 'author' => '%author%, Author at %sitename%', 'archive:book' => 'Books' ), $got['title_types'] );
	T::eq( array( 'page' => 'About %title%' ), $got['description_types'] );
	T::eq( array(), Yoast::templates( array() ), 'nothing stored' );
} );

test( 'Rank Math, SEOPress and AIOSEO title templates', function () {
	$rm = RankMath::templates( array( 'title_separator' => '-', 'homepage_title' => '%sitename%', 'pt_post_title' => '%title% %sep% %sitename%', 'pt_post_description' => '%excerpt%', 'pt_book_title' => 'Book: %title%', 'pt_book_archive_title' => 'All %title%', 'tax_category_title' => '%term%', 'tax_category_description' => '%term_description%', 'author_archive_title' => '%name%', 'pt_post_default_snippet_name' => '%seo_title%' ) );
	T::eq( array( '-', '%title% %sep% %sitename%', '%title%' ), array( $rm['separator'], $rm['title_singular'], $rm['title_archive'] ) );
	T::eq( array( 'book' => 'Book: %title%', 'author' => '%author%', 'archive:book' => 'All %title%' ), $rm['title_types'] );
	T::true( ! isset( $rm['description_types'] ), 'excerpt is the default anyway' );

	$sp = Seopress::templates( array( 'seopress_titles_sep' => '|', 'seopress_titles_single_titles' => array( 'post' => array( 'title' => '%%post_title%%', 'description' => '%%post_excerpt%%' ) ), 'seopress_titles_tax_titles' => array( 'category' => array( 'title' => '%%_category_title%% %%sep%% %%sitetitle%%' ) ) ) );
	T::eq( array( 'separator' => '|', 'title_singular' => '%title%', 'title_archive' => '%title% %sep% %sitename%' ), $sp );

	$ai = Aioseo::templates(
		array( 'searchAppearance' => array( 'global' => array( 'separator' => '&raquo;', 'siteTitle' => '#site_title' ) ) ),
		array( 'searchAppearance' => array( 'postTypes' => array( 'post' => array( 'title' => '#post_title #separator_sa #site_title', 'metaDescription' => '#post_excerpt' ) ) ) )
	);
	T::eq( array( 'separator' => '»', 'title_home' => '%sitename%', 'title_singular' => '%title% %sep% %sitename% %sep% %page%' ), $ai );
} );

test( 'The SEO Framework and Slim SEO settings', function () {
	$tsf = SeoFramework::map_settings( array( 'title_separator' => 'ndash', 'title_location' => 'right', 'homepage_tagline' => 1, 'date_noindex' => 1, 'noindex_post_types' => array( 'attachment' => 1, 'page' => 0 ), 'google_verification' => 'abc', 'knowledge_type' => 'organization', 'knowledge_name' => 'Acme', 'knowledge_facebook' => 'https://facebook.com/acme' ) );
	T::eq( array( '–', '%title% %sep% %sitename%', '%sitename% %sep% %tagline%', true, false ), array( $tsf['separator'], $tsf['title_singular'], $tsf['title_home'], $tsf['noindex_date'], $tsf['noindex_author'] ) );
	T::eq( array( array( 'attachment' ), 'abc', 'Acme', array( 'https://facebook.com/acme' ) ), array( $tsf['noindex_types'], $tsf['verify_google'], $tsf['knowledge_name'], $tsf['same_as'] ) );

	$slim = SlimSeo::map_settings( array( 'home' => array( 'title' => '{{ site.title }}' ), 'post' => array( 'title' => '{{ post.title }}' ), 'book_archive' => array( 'title' => 'Books', 'noindex' => 1 ), 'features' => array( 'schema' ), 'header_code' => '<meta name="google-site-verification" content="g1" />' ) );
	T::eq( array( '%sitename%', array( 'post' => '%title%', 'archive:book' => 'Books' ), array( 'archive:book' ), 'g1' ), array( $slim['title_home'], $slim['title_types'], $slim['noindex_types'], $slim['verify_google'] ) );
} );

test( 'Verification codes, profiles and plugin files', function () {
	T::eq( array( 'verify_google' => 'x1', 'unsupported' => array( 'Yandex verification code' ) ), SiteLinks::verification( array( 'google' => '<meta name="google-site-verification" content="x1">', 'bing' => '', 'yandex' => 'y' ) ) );
	T::eq( array( 'same_as' => array( 'https://x.com/acme', 'https://a.example/1', 'https://a.example/2' ) ), SiteLinks::profiles( array( 'twitter' => '@acme', 'other' => "https://a.example/1\nhttps://a.example/2", 'bad' => 'acme' ) ) );
	T::eq( array( 'seo-by-rank-math/rank-math.php' ), OldPlugin::match( array( 'akismet/akismet.php', 'seo-by-rank-math/rank-math.php', 'hello.php' ), ( new RankMath() )->folders() ) );
} );
