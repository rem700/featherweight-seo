# Calmora SEO

A lightweight, modular SEO plugin for WordPress. Completely free: no Pro version, no plans, no ads in the dashboard.

## Principles

- 0 KB of JavaScript and CSS on the front end.
- A disabled module loads no files at all (manifest in `src/modules.php` + PSR-4 autoloading).
- Per-post data lives in a single postmeta row (`_fwseo`) that WordPress already loads with the main query: no extra SQL per page.
- Settings live in one small autoloaded option, `fwseo_settings`.
- PHP 8.1+, WordPress 6.2+, `declare(strict_types=1)` and typed properties throughout.

## Architecture

- `Plugin` boots once on `plugins_loaded`, builds the service `Container` and starts only the enabled modules (`Modules\Module` interface).
- **Dependency injection**: classes receive what they need in the constructor (`Options`, `PostMeta`, `TermMeta`, `Redirects\Store`…). `src/services.php` is the only place that says how each one is built. Factories run on first use, so a disabled module's class is never loaded.
- `Support\Context` describes the current page (`PageType` enum, title, description, robots). It is immutable, built lazily from the main query and reached through `Support\CurrentContext`. `PageUrl`, `ShareImage` and `Breadcrumbs` hold the details.
- `Fields` declares the per-post and per-term SEO fields once: defaults, sanitizing and the REST schema. `PostMeta` and `TermMeta` store them.
- Pure builders (`Support\Template`, `Support\Text`, `Schema\GraphBuilder`, `Schema\LocalBusiness`, `Redirects\Path`, `Links\Keywords`, `AiVisibility\LlmsTxt`) contain the logic and are unit-tested without WordPress.
- **Editor**: in the block editor the fields are native sidebar panels (`assets/*.js`, plain scripts that use the packages WordPress ships, no build step) and save through the REST API. The classic editor, and post types without `custom-fields` support, get meta boxes.

### Adding a module

1. Create `src/Modules/<Name>/<Name>Module.php` implementing `Modules\Module`, with its services as constructor parameters.
2. Add it to `src/modules.php`, `src/services.php` and `Options::defaults()['modules']`.
3. Add its label in `Admin\SettingsPage::module_labels()`.

Modules added from outside through `fwseo_modules` can register a service on `fwseo_container`, or take the `Container` in their constructor.

## Modules

