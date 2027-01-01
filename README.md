# Featherweight SEO

A lightweight, modular SEO plugin for WordPress. Completely free: no Pro version, no plans, no ads in the dashboard.

## Principles

- 0 KB of JavaScript and CSS on the front end.
- A disabled module loads no files at all (manifest in `src/modules.php` + PSR-4 autoloading).
- Per-post data lives in a single postmeta row (`_fwseo`) that WordPress already loads with the main query: no extra SQL per page.
- Settings live in one small autoloaded option, `fwseo_settings`.
- PHP 8.1+, WordPress 6.2+, `declare(strict_types=1)` and typed properties throughout.

## Architecture

- `Plugin` boots once on `plugins_loaded`, builds a small lazy service `Container` and instantiates only enabled modules (`Modules\Module` interface, constructor injection of the container).
- `Support\Context` holds everything about the current request (built lazily from the main query, shared by the meta and schema modules).
- Pure builders (`Support\Template`, `Support\Text`, `Schema\GraphBuilder`, `Schema\LocalBusiness`, `Redirects\Path`, `Links\Keywords`, `AiVisibility\LlmsTxt`) contain the logic and are unit-tested without WordPress; module classes only wire them to hooks.
- `fwseo_container` action lets extensions replace or add services; `fwseo_modules` adds modules.

## Modules

| Module | What it does |
|---|---|
| `meta` | Title templates, meta description, canonical, robots, Open Graph (with per-post title, description and image), Twitter cards |
| `sitemap` | Improves the core `wp-sitemap.xml`: lastmod, noindex exclusions, no attachments or post formats, post types you leave out; old addresses such as `sitemap_index.xml` and `post-sitemap.xml` redirect to it |
| `schema` | One JSON-LD graph: WebSite, Organization, LocalBusiness (Florist, Store, Restaurant… with address, phone, geo, opening hours) or Person, WebPage, BlogPosting, BreadcrumbList |
| `ai` | `/llms.txt` and blocking of AI crawlers in robots.txt |
| `redirects` | 301/302/307/410, 404 log (30 days), automatic 301 when a post URL changes. Checked only on 404s, so normal pages are not slowed down |
| `import` | Import from Yoast SEO, Rank Math, All in One SEO and SEOPress: post and term titles, descriptions, canonical, noindex/nofollow, Open Graph title, description and image, redirects, sitemap exclusions (Rank Math), organization settings. Dry run with a report, batches of 200 in the admin, `wp fwseo import <source> [--dry-run] [--overwrite] [--only=posts,terms,redirects,settings] [--batch=500]` |
| `languages` | Polylang and WPML: cleans their hreflang links (no noindex pages, adds x-default), adds `og:locale:alternate`, makes settings translatable through `wpml-config.xml` |
| `links` | Internal link suggestions in the post editor (rule-based, editor only) |

Settings: **Settings → Featherweight SEO**. Per-post fields: the **SEO** box below the editor. Category, tag and custom taxonomy fields: the **SEO** section on the term edit screen.

## Extending

Hooks: `fwseo_container`, `fwseo_modules`, `fwseo_loaded`, `fwseo_template_vars`, `fwseo_head_data`, `fwseo_breadcrumbs`, `fwseo_schema_data`, `fwseo_schema_graph`, `fwseo_ai_crawlers`, `fwseo_llms_sections`, `fwseo_link_suggestions`, `fwseo_import_sources`, `fwseo_hreflangs`.

## Development

```sh
php tests/run.php   # unit tests, no WordPress install needed

composer install    # dev tools only; nothing is added to the plugin itself
composer phpcs      # WordPress Coding Standards (phpcs.xml.dist); composer phpcbf fixes formatting
composer phpstan    # PHPStan level 8 with WordPress stubs (phpstan.neon.dist)
composer check      # all of the above
```

CI runs the unit tests on PHP 8.1–8.4 and the coding standards and PHPStan checks on every push.

## Release

The WordPress.org listing text is `readme.txt`. Directory assets (icon, banner, screenshots) live in `.wordpress-org/` and go to the SVN `assets/` folder, not into the plugin.

Build the plugin zip from a clean checkout; development files are left out through `.gitattributes`:

```sh
git archive --format=zip --prefix=featherweight-seo/ -o featherweight-seo.zip HEAD
```

CI runs the official Plugin Check on this archive. Before a release, bump the version in `featherweight-seo.php` (header and `FWSEO_VERSION`) and `Stable tag` in `readme.txt`, and add a changelog entry.
