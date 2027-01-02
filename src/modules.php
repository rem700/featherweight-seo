<?php
/**
 * Module manifest.
 *
 * Every module is listed here and nowhere else. The registry reads this
 * array, and only enabled modules get their class autoloaded. Labels for
 * the settings screen live in Admin\SettingsPage so that no translation
 * is loaded on the front end.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return array(
	'meta'          => \Calmora\SEO\Modules\Meta\MetaModule::class,
	'sitemap'       => \Calmora\SEO\Modules\Sitemap\SitemapModule::class,
	'schema'        => \Calmora\SEO\Modules\Schema\SchemaModule::class,
	'ai'            => \Calmora\SEO\Modules\AiVisibility\AiVisibilityModule::class,
	'redirects'     => \Calmora\SEO\Modules\Redirects\RedirectsModule::class,
	'links'         => \Calmora\SEO\Modules\Links\LinksModule::class,
	'import'        => \Calmora\SEO\Modules\Import\ImportModule::class,
	'analysis'      => \Calmora\SEO\Modules\Analysis\AnalysisModule::class,
	'breadcrumbs'   => \Calmora\SEO\Modules\Breadcrumbs\BreadcrumbsModule::class,
	'schema_blocks' => \Calmora\SEO\Modules\SchemaBlocks\SchemaBlocksModule::class,
	'images'        => \Calmora\SEO\Modules\Images\ImagesModule::class,
	'files'         => \Calmora\SEO\Modules\ServerFiles\ServerFilesModule::class,
	'indexnow'      => \Calmora\SEO\Modules\IndexNow\IndexNowModule::class,
	'link_report'   => \Calmora\SEO\Modules\LinkReport\LinkReportModule::class,
	'locations'     => \Calmora\SEO\Modules\Locations\LocationsModule::class,
	'search_stats'  => \Calmora\SEO\Modules\SearchStats\SearchStatsModule::class,
	'languages'     => \Calmora\SEO\Modules\Languages\LanguagesModule::class,
);
