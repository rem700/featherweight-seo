<?php
/**
 * Module manifest.
 *
 * Every module is listed here and nowhere else. The registry reads this
 * array, and only enabled modules get their class autoloaded. Labels for
 * the settings screen live in Admin\SettingsPage so that no translation
 * is loaded on the front end.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return array(
	'meta'          => \Featherweight\SEO\Modules\Meta\MetaModule::class,
	'sitemap'       => \Featherweight\SEO\Modules\Sitemap\SitemapModule::class,
	'schema'        => \Featherweight\SEO\Modules\Schema\SchemaModule::class,
	'ai'            => \Featherweight\SEO\Modules\AiVisibility\AiVisibilityModule::class,
	'redirects'     => \Featherweight\SEO\Modules\Redirects\RedirectsModule::class,
	'links'         => \Featherweight\SEO\Modules\Links\LinksModule::class,
	'import'        => \Featherweight\SEO\Modules\Import\ImportModule::class,
	'analysis'      => \Featherweight\SEO\Modules\Analysis\AnalysisModule::class,
	'breadcrumbs'   => \Featherweight\SEO\Modules\Breadcrumbs\BreadcrumbsModule::class,
	'schema_blocks' => \Featherweight\SEO\Modules\SchemaBlocks\SchemaBlocksModule::class,
	'images'        => \Featherweight\SEO\Modules\Images\ImagesModule::class,
	'files'         => \Featherweight\SEO\Modules\ServerFiles\ServerFilesModule::class,
	'indexnow'      => \Featherweight\SEO\Modules\IndexNow\IndexNowModule::class,
	'link_report'   => \Featherweight\SEO\Modules\LinkReport\LinkReportModule::class,
	'locations'     => \Featherweight\SEO\Modules\Locations\LocationsModule::class,
	'search_stats'  => \Featherweight\SEO\Modules\SearchStats\SearchStatsModule::class,
	'languages'     => \Featherweight\SEO\Modules\Languages\LanguagesModule::class,
);
