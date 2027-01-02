<?php
/**
 * Settings screen (Settings → Featherweight SEO). Plain HTML form, no JavaScript.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Admin;

use Featherweight\SEO\Modules\AiVisibility\Crawlers;
use Featherweight\SEO\Modules\Schema\LocalBusiness;
use Featherweight\SEO\Options;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const SLUG = 'featherweight-seo';

	public function __construct( private readonly Options $options ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FWSEO_FILE ), array( $this, 'action_links' ) );
	}

	public function menu(): void {
		add_options_page(
			__( 'Featherweight SEO', 'featherweight-seo' ),
			__( 'Featherweight SEO', 'featherweight-seo' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public function register_setting(): void {
		register_setting(
			self::SLUG,
			Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Options::defaults(),
			)
		);
	}

	/**
	 * @param array<int|string,string> $links
	 * @return array<int|string,string>
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'featherweight-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Module labels for the settings screen.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function module_labels(): array {
		return array(
			'meta'          => array( __( 'Meta tags', 'featherweight-seo' ), __( 'Titles, meta descriptions, canonical URLs, robots directives, Open Graph and Twitter cards.', 'featherweight-seo' ) ),
			'sitemap'       => array( __( 'XML sitemaps', 'featherweight-seo' ), __( 'Improves the built-in WordPress sitemap: lastmod dates, noindex exclusions, fewer useless URLs.', 'featherweight-seo' ) ),
			'schema'        => array( __( 'Schema.org', 'featherweight-seo' ), __( 'One JSON-LD graph per page: WebSite, Organization, LocalBusiness or Person, WebPage, Article and breadcrumbs.', 'featherweight-seo' ) ),
			'ai'            => array( __( 'AI visibility', 'featherweight-seo' ), __( 'Serves /llms.txt and lets you block AI crawlers in robots.txt.', 'featherweight-seo' ) ),
			'redirects'     => array( __( 'Redirects', 'featherweight-seo' ), __( '301, 302, 307 and 410 redirects, a 404 log and automatic redirects when a URL changes. Checked only on 404 pages.', 'featherweight-seo' ) ),
			'links'         => array( __( 'Internal links', 'featherweight-seo' ), __( 'Suggests related posts to link to while you edit. Runs only in the editor.', 'featherweight-seo' ) ),
			'import'        => array( __( 'Import', 'featherweight-seo' ), __( 'Import from Yoast SEO, Rank Math, All in One SEO and SEOPress (Tools → Import SEO data, or WP-CLI).', 'featherweight-seo' ) ),
			'analysis'      => array( __( 'Page analysis', 'featherweight-seo' ), __( 'Checks the focus keyword, headings, text length, image alt texts and links while you edit. Runs only in the editor.', 'featherweight-seo' ) ),
			'breadcrumbs'   => array( __( 'Breadcrumbs', 'featherweight-seo' ), __( 'A breadcrumbs block, the [fwseo_breadcrumbs] shortcode and a template function. Loads nothing until you place one.', 'featherweight-seo' ) ),
			'schema_blocks' => array( __( 'Schema blocks', 'featherweight-seo' ), __( 'Editor block for FAQ, how-to, event, person, organization and article type. Needs the Schema.org module to print the structured data.', 'featherweight-seo' ) ),
			'images'        => array( __( 'Image SEO', 'featherweight-seo' ), __( 'Fills in missing image alt and title texts while the page is shown and adds an image sitemap. Stored content is not changed.', 'featherweight-seo' ) ),
			'files'         => array( __( 'robots.txt and .htaccess', 'featherweight-seo' ), __( 'Edit both files under Tools. A change to .htaccess that breaks the site is undone automatically.', 'featherweight-seo' ) ),
			'indexnow'      => array( __( 'IndexNow', 'featherweight-seo' ), __( 'Tells Bing, Yandex, Seznam, Naver and others about new, changed and removed pages right away. Sends page addresses to api.indexnow.org.', 'featherweight-seo' ) ),
			'link_report'   => array( __( 'Link report', 'featherweight-seo' ), __( 'Finds broken links and pages nothing links to (Tools → Link report). Checks links in the background by opening them, including links to other sites.', 'featherweight-seo' ) ),
			'locations'     => array( __( 'Locations', 'featherweight-seo' ), __( 'Several business locations (Settings → Locations) with a block and shortcode for addresses, opening hours and a map, and LocalBusiness data for each.', 'featherweight-seo' ) ),
			'search_stats'  => array( __( 'Search performance', 'featherweight-seo' ), __( 'Clicks and impressions per page from Google Search Console and Bing Webmaster Tools through your own accounts (Tools → Search performance). Asks Google and Bing once a day.', 'featherweight-seo' ) ),
			'languages'     => array( __( 'Multilingual', 'featherweight-seo' ), __( 'Works with Polylang and WPML: clean hreflang links, og:locale:alternate and translatable settings. Does nothing on single-language sites.', 'featherweight-seo' ) ),
		);
	}

	/**
	 * Sanitize the whole settings form. The form always posts every field,
	 * so a missing checkbox means "off".
	 *
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$defaults = Options::defaults();
		$out      = array();

		$out['modules'] = array();
		foreach ( array_keys( $defaults['modules'] ) as $id ) {
			$out['modules'][ $id ] = ! empty( $input['modules'][ $id ] );
		}

		foreach ( array( 'separator', 'title_home', 'title_singular', 'title_archive', 'title_search', 'title_404', 'twitter_site', 'knowledge_name', 'breadcrumbs_separator', 'breadcrumbs_home' ) as $key ) {
			$out[ $key ] = sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
		}
		if ( '' === $out['separator'] ) {
			$out['separator'] = $defaults['separator'];
		}
		foreach ( array( 'description_home', 'llms_intro' ) as $key ) {
			$out[ $key ] = sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) );
		}
		foreach ( array( 'og_default_image', 'knowledge_logo' ) as $key ) {
			$out[ $key ] = esc_url_raw( (string) ( $input[ $key ] ?? '' ) );
		}
		foreach ( array( 'noindex_date', 'noindex_author', 'sitemap_users', 'llms_enabled', 'log_404', 'redirect_slugs', 'noindex_paged', 'images_alt', 'images_title', 'images_sitemap', 'breadcrumbs_current' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		$type                  = (string) ( $input['knowledge_type'] ?? '' );
		$out['knowledge_type'] = in_array( $type, array( 'Organization', 'LocalBusiness', 'Person' ), true ) ? $type : 'Organization';

		$local        = is_array( $input['local'] ?? null ) ? $input['local'] : array();
		$out['local'] = array();
		foreach ( array_keys( $defaults['local'] ) as $key ) {
			$value                = (string) ( $local[ $key ] ?? '' );
			$out['local'][ $key ] = 'hours' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		}
		$out['local']['subtype'] = LocalBusiness::subtype( $out['local']['subtype'] );
		$out['local']['email']   = sanitize_email( $out['local']['email'] );

		$out['sitemap_exclude'] = array();
		foreach ( (array) ( $input['sitemap_exclude'] ?? array() ) as $name ) {
			$out['sitemap_exclude'][] = sanitize_key( (string) $name );
		}

		$out['noindex_types'] = array();
		foreach ( (array) ( $input['noindex_types'] ?? array() ) as $name ) {
			$name = (string) $name;
			$key  = sanitize_key( (string) preg_replace( '/^archive:/', '', $name ) );
			if ( '' !== $key ) {
				$out['noindex_types'][] = ( str_starts_with( $name, 'archive:' ) ? 'archive:' : '' ) . $key;
			}
		}

		$known           = array_keys( Crawlers::all() );
		$out['ai_block'] = array_values( array_intersect( $known, array_map( 'strval', (array) ( $input['ai_block'] ?? array() ) ) ) );

		$this->options->flush_cache();
		return $out;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o    = $this->options->all();
		$name = Options::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Featherweight SEO', 'featherweight-seo' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::SLUG ); ?>

				<h2><?php esc_html_e( 'Modules', 'featherweight-seo' ); ?></h2>
				<p><?php esc_html_e( 'A disabled module loads no code at all.', 'featherweight-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<?php foreach ( self::module_labels() as $id => $label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label[0] ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name . '[modules][' . $id . ']' ); ?>" value="1" <?php checked( ! empty( $o['modules'][ $id ] ) ); ?> />
									<?php echo esc_html( $label[1] ); ?>
								</label>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Titles and descriptions', 'featherweight-seo' ); ?></h2>
				<p>
					<?php
					/* translators: list of template variables. */
					printf( esc_html__( 'Variables: %s', 'featherweight-seo' ), '<code>%title%</code> <code>%sitename%</code> <code>%tagline%</code> <code>%sep%</code> <code>%page%</code> <code>%excerpt%</code> <code>%searchphrase%</code>' );
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'separator', __( 'Separator', 'featherweight-seo' ), $o, 'small-text' );
					$this->text( 'title_home', __( 'Home page title', 'featherweight-seo' ), $o );
					$this->textarea( 'description_home', __( 'Home page description', 'featherweight-seo' ), $o );
					$this->text( 'title_singular', __( 'Posts and pages', 'featherweight-seo' ), $o );
					$this->text( 'title_archive', __( 'Archives', 'featherweight-seo' ), $o );
					$this->text( 'title_search', __( 'Search results', 'featherweight-seo' ), $o );
					$this->text( 'title_404', __( 'Page not found', 'featherweight-seo' ), $o );
					$this->checkbox( 'noindex_date', __( 'Date archives', 'featherweight-seo' ), __( 'Hide date archives from search engines (noindex)', 'featherweight-seo' ), $o );
					$this->checkbox( 'noindex_author', __( 'Author archives', 'featherweight-seo' ), __( 'Hide author archives from search engines (noindex)', 'featherweight-seo' ), $o );
					$this->checkbox( 'noindex_paged', __( 'Page 2 and further', 'featherweight-seo' ), __( 'Hide further pages of archives and the blog from search engines (noindex)', 'featherweight-seo' ), $o );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Hide whole sections', 'featherweight-seo' ); ?></th>
						<td>
							<?php foreach ( self::noindex_choices() as $value => $label ) : ?>
								<label style="display:block">
									<input type="checkbox" name="<?php echo esc_attr( $name . '[noindex_types][]' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, (array) $o['noindex_types'], true ) ); ?> />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Checked sections get noindex on every page and leave the sitemaps.', 'featherweight-seo' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Social and Schema.org', 'featherweight-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'og_default_image', __( 'Default share image URL', 'featherweight-seo' ), $o, 'large-text', 'url' );
					$this->text( 'twitter_site', __( 'X (Twitter) username', 'featherweight-seo' ), $o, 'regular-text', 'text', '@example' );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Site represents', 'featherweight-seo' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( $name . '[knowledge_type]' ); ?>">
								<option value="Organization" <?php selected( $o['knowledge_type'], 'Organization' ); ?>><?php esc_html_e( 'Organization', 'featherweight-seo' ); ?></option>
								<option value="LocalBusiness" <?php selected( $o['knowledge_type'], 'LocalBusiness' ); ?>><?php esc_html_e( 'Local business (shop, cafe, salon…)', 'featherweight-seo' ); ?></option>
								<option value="Person" <?php selected( $o['knowledge_type'], 'Person' ); ?>><?php esc_html_e( 'Person', 'featherweight-seo' ); ?></option>
							</select>
						</td>
					</tr>
					<?php
					$this->text( 'knowledge_name', __( 'Organization or person name', 'featherweight-seo' ), $o, 'regular-text', 'text', (string) get_bloginfo( 'name' ) );
					$this->text( 'knowledge_logo', __( 'Logo or photo URL', 'featherweight-seo' ), $o, 'large-text', 'url' );
					?>
				</table>

				<h2><?php esc_html_e( 'Local business', 'featherweight-seo' ); ?></h2>
				<p><?php esc_html_e( 'Used when "Site represents" is set to a local business. Add further branches under Settings → Locations.', 'featherweight-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fwseo-local-subtype"><?php esc_html_e( 'Business type', 'featherweight-seo' ); ?></label></th>
						<td>
							<select id="fwseo-local-subtype" name="<?php echo esc_attr( $name . '[local][subtype]' ); ?>">
								<?php foreach ( LocalBusiness::SUBTYPES as $subtype ) : ?>
									<option value="<?php echo esc_attr( $subtype ); ?>" <?php selected( $o['local']['subtype'], $subtype ); ?>><?php echo esc_html( $subtype ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<?php
					$fields = array(
						'street'      => __( 'Street address', 'featherweight-seo' ),
						'city'        => __( 'City', 'featherweight-seo' ),
						'region'      => __( 'Region or state', 'featherweight-seo' ),
						'postal'      => __( 'Postal code', 'featherweight-seo' ),
						'country'     => __( 'Country code (e.g. UA, US, DE)', 'featherweight-seo' ),
						'phone'       => __( 'Phone', 'featherweight-seo' ),
						'email'       => __( 'Email', 'featherweight-seo' ),
						'price_range' => __( 'Price range (e.g. $$)', 'featherweight-seo' ),
						'lat'         => __( 'Latitude', 'featherweight-seo' ),
						'lng'         => __( 'Longitude', 'featherweight-seo' ),
					);
					foreach ( $fields as $key => $label ) :
						?>
						<tr>
							<th scope="row"><label for="fwseo-local-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td><input type="text" id="fwseo-local-<?php echo esc_attr( $key ); ?>" class="regular-text" name="<?php echo esc_attr( $name . '[local][' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $o['local'][ $key ] ); ?>" /></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="fwseo-local-hours"><?php esc_html_e( 'Opening hours', 'featherweight-seo' ); ?></label></th>
						<td>
							<textarea id="fwseo-local-hours" class="large-text code" rows="4" name="<?php echo esc_attr( $name . '[local][hours]' ); ?>" placeholder="Mo-Fr 09:00-18:00&#10;Sa 10:00-16:00"><?php echo esc_textarea( (string) $o['local']['hours'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One rule per line: days (Mo Tu We Th Fr Sa Su, ranges like Mo-Fr or lists like Mo,We) and hours. Days not listed are treated as closed.', 'featherweight-seo' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Breadcrumbs', 'featherweight-seo' ); ?></h2>
				<p>
					<?php
					/* translators: 1: shortcode, 2: PHP code. */
					printf( esc_html__( 'Add the "SEO Breadcrumbs" block to a template or page, use the shortcode %1$s, or call %2$s in a classic theme.', 'featherweight-seo' ), '<code>[fwseo_breadcrumbs]</code>', '<code>fwseo_breadcrumbs();</code>' );
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'breadcrumbs_separator', __( 'Separator', 'featherweight-seo' ), $o, 'small-text' );
					$this->text( 'breadcrumbs_home', __( 'Name of the home page', 'featherweight-seo' ), $o, 'regular-text', 'text', __( 'Home', 'featherweight-seo' ) );
					$this->checkbox( 'breadcrumbs_current', __( 'Current page', 'featherweight-seo' ), __( 'Show the current page at the end', 'featherweight-seo' ), $o );
					?>
				</table>

				<h2><?php esc_html_e( 'Sitemaps', 'featherweight-seo' ); ?></h2>
				<p>
					<?php
					$sitemap = home_url( '/wp-sitemap.xml' );
					/* translators: %s: sitemap URL. */
					printf( esc_html__( 'Sitemap index: %s', 'featherweight-seo' ), '<a href="' . esc_url( $sitemap ) . '">' . esc_html( $sitemap ) . '</a>' );
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php $this->checkbox( 'sitemap_users', __( 'Author sitemap', 'featherweight-seo' ), __( 'Include author archives', 'featherweight-seo' ), $o ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Leave out', 'featherweight-seo' ); ?></th>
						<td>
							<?php
							$objects = array_merge(
								get_post_types( array( 'public' => true ), 'objects' ),
								get_taxonomies( array( 'public' => true ), 'objects' )
							);
							foreach ( $objects as $object ) :
								if ( in_array( $object->name, array( 'attachment', 'post_format' ), true ) ) {
									continue;
								}
								?>
								<label style="display:block">
									<input type="checkbox" name="<?php echo esc_attr( $name . '[sitemap_exclude][]' ); ?>" value="<?php echo esc_attr( $object->name ); ?>" <?php checked( in_array( $object->name, (array) $o['sitemap_exclude'], true ) ); ?> />
									<?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $object->name ); ?></code>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'AI visibility', 'featherweight-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$llms = home_url( '/llms.txt' );
					$this->checkbox( 'llms_enabled', __( 'llms.txt', 'featherweight-seo' ), sprintf( /* translators: %s: URL. */ __( 'Serve a summary of the site at %s', 'featherweight-seo' ), $llms ), $o );
					$this->textarea( 'llms_intro', __( 'llms.txt introduction', 'featherweight-seo' ), $o );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Block AI crawlers', 'featherweight-seo' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Checked crawlers get "Disallow: /" in the virtual robots.txt. Training bots collect data for models; search and user bots fetch pages to answer people, so blocking them removes the site from those answers. A physical robots.txt file overrides these rules.', 'featherweight-seo' ); ?></p>
							<?php foreach ( Crawlers::all() as $agent => $info ) : ?>
								<label style="display:block">
									<input type="checkbox" name="<?php echo esc_attr( $name . '[ai_block][]' ); ?>" value="<?php echo esc_attr( $agent ); ?>" <?php checked( in_array( $agent, (array) $o['ai_block'], true ) ); ?> />
									<code><?php echo esc_html( $agent ); ?></code> — <?php echo esc_html( $info['operator'] . ', ' . self::purpose_label( $info['purpose'] ) ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Images', 'featherweight-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox( 'images_alt', __( 'Alt text', 'featherweight-seo' ), __( 'Fill in missing alt texts from the Media Library, a readable file name or the page title. Images marked as decorative (role="presentation") are skipped.', 'featherweight-seo' ), $o );
					$this->checkbox( 'images_title', __( 'Title text', 'featherweight-seo' ), __( 'Fill in missing title attributes too (shown as a tooltip)', 'featherweight-seo' ), $o );
					$this->checkbox( 'images_sitemap', __( 'Image sitemap', 'featherweight-seo' ), sprintf( /* translators: %s: URL. */ __( 'List images of posts and pages at %s and in robots.txt', 'featherweight-seo' ), home_url( '/image-sitemap.xml' ) ), $o );
					?>
				</table>

				<?php if ( has_action( 'fwseo_settings_indexnow' ) ) : ?>
					<h2 id="fwseo-indexnow"><?php esc_html_e( 'IndexNow', 'featherweight-seo' ); ?></h2>
					<p><?php esc_html_e( 'Changed addresses are sent about a minute after saving. Google does not take part in IndexNow.', 'featherweight-seo' ); ?></p>
					<?php do_action( 'fwseo_settings_indexnow' ); ?>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Redirects', 'featherweight-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox( 'log_404', __( '404 log', 'featherweight-seo' ), __( 'Record URLs that return 404 (kept for 30 days)', 'featherweight-seo' ), $o );
					$this->checkbox( 'redirect_slugs', __( 'Changed URLs', 'featherweight-seo' ), __( 'Add a 301 redirect automatically when a published URL changes', 'featherweight-seo' ), $o );
					?>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Sections that can be hidden as a whole. Posts and pages are left out:
	 * hiding all of them would hide the site.
	 *
	 * @return array<string,string> Rule name => label.
	 */
	private static function noindex_choices(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$out[ $taxonomy->name ] = $taxonomy->labels->name . ' (' . $taxonomy->name . ')';
		}
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, array( 'post', 'page' ), true ) ) {
				continue;
			}
			$out[ $type->name ] = 'attachment' === $type->name ? __( 'Attachment pages of media files', 'featherweight-seo' ) : $type->labels->name . ' (' . $type->name . ')';
			if ( $type->has_archive ) {
				/* translators: %s: post type name. */
				$out[ 'archive:' . $type->name ] = sprintf( __( 'Archive page: %s', 'featherweight-seo' ), $type->labels->name );
			}
		}
		return $out;
	}

	private static function purpose_label( string $purpose ): string {
		switch ( $purpose ) {
			case 'training':
				return __( 'training', 'featherweight-seo' );
			case 'search':
				return __( 'search', 'featherweight-seo' );
			case 'user':
				return __( 'fetches for a user', 'featherweight-seo' );
		}
		return $purpose;
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function text( string $key, string $label, array $o, string $css_class = 'regular-text', string $type = 'text', string $placeholder = '' ): void {
		$id = 'fwseo-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" class="<?php echo esc_attr( $css_class ); ?>" name="<?php echo esc_attr( Options::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $o[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" /></td>
		</tr>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function textarea( string $key, string $label, array $o ): void {
		$id = 'fwseo-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><textarea id="<?php echo esc_attr( $id ); ?>" class="large-text" rows="3" name="<?php echo esc_attr( Options::OPTION . '[' . $key . ']' ); ?>"><?php echo esc_textarea( (string) $o[ $key ] ); ?></textarea></td>
		</tr>
		<?php
	}

	/**
	 * @param array<string,mixed> $o
	 */
	private function checkbox( string $key, string $label, string $text, array $o ): void {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( Options::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $o[ $key ] ) ); ?> /> <?php echo esc_html( $text ); ?></label></td>
		</tr>
		<?php
	}
}
