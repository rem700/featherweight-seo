=== Calmora SEO ===
Contributors: dmitryzar
Tags: seo, sitemap, schema, redirects, llms.txt
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Light, modular SEO: meta tags, sitemaps, Schema.org, page analysis, redirects and llms.txt. No front-end JavaScript, no upsells, completely free.

== Description ==

Calmora SEO covers the SEO basics most sites need and stays out of the way. It loads no JavaScript or CSS files on the front end, runs no extra database queries on ordinary page views and has no Pro version, plans or ads in the dashboard.

Every module can be switched off on the settings screen. A disabled module loads no code at all.

= Modules =

* **Meta tags**: title templates, meta description, canonical URL, robots (noindex, nofollow), Open Graph and Twitter cards. Per-post title, description and social image in the SEO panel of the editor sidebar, and the same fields for categories, tags and custom taxonomies.
* **XML sitemaps**: builds on the sitemap that WordPress already has (`wp-sitemap.xml`). Adds last modified dates, leaves out noindex content, attachments and post types you choose, and redirects old sitemap addresses such as `sitemap_index.xml` from other SEO plugins.
* **Schema.org**: one connected JSON-LD graph with WebSite, Organization, LocalBusiness or Person, WebPage, BlogPosting and BreadcrumbList.
* **Redirects**: 301, 302, 307 and 410 rules, a 404 log that keeps 30 days, and an automatic 301 when you change a post's address. Rules are checked only when a page is not found, so normal pages are not slowed down.
* **AI visibility**: an `/llms.txt` file that lists your key content, and per-crawler blocking of AI bots in robots.txt. The plugin does not generate any content.
* **Import**: move from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO with one button. It copies titles, descriptions, title templates, canonical URLs, robots settings, social fields, focus keywords, noindex rules, redirects, organization settings, social profiles and verification codes, then deactivates the other plugin. Its data stays in the database. A preview shows what would change. Large sites can use WP-CLI: `wp fwseo import --switch`.
* **Multilingual**: works with Polylang and WPML. Cleans up hreflang links, adds `og:locale:alternate` and makes the settings translatable.
* **Page analysis**: a live checklist in the editor for the focus keyword, headings, text length, image alt texts and links, with a search result preview. It is rule-based and tolerates word endings, so it works for inflected languages too.
* **Breadcrumbs**: a block, a shortcode and a template function that show the same trail as the BreadcrumbList structured data. No stylesheet or script is added.
* **Schema blocks**: an editor block for FAQ, how-to, event, person, organization and article type that adds matching structured data. Google no longer shows FAQ and how-to rich results; other search engines and AI assistants can still read the markup.
* **Image SEO**: fills in missing alt texts from the Media Library, the file name or the post title, and adds an image sitemap at `/image-sitemap.xml`. Your stored content is not changed.
* **robots.txt and .htaccess**: edit both files from the dashboard. If a change to .htaccess breaks the site, the previous file is restored at once.
* **IndexNow**: optional. Tells Bing, Yandex, Seznam, Naver and other search engines about new, changed and removed pages right away.
* **Link report**: optional. A report of broken links and of pages that no other page links to. Checks run in the background.
* **Locations**: manage several business locations and show their addresses, opening hours and a map with a block or shortcode. Each location gets its own LocalBusiness data.
* **Search performance**: see clicks, impressions and position per page from Google Search Console and Bing Webmaster Tools, loaded straight from your own accounts. Off by default.
* **Internal links**: rule-based link suggestions in the post editor.

= Built to stay light =

* Per-post data is kept in a single meta row that WordPress already loads with the post.
* Settings are kept in one small option.
* Nothing is loaded on the front end for modules you turn off.

= Privacy =

By default Calmora SEO does not connect to any external service and does not send data anywhere. The features listed under "External services" do so only after you turn them on. The 404 log stores the address that was not found, the referring page and a hit count. It does not store IP addresses or user agents. Entries older than 30 days are deleted automatically.

= For developers =

Filters and actions: `fwseo_container`, `fwseo_modules`, `fwseo_loaded`, `fwseo_template_vars`, `fwseo_head_data`, `fwseo_breadcrumbs`, `fwseo_schema_data`, `fwseo_schema_graph`, `fwseo_ai_crawlers`, `fwseo_llms_sections`, `fwseo_link_suggestions`, `fwseo_import_sources`, `fwseo_hreflangs`, `fwseo_analysis_checks`, `fwseo_orphans_exclude`, `fwseo_indexnow_allowed`, `fwseo_indexnow_urls`, `fwseo_image_text`, `fwseo_sitemap_images`.

== External services ==

