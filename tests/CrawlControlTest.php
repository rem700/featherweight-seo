<?php
/**
 * @package Featherweight\SEO
 */

use Featherweight\SEO\Modules\ServerFiles\HtaccessCheck;
use Featherweight\SEO\Support\NoindexRules;
use Featherweight\SEO\Support\PageType;

test( 'Noindex rules for sections and further pages', function () {
	$rules = array( 'post_tag', 'attachment', 'archive:book' );
	T::true( NoindexRules::match( $rules, false, PageType::Term, 'post_tag', 1 ) );
	T::true( ! NoindexRules::match( $rules, false, PageType::Term, 'category', 3 ) );
	T::true( NoindexRules::match( $rules, true, PageType::Term, 'category', 3 ) );
	T::true( NoindexRules::match( $rules, false, PageType::Singular, 'attachment', 1 ) );
	T::true( NoindexRules::match( $rules, false, PageType::PostTypeArchive, 'book', 1 ) );
	T::true( ! NoindexRules::match( $rules, false, PageType::Singular, 'book', 1 ), 'archive rule leaves single items alone' );
	T::true( NoindexRules::match( array(), true, PageType::Home, '', 2 ) );
	T::true( ! NoindexRules::match( array(), true, PageType::Singular, 'post', 2 ), 'page 2 of a split post stays' );
} );

test( '.htaccess change is judged by page statuses', function () {
	T::true( HtaccessCheck::can_check( array( 'a' => 200, 'b' => 301 ) ) );
	T::true( ! HtaccessCheck::can_check( array( 'a' => 0, 'b' => 200 ) ) );
	T::true( ! HtaccessCheck::can_check( array() ) );
	T::true( HtaccessCheck::broke( array( 'a' => 200, 'b' => 200 ), array( 'a' => 200, 'b' => 500 ) ) );
	T::true( HtaccessCheck::broke( array( 'a' => 200 ), array( 'a' => 0 ) ) );
	T::true( HtaccessCheck::broke( array( 'a' => 200 ), array( 'a' => 403 ) ) );
	T::true( ! HtaccessCheck::broke( array( 'a' => 200 ), array( 'a' => 301 ) ) );
} );

test( 'robots.txt that blocks everything is recognised', function () {
	T::true( HtaccessCheck::blocks_site( "User-agent: *\nDisallow: /" ) );
	T::true( HtaccessCheck::blocks_site( "User-agent: a\nUser-agent: *\nDisallow: / # all" ) );
	T::true( ! HtaccessCheck::blocks_site( "User-agent: *\nDisallow: /wp-admin/\nUser-agent: GPTBot\nDisallow: /" ) );
	T::true( ! HtaccessCheck::blocks_site( "User-agent: *\nDisallow:" ) );
} );
