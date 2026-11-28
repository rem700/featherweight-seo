# Featherweight SEO

A lightweight, modular SEO plugin for WordPress. Completely free: no Pro version, no plans, no ads in the dashboard.

## Principles

- 0 KB of JavaScript and CSS on the front end.
- A disabled module loads no files at all (manifest in `src/modules.php` + PSR-4 autoloading).
- Per-post data lives in a single postmeta row (`_fwseo`) that WordPress already loads with the main query: no extra SQL per page.
- Settings live in one small autoloaded option, `fwseo_settings`.
- PHP 7.4+, WordPress 6.2+.

## Modules

| Module | What it does |
|---|---|
| `meta` | Title templates, meta description, canonical, robots, Open Graph, Twitter cards |
| `sitemap` | Improves the core `wp-sitemap.xml`: lastmod, noindex exclusions, no attachments or post formats |
| `schema` | One JSON-LD graph: WebSite, Organization/Person, WebPage, BlogPosting, BreadcrumbList |
| `ai` | `/llms.txt` and blocking of AI crawlers in robots.txt |
| `redirects` | 301/302/307/410, 404 log (30 days), automatic 301 when a post URL changes. Checked only on 404s, so normal pages are not slowed down |
| `links` | Internal link suggestions in the post editor (rule-based, editor only) |

Settings: **Settings → Featherweight SEO**. Per-post fields: the **SEO** box below the editor.

## Extending

Hooks: `fwseo_modules`, `fwseo_loaded`, `fwseo_template_vars`, `fwseo_head_data`, `fwseo_breadcrumbs`, `fwseo_schema_data`, `fwseo_schema_graph`, `fwseo_ai_crawlers`, `fwseo_llms_sections`, `fwseo_link_suggestions`.

## Development

```sh
php tests/run.php   # unit tests, no WordPress install needed
```