| Module | What it does |
|---|---|
| `meta` | Title templates, meta description, canonical, robots, Open Graph (with per-post title, description and image), Twitter cards |
| `sitemap` | Improves the core `wp-sitemap.xml`: lastmod, noindex exclusions, no attachments or post formats, post types you leave out; old addresses such as `sitemap_index.xml` and `post-sitemap.xml` redirect to it |
| `schema` | One JSON-LD graph: WebSite, Organization, LocalBusiness (Florist, Store, Restaurant… with address, phone, geo, opening hours) or Person, WebPage, BlogPosting, BreadcrumbList |
| `ai` | `/llms.txt` and blocking of AI crawlers in robots.txt |
| `redirects` | 301/302/307/410, 404 log (30 days), automatic 301 when a post URL changes. Checked only on 404s, so normal pages are not slowed down |
| `import` | One-button move from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework and Slim SEO: post and term titles, descriptions, canonical, noindex/nofollow, Open Graph fields, focus keyword (the first one), title and description templates, separator, noindex rules, redirects, sitemap exclusions (Rank Math), organization settings, social profiles, Google/Bing/Pinterest verification codes. Then deactivates the other plugin and keeps its data. Preview, batches of 200 in the admin, `wp fwseo import [<source>] [--dry-run] [--switch] [--overwrite] [--only=posts,terms,redirects,settings] [--batch=500]` |
| `languages` | Polylang and WPML: cleans their hreflang links (no noindex pages, adds x-default), adds `og:locale:alternate`, makes settings translatable through `wpml-config.xml` |
| `analysis` | Live page analysis in the editor: focus keyword (title, description, address, intro, subheadings, alt, density), title and description length, text length, heading structure, image alts, links, and a search result preview. REST route `fwseo/v1/analyze` |
| `breadcrumbs` | Breadcrumbs block `fwseo/breadcrumbs`, `[fwseo_breadcrumbs]` shortcode and `fwseo_breadcrumbs()` template function; same trail as the BreadcrumbList schema |
| `schema_blocks` | Block `fwseo/schema` with variations for FAQ, how-to, event, person, organization and article type. Visible content is saved as HTML in the post; the nodes join the page graph of the `schema` module |
| `images` | Missing `alt` (and optionally `title`) filled at render time from the Media Library alt, a readable title or file name, or the post title; decorative images are skipped. Image sitemap at `/image-sitemap.xml` |
| `files` | Tools → robots.txt and .htaccess. The virtual robots.txt (or the physical file, if there is one) and `.htaccess`; the site is requested before and after an `.htaccess` change and the old file is restored if it stops working |
| `indexnow` | Off by default. New, changed, moved and removed addresses are queued and sent once by WP-Cron to `api.indexnow.org`, which shares them with Bing, Yandex, Seznam, Naver and others. Key file served at `/{key}.txt`, log of the last submissions on the settings screen |
| `link_report` | Off by default. Tools → Link report: broken links (404, 410, or a server failing twice) and orphaned pages (no link from content or menus). Links are collected on save and checked by WP-Cron in small batches; own table `fwseo_links` |
| `locations` | Several locations under Settings → Locations. Block `fwseo/locations` and `[fwseo_locations id="" map=""]` show address, hours, directions and an OpenStreetMap map; LocalBusiness node per location with `parentOrganization` |
| `search_stats` | Tools → Search performance: clicks, impressions, click rate and position per page for the last 28 days, from Search Console (own OAuth client, read-only) and Bing Webmaster Tools (own API key). Off by default. Secrets can live in `wp-config.php`: `FWSEO_GOOGLE_CLIENT_ID`, `FWSEO_GOOGLE_CLIENT_SECRET`, `FWSEO_BING_API_KEY` |
| `links` | Internal link suggestions in the post editor (rule-based, editor only) |

Settings: **Settings → Calmora SEO**. Per-post fields: the **SEO** panel in the editor sidebar (a box below the editor in the classic editor). Category, tag and custom taxonomy fields: the **SEO** section on the term edit screen.

## Extending

Hooks: `fwseo_container`, `fwseo_modules`, `fwseo_loaded`, `fwseo_template_vars`, `fwseo_head_data`, `fwseo_breadcrumbs`, `fwseo_schema_data`, `fwseo_schema_graph`, `fwseo_ai_crawlers`, `fwseo_llms_sections`, `fwseo_link_suggestions`, `fwseo_import_sources`, `fwseo_hreflangs`, `fwseo_analysis_checks`, `fwseo_orphans_exclude`, `fwseo_indexnow_allowed`, `fwseo_indexnow_urls`, `fwseo_image_text`, `fwseo_sitemap_images`. In the editor, the JavaScript filter `fwseo.panel` adds elements to the SEO panel.

## Development

```sh
php tests/run.php   # unit tests, no WordPress install needed

# integration tests in a throwaway WordPress site with the plugin in wp-content/plugins
WP_ROOT=/path/to/wordpress php tests/integration/run.php

composer install    # dev tools only; nothing is added to the plugin itself
composer phpcs      # WordPress Coding Standards (phpcs.xml.dist); composer phpcbf fixes formatting
composer phpstan    # PHPStan level 8 with WordPress stubs (phpstan.neon.dist)
composer check      # all of the above
```

CI runs the unit tests on PHP 8.1–8.4, the integration tests on WordPress 6.2 and the latest version, and the coding standards and PHPStan checks on every push.

## Release

The WordPress.org listing text is `readme.txt`. Directory assets (icon, banner, screenshots) live in `.wordpress-org/` and go to the SVN `assets/` folder, not into the plugin.

Build the plugin zip from a clean checkout; development files are left out through `.gitattributes`:

```sh
git archive --format=zip --prefix=calmora-seo/ -o calmora-seo.zip HEAD
```

CI runs the official Plugin Check on this archive. Before a release, bump the version in `calmora-seo.php` (header and `FWSEO_VERSION`) and `Stable tag` in `readme.txt`, and add a changelog entry.