**IndexNow** (off by default). When you turn on the IndexNow module, the addresses of published, changed and removed pages, your domain and a random key are sent to api.indexnow.org about a minute after each change. The service passes them on to participating search engines such as Bing, Yandex, Seznam and Naver. No visitor data is sent. [About IndexNow](https://www.indexnow.org/), [terms](https://www.indexnow.org/terms), [Microsoft privacy statement](https://privacy.microsoft.com/privacystatement).

**Google Search Console** (off by default). When you connect your own Google OAuth client, the site asks accounts.google.com, oauth2.googleapis.com and www.googleapis.com once a day for the clicks and impressions of your pages. It sends your client ID and secret, the access you gave, the address of your Search Console property and a date range. No visitor data is sent. [Terms](https://developers.google.com/terms), [privacy policy](https://policies.google.com/privacy).

**Bing Webmaster Tools** (off by default). When you save your own API key, the site asks ssl.bing.com once a day for the same numbers and sends the key and the site address. No visitor data is sent. [Terms](https://www.microsoft.com/legal/terms-of-use), [privacy policy](https://privacy.microsoft.com/privacystatement).

**OpenStreetMap**. A page where you place the locations block or shortcode with a map loads that map from openstreetmap.org, so the visitor's browser sends its IP address and the page address there. Turn the map off in the block, or with `map="no"` in the shortcode, to avoid this. The "Get directions" link opens Google Maps only when it is clicked. [Terms](https://osmfoundation.org/wiki/Terms_of_Use), [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

**Link report** (off by default). When you turn on the Link report module, your server opens the links found in your content to see if they work. The sites you link to see a normal request from your server; no other data is sent.

== Installation ==

1. In your dashboard go to **Plugins > Add New**, search for "Calmora SEO", then install and activate it. You can also upload the plugin folder to `/wp-content/plugins/` and activate it on the **Plugins** screen.
2. Go to **Settings > Calmora SEO** to choose modules, title templates and your organization details.
3. If you used another SEO plugin, click **Move from … to Calmora SEO** in the notice (or open **Tools > Import SEO data**) and then **Import and deactivate**.

== Frequently Asked Questions ==

= Is there a Pro version? =

No. Every feature is in this plugin and it is free. There are no plans, license keys or upgrade notices.

= Can I switch from Yoast SEO, Rank Math, All in One SEO or SEOPress? =

Yes. Keep the other plugin active, go to **Tools > Import SEO data** and click **Import and deactivate**. A preview shows what will be imported before anything changes. Existing Calmora SEO values are kept unless you choose to overwrite them. The other plugin's data is not deleted, so you can switch back.

= Where is my sitemap? =

At `/wp-sitemap.xml`, the address WordPress itself uses. Old addresses such as `/sitemap_index.xml` and `/post-sitemap.xml` redirect there, so links in Google Search Console keep working.

= Does it add anything to my front end? =

The tags in `<head>` (title, meta tags, Open Graph tags and one JSON-LD script) and missing alt texts of images. Breadcrumbs, schema blocks and locations appear only where you place them; the map of a location comes from OpenStreetMap. No JavaScript files, stylesheets or fonts are added.

= Does it use AI to write titles or descriptions? =

No. The AI visibility module only controls how AI crawlers can access your site (robots.txt rules and `/llms.txt`). It does not generate text and does not call any AI service.

= Does it work with multilingual sites? =

Yes, with Polylang and WPML. Settings such as title templates can be translated through WPML String Translation or Polylang's string translations.

= How do I remove all data? =

Delete the plugin from the **Plugins** screen. Its settings, per-post and per-term fields, redirects, 404 log, link report, locations and saved account keys are removed. Changes you made to `.htaccess` or a physical `robots.txt` stay, because these files belong to your server. On multisite this is done for every site in the network.

== Screenshots ==

1. Settings: choose modules and set title templates.
2. The SEO panel in the post editor with title, description and robots fields.
3. Redirects and the 404 log.
4. Import from another SEO plugin.
5. Page analysis with a focus keyword and a search result preview.
6. Search performance: clicks, impressions and position per page from Google and Bing.

== Changelog ==

= 0.1.0 =
* First public release.
* Meta tags, XML and image sitemaps, Schema.org, redirects with a 404 log, llms.txt and AI crawler rules.
* Page analysis with a focus keyword and internal link suggestions in the editor.
* Blocks and shortcodes for breadcrumbs and business locations, and a block for FAQ, how-to, event, person and organization markup.
* robots.txt and .htaccess editor, noindex rules for whole sections, missing image alt texts.
* Optional: IndexNow, a report of broken links and orphaned pages, search performance from Google Search Console and Bing Webmaster Tools.
* Import from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework and Slim SEO. Polylang and WPML support.

== Upgrade Notice ==

= 0.1.0 =
First public release.
