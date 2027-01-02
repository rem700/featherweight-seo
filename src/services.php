<?php
/**
 * Service definitions: how each class gets what it needs.
 *
 * Every factory runs only when its service is first asked for, so a
 * disabled module's class is never loaded.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO;

use Calmora\SEO\Modules\AiVisibility\AiVisibilityModule;
use Calmora\SEO\Modules\Analysis\AnalysisModule;
use Calmora\SEO\Modules\Breadcrumbs\BreadcrumbsModule;
use Calmora\SEO\Modules\Images\ImagesModule;
use Calmora\SEO\Modules\Import;
use Calmora\SEO\Modules\IndexNow\IndexNowModule;
use Calmora\SEO\Modules\Languages\LanguagesModule;
use Calmora\SEO\Modules\LinkReport;
use Calmora\SEO\Modules\Links\LinksModule;
use Calmora\SEO\Modules\Locations;
use Calmora\SEO\Modules\Meta\MetaModule;
use Calmora\SEO\Modules\Redirects;
use Calmora\SEO\Modules\Schema\SchemaModule;
use Calmora\SEO\Modules\SchemaBlocks\SchemaBlocksModule;
use Calmora\SEO\Modules\SearchStats;
use Calmora\SEO\Modules\ServerFiles\ServerFilesModule;
use Calmora\SEO\Modules\Sitemap\SitemapModule;
use Calmora\SEO\Support\Context;
use Calmora\SEO\Support\CurrentContext;

defined( 'ABSPATH' ) || exit;

return array(
	// Shared services.
	Options::class                       => static fn (): Options => new Options(),
	PostMeta::class                      => static fn (): PostMeta => new PostMeta(),
	TermMeta::class                      => static fn (): TermMeta => new TermMeta(),
	Rewrites::class                      => static fn (): Rewrites => new Rewrites(),
	Context::class                       => static fn ( Container $c ): Context => Context::from_query( $c->get( Options::class ), $c->get( PostMeta::class ), $c->get( TermMeta::class ) ),
	CurrentContext::class                => static fn ( Container $c ): CurrentContext => new CurrentContext( $c ),
	Redirects\Store::class               => static fn (): Redirects\Store => new Redirects\Store( $GLOBALS['wpdb'] ),
	LinkReport\LinkStore::class          => static fn (): LinkReport\LinkStore => new LinkReport\LinkStore( $GLOBALS['wpdb'] ),
	LinkReport\Scanner::class            => static fn ( Container $c ): LinkReport\Scanner => new LinkReport\Scanner( $c->get( LinkReport\LinkStore::class ) ),
	Locations\LocationStore::class       => static fn (): Locations\LocationStore => new Locations\LocationStore(),
	SearchStats\Accounts::class          => static fn (): SearchStats\Accounts => new SearchStats\Accounts(),
	SearchStats\Google::class            => static fn ( Container $c ): SearchStats\Google => new SearchStats\Google( $c->get( SearchStats\Accounts::class ) ),
	SearchStats\Report::class            => static fn ( Container $c ): SearchStats\Report => new SearchStats\Report( $c->get( SearchStats\Accounts::class ), $c->get( SearchStats\Google::class ) ),
	Import\Sources\Registry::class       => static fn (): Import\Sources\Registry => new Import\Sources\Registry(),
	Import\Runner::class                 => static fn ( Container $c ): Import\Runner => new Import\Runner( $c->get( Options::class ), $c->get( PostMeta::class ), $c->get( TermMeta::class ), $c->get( Redirects\Store::class ), $c->get( Rewrites::class ) ),

	// Modules.
	MetaModule::class                    => static fn ( Container $c ): MetaModule => new MetaModule( $c->get( Options::class ), $c->get( CurrentContext::class ) ),
	SitemapModule::class                 => static fn ( Container $c ): SitemapModule => new SitemapModule( $c->get( Options::class ), $c->get( PostMeta::class ), $c->get( TermMeta::class ) ),
	SchemaModule::class                  => static fn ( Container $c ): SchemaModule => new SchemaModule( $c->get( Options::class ), $c->get( CurrentContext::class ) ),
	AiVisibilityModule::class            => static fn ( Container $c ): AiVisibilityModule => new AiVisibilityModule( $c->get( Options::class ), $c->get( PostMeta::class ) ),
	Redirects\RedirectsModule::class     => static fn ( Container $c ): Redirects\RedirectsModule => new Redirects\RedirectsModule( $c->get( Options::class ), $c->get( Redirects\Store::class ) ),
	LinksModule::class                   => static fn ( Container $c ): LinksModule => new LinksModule( $c->get( PostMeta::class ) ),
	Import\ImportModule::class           => static fn ( Container $c ): Import\ImportModule => new Import\ImportModule( $c->get( Import\Sources\Registry::class ), $c->get( Import\Runner::class ) ),
	AnalysisModule::class                => static fn ( Container $c ): AnalysisModule => new AnalysisModule( $c->get( Options::class ), $c->get( PostMeta::class ) ),
	BreadcrumbsModule::class             => static fn ( Container $c ): BreadcrumbsModule => new BreadcrumbsModule( $c->get( Options::class ), $c->get( CurrentContext::class ) ),
	SchemaBlocksModule::class            => static fn (): SchemaBlocksModule => new SchemaBlocksModule(),
	ImagesModule::class                  => static fn ( Container $c ): ImagesModule => new ImagesModule( $c->get( Options::class ), $c->get( PostMeta::class ) ),
	ServerFilesModule::class             => static fn (): ServerFilesModule => new ServerFilesModule(),
	IndexNowModule::class                => static fn ( Container $c ): IndexNowModule => new IndexNowModule( $c->get( PostMeta::class ) ),
	LinkReport\LinkReportModule::class   => static fn ( Container $c ): LinkReport\LinkReportModule => new LinkReport\LinkReportModule( $c->get( LinkReport\LinkStore::class ), $c->get( LinkReport\Scanner::class ), $c->get( PostMeta::class ) ),
	Locations\LocationsModule::class     => static fn ( Container $c ): Locations\LocationsModule => new Locations\LocationsModule( $c->get( Locations\LocationStore::class ) ),
	SearchStats\SearchStatsModule::class => static fn ( Container $c ): SearchStats\SearchStatsModule => new SearchStats\SearchStatsModule( $c->get( SearchStats\Accounts::class ), $c->get( SearchStats\Google::class ), $c->get( SearchStats\Report::class ) ),
	LanguagesModule::class               => static fn ( Container $c ): LanguagesModule => new LanguagesModule( $c->get( Options::class ), $c->get( PostMeta::class ), $c->get( CurrentContext::class ) ),

	// Admin screens.
	Admin\SettingsPage::class            => static fn ( Container $c ): Admin\SettingsPage => new Admin\SettingsPage( $c->get( Options::class ) ),
	Admin\PostMetabox::class             => static fn ( Container $c ): Admin\PostMetabox => new Admin\PostMetabox( $c->get( PostMeta::class ) ),
	Admin\TermFields::class              => static fn ( Container $c ): Admin\TermFields => new Admin\TermFields( $c->get( TermMeta::class ) ),
	Admin\Notices::class                 => static fn ( Container $c ): Admin\Notices => new Admin\Notices( $c->get( Options::class ) ),
);
