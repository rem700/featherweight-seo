<?php
/**
 * Settings screen (Settings → Calmora SEO). Plain HTML form, no JavaScript.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Admin;

use Calmora\SEO\Modules\AiVisibility\Crawlers;
use Calmora\SEO\Modules\Schema\LocalBusiness;
use Calmora\SEO\Options;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const SLUG = 'calmora-seo';

	public function __construct( private readonly Options $options ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FWSEO_FILE ), array( $this, 'action_links' ) );
	}

	public function menu(): void {
		add_options_page(
			__( 'Calmora SEO', 'calmora-seo' ),
			__( 'Calmora SEO', 'calmora-seo' ),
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
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'calmora-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Module labels for the settings screen.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function module_labels(): array {
		return array(
			'meta'          => array( __( 'Meta tags', 'calmora-seo' ), __( 'Titles, meta descriptions, canonical URLs, robots directives, Open Graph and Twitter cards.', 'calmora-seo' ) ),
			'sitemap'       => array( __( 'XML sitemaps', 'calmora-seo' ), __( 'Improves the built-in WordPress sitemap: lastmod dates, noindex exclusions, fewer useless URLs.', 'calmora-seo' ) ),
			'schema'        => array( __( 'Schema.org', 'calmora-seo' ), __( 'One JSON-LD graph per page: WebSite, Organization, LocalBusiness or Person, WebPage, Article and breadcrumbs.', 'calmora-seo' ) ),
			'ai'            => array( __( 'AI visibility', 'calmora-seo' ), __( 'Serves /llms.txt and lets you block AI crawlers in robots.txt.', 'calmora-seo' ) ),
			'redirects'     => array( __( 'Redirects', 'calmora-seo' ), __( '301, 302, 307 and 410 redirects, a 404 log and automatic redirects when a URL changes. Checked only on 404 pages.', 'calmora-seo' ) ),
			'links'         => array( __( 'Internal links', 'calmora-seo' ), __( 'Suggests related posts to link to while you edit. Runs only in the editor.', 'calmora-seo' ) ),
			'import'        => array( __( 'Import', 'calmora-seo' ), __( 'Move from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO (Tools → Import SEO data, or WP-CLI).', 'calmora-seo' ) ),
			'analysis'      => array( __( 'Page analysis', 'calmora-seo' ), __( 'Checks the focus keyword, headings, text length, image alt texts and links while you edit. Runs only in the editor.', 'calmora-seo' ) ),
			'breadcrumbs'   => array( __( 'Breadcrumbs', 'calmora-seo' ), __( 'A breadcrumbs block, the [fwseo_breadcrumbs] shortcode and a template function. Loads nothing until you place one.', 'calmora-seo' ) ),
			'schema_blocks' => array( __( 'Schema blocks', 'calmora-seo' ), __( 'Editor block for FAQ, how-to, event, person, organization and article type. Needs the Schema.org module to print the structured data.', 'calmora-seo' ) ),
			'images'        => array( __( 'Image SEO', 'calmora-seo' ), __( 'Fills in missing image alt and title texts while the page is shown and adds an image sitemap. Stored content is not changed.', 'calmora-seo' ) ),
			'files'         => array( __( 'robots.txt and .htaccess', 'calmora-seo' ), __( 'Edit both files under Tools. A change to .htaccess that breaks the site is undone automatically.', 'calmora-seo' ) ),
			'indexnow'      => array( __( 'IndexNow', 'calmora-seo' ), __( 'Tells Bing, Yandex, Seznam, Naver and others about new, changed and removed pages right away. Sends page addresses to api.indexnow.org.', 'calmora-seo' ) ),
			'link_report'   => array( __( 'Link report', 'calmora-seo' ), __( 'Finds broken links and pages nothing links to (Tools → Link report). Checks links in the background by opening them, including links to other sites.', 'calmora-seo' ) ),
			'locations'     => array( __( 'Locations', 'calmora-seo' ), __( 'Several business locations (Settings → Locations) with a block and shortcode for addresses, opening hours and a map, and LocalBusiness data for each.', 'calmora-seo' ) ),
			'search_stats'  => array( __( 'Search performance', 'calmora-seo' ), __( 'Clicks and impressions per page from Google Search Console and Bing Webmaster Tools through your own accounts (Tools → Search performance). Asks Google and Bing once a day.', 'calmora-seo' ) ),
			'languages'     => array( __( 'Multilingual', 'calmora-seo' ), __( 'Works with Polylang and WPML: clean hreflang links, og:locale:alternate and translatable settings. Does nothing on single-language sites.', 'calmora-seo' ) ),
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

		foreach ( array( 'separator', 'title_home', 'title_singular', 'title_archive', 'title_search', 'title_404', 'twitter_site', 'knowledge_name', 'verify_google', 'verify_bing', 'verify_pinterest', 'breadcrumbs_separator', 'breadcrumbs_home' ) as $key ) {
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

		foreach ( array( 'title_types', 'description_types' ) as $key ) {
			$out[ $key ] = self::sanitize_templates( $input[ $key ] ?? array() );
		}

		$links          = $input['same_as'] ?? array();
		$links          = is_array( $links ) ? $links : (array) preg_split( '/\s+/', (string) $links );
		$out['same_as'] = array_values( array_unique( array_filter( array_map( static fn ( $url ): string => esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) ), $links ) ) ) );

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
			$name = self::sanitize_section( (string) $name );
			if ( '' !== $name ) {
				$out['noindex_types'][] = $name;
			}
		}

		$known           = array_keys( Crawlers::all() );
		$out['ai_block'] = array_values( array_intersect( $known, array_map( 'strval', (array) ( $input['ai_block'] ?? array() ) ) ) );

		$this->options->flush_cache();
		return $out;
	}

	/** A post type or taxonomy name, or "archive:{post type}"; '' when empty. */
	private static function sanitize_section( string $name ): string {
		$key = sanitize_key( (string) preg_replace( '/^archive:/', '', $name ) );
		return '' === $key ? '' : ( str_starts_with( $name, 'archive:' ) ? 'archive:' : '' ) . $key;
	}

	/**
	 * @param mixed $templates Section name => template.
	 * @return array<string,string> Without empty templates.
	 */
	private static function sanitize_templates( $templates ): array {
		$out = array();
		foreach ( is_array( $templates ) ? $templates : array() as $name => $template ) {
			$name     = self::sanitize_section( (string) $name );
			$template = sanitize_text_field( (string) $template );
			if ( '' !== $name && '' !== $template ) {
				$out[ $name ] = $template;
			}
		}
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
			<h1><?php esc_html_e( 'Calmora SEO', 'calmora-seo' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::SLUG ); ?>

				<h2><?php esc_html_e( 'Modules', 'calmora-seo' ); ?></h2>
				<p><?php esc_html_e( 'A disabled module loads no code at all.', 'calmora-seo' ); ?></p>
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

				<h2><?php esc_html_e( 'Titles and descriptions', 'calmora-seo' ); ?></h2>
				<p>
					<?php
					/* translators: list of template variables. */
					printf( esc_html__( 'Variables: %s', 'calmora-seo' ), '<code>%title%</code> <code>%sitename%</code> <code>%tagline%</code> <code>%sep%</code> <code>%page%</code> <code>%excerpt%</code> <code>%searchphrase%</code> <code>%author%</code> <code>%published%</code> <code>%primary_category%</code> <code>%parent_title%</code> <code>%currentmonth%</code> <code>%currentyear%</code>' );
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'separator', __( 'Separator', 'calmora-seo' ), $o, 'small-text' );
					$this->text( 'title_home', __( 'Home page title', 'calmora-seo' ), $o );
					$this->textarea( 'description_home', __( 'Home page description', 'calmora-seo' ), $o );
					$this->text( 'title_singular', __( 'Posts and pages', 'calmora-seo' ), $o );
					$this->text( 'title_archive', __( 'Archives', 'calmora-seo' ), $o );
					$this->text( 'title_search', __( 'Search results', 'calmora-seo' ), $o );
					$this->text( 'title_404', __( 'Page not found', 'calmora-seo' ), $o );
					$this->checkbox( 'noindex_date', __( 'Date archives', 'calmora-seo' ), __( 'Hide date archives from search engines (noindex)', 'calmora-seo' ), $o );
					$this->checkbox( 'noindex_author', __( 'Author archives', 'calmora-seo' ), __( 'Hide author archives from search engines (noindex)', 'calmora-seo' ), $o );
					$this->checkbox( 'noindex_paged', __( 'Page 2 and further', 'calmora-seo' ), __( 'Hide further pages of archives and the blog from search engines (noindex)', 'calmora-seo' ), $o );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Hide whole sections', 'calmora-seo' ); ?></th>
						<td>
							<?php foreach ( self::noindex_choices() as $value => $label ) : ?>
								<label style="display:block">
									<input type="checkbox" name="<?php echo esc_attr( $name . '[noindex_types][]' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, (array) $o['noindex_types'], true ) ); ?> />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Checked sections get noindex on every page and leave the sitemaps.', 'calmora-seo' ); ?></p>
						</td>
					</tr>
				</table>
				<?php $this->templates( $o ); ?>

				<h2><?php esc_html_e( 'Social and Schema.org', 'calmora-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'og_default_image', __( 'Default share image URL', 'calmora-seo' ), $o, 'large-text', 'url' );
					$this->text( 'twitter_site', __( 'X (Twitter) username', 'calmora-seo' ), $o, 'regular-text', 'text', '@example' );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Site represents', 'calmora-seo' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( $name . '[knowledge_type]' ); ?>">
								<option value="Organization" <?php selected( $o['knowledge_type'], 'Organization' ); ?>><?php esc_html_e( 'Organization', 'calmora-seo' ); ?></option>
								<option value="LocalBusiness" <?php selected( $o['knowledge_type'], 'LocalBusiness' ); ?>><?php esc_html_e( 'Local business (shop, cafe, salon…)', 'calmora-seo' ); ?></option>
								<option value="Person" <?php selected( $o['knowledge_type'], 'Person' ); ?>><?php esc_html_e( 'Person', 'calmora-seo' ); ?></option>
							</select>
						</td>
					</tr>
					<?php
					$this->text( 'knowledge_name', __( 'Organization or person name', 'calmora-seo' ), $o, 'regular-text', 'text', (string) get_bloginfo( 'name' ) );
					$this->text( 'knowledge_logo', __( 'Logo or photo URL', 'calmora-seo' ), $o, 'large-text', 'url' );
					$this->textarea( 'same_as', __( 'Social profiles', 'calmora-seo' ), array( 'same_as' => implode( "\n", (array) $o['same_as'] ) ), __( 'Full addresses, one per line. They tell search engines which profiles belong to this site.', 'calmora-seo' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Site verification', 'calmora-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'verify_google', __( 'Google Search Console code', 'calmora-seo' ), $o );
					$this->text( 'verify_bing', __( 'Bing Webmaster Tools code', 'calmora-seo' ), $o );
					$this->text( 'verify_pinterest', __( 'Pinterest code', 'calmora-seo' ), $o );
					?>
				</table>

				<h2><?php esc_html_e( 'Local business', 'calmora-seo' ); ?></h2>
				<p><?php esc_html_e( 'Used when "Site represents" is set to a local business. Add further branches under Settings → Locations.', 'calmora-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fwseo-local-subtype"><?php esc_html_e( 'Business type', 'calmora-seo' ); ?></label></th>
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
						'street'      => __( 'Street address', 'calmora-seo' ),
						'city'        => __( 'City', 'calmora-seo' ),
						'region'      => __( 'Region or state', 'calmora-seo' ),
						'postal'      => __( 'Postal code', 'calmora-seo' ),
						'country'     => __( 'Country code (e.g. UA, US, DE)', 'calmora-seo' ),
						'phone'       => __( 'Phone', 'calmora-seo' ),
						'email'       => __( 'Email', 'calmora-seo' ),
						'price_range' => __( 'Price range (e.g. $$)', 'calmora-seo' ),
						'lat'         => __( 'Latitude', 'calmora-seo' ),
						'lng'         => __( 'Longitude', 'calmora-seo' ),
					);
					foreach ( $fields as $key => $label ) :
						?>
						<tr>
							<th scope="row"><label for="fwseo-local-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td><input type="text" id="fwseo-local-<?php echo esc_attr( $key ); ?>" class="regular-text" name="<?php echo esc_attr( $name . '[local][' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $o['local'][ $key ] ); ?>" /></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="fwseo-local-hours"><?php esc_html_e( 'Opening hours', 'calmora-seo' ); ?></label></th>
						<td>
							<textarea id="fwseo-local-hours" class="large-text code" rows="4" name="<?php echo esc_attr( $name . '[local][hours]' ); ?>" placeholder="Mo-Fr 09:00-18:00&#10;Sa 10:00-16:00"><?php echo esc_textarea( (string) $o['local']['hours'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One rule per line: days (Mo Tu We Th Fr Sa Su, ranges like Mo-Fr or lists like Mo,We) and hours. Days not listed are treated as closed.', 'calmora-seo' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Breadcrumbs', 'calmora-seo' ); ?></h2>
				<p>
					<?php
					/* translators: 1: shortcode, 2: PHP code. */
					printf( esc_html__( 'Add the "SEO Breadcrumbs" block to a template or page, use the shortcode %1$s, or call %2$s in a classic theme.', 'calmora-seo' ), '<code>[fwseo_breadcrumbs]</code>', '<code>fwseo_breadcrumbs();</code>' );
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php
					$this->text( 'breadcrumbs_separator', __( 'Separator', 'calmora-seo' ), $o, 'small-text' );
					$this->text( 'breadcrumbs_home', __( 'Name of the home page', 'calmora-seo' ), $o, 'regular-text', 'text', __( 'Home', 'calmora-seo' ) );
					$this->checkbox( 'breadcrumbs_current', __( 'Current page', 'calmora-seo' ), __( 'Show the current page at the end', 'calmora-seo' ), $o );
					?>
				</table>

				<h2><?php esc_html_e( 'Sitemaps', 'calmora-seo' ); ?></h2>
				<p>
					<?php
					$sitemap = home_url( '/wp-sitemap.xml' );
					/* translators: %s: sitemap URL. */
					printf( esc_html__( 'Sitemap index: %s', 'calmora-seo' ), '<a href="' . esc_url( $sitemap ) . '">' . esc_html( $sitemap ) . '</a>' );
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php $this->checkbox( 'sitemap_users', __( 'Author sitemap', 'calmora-seo' ), __( 'Include author archives', 'calmora-seo' ), $o ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Leave out', 'calmora-seo' ); ?></th>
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

				<h2><?php esc_html_e( 'AI visibility', 'calmora-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$llms = home_url( '/llms.txt' );
					$this->checkbox( 'llms_enabled', __( 'llms.txt', 'calmora-seo' ), sprintf( /* translators: %s: URL. */ __( 'Serve a summary of the site at %s', 'calmora-seo' ), $llms ), $o );
					$this->textarea( 'llms_intro', __( 'llms.txt introduction', 'calmora-seo' ), $o );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Block AI crawlers', 'calmora-seo' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Checked crawlers get "Disallow: /" in the virtual robots.txt. Training bots collect data for models; search and user bots fetch pages to answer people, so blocking them removes the site from those answers. A physical robots.txt file overrides these rules.', 'calmora-seo' ); ?></p>
							<?php foreach ( Crawlers::all() as $agent => $info ) : ?>
								<label style="display:block">
									<input type="checkbox" name="<?php echo esc_attr( $name . '[ai_block][]' ); ?>" value="<?php echo esc_attr( $agent ); ?>" <?php checked( in_array( $agent, (array) $o['ai_block'], true ) ); ?> />
									<code><?php echo esc_html( $agent ); ?></code> — <?php echo esc_html( $info['operator'] . ', ' . self::purpose_label( $info['purpose'] ) ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Images', 'calmora-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox( 'images_alt', __( 'Alt text', 'calmora-seo' ), __( 'Fill in missing alt texts from the Media Library, a readable file name or the page title. Images marked as decorative (role="presentation") are skipped.', 'calmora-seo' ), $o );
					$this->checkbox( 'images_title', __( 'Title text', 'calmora-seo' ), __( 'Fill in missing title attributes too (shown as a tooltip)', 'calmora-seo' ), $o );
					$this->checkbox( 'images_sitemap', __( 'Image sitemap', 'calmora-seo' ), sprintf( /* translators: %s: URL. */ __( 'List images of posts and pages at %s and in robots.txt', 'calmora-seo' ), home_url( '/image-sitemap.xml' ) ), $o );
					?>
				</table>

				<?php if ( has_action( 'fwseo_settings_indexnow' ) ) : ?>
					<h2 id="fwseo-indexnow"><?php esc_html_e( 'IndexNow', 'calmora-seo' ); ?></h2>
					<p><?php esc_html_e( 'Changed addresses are sent about a minute after saving. Google does not take part in IndexNow.', 'calmora-seo' ); ?></p>
					<?php do_action( 'fwseo_settings_indexnow' ); ?>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Redirects', 'calmora-seo' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox( 'log_404', __( '404 log', 'calmora-seo' ), __( 'Record URLs that return 404 (kept for 30 days)', 'calmora-seo' ), $o );
					$this->checkbox( 'redirect_slugs', __( 'Changed URLs', 'calmora-seo' ), __( 'Add a 301 redirect automatically when a published URL changes', 'calmora-seo' ), $o );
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
			$out[ $type->name ] = 'attachment' === $type->name ? __( 'Attachment pages of media files', 'calmora-seo' ) : $type->labels->name . ' (' . $type->name . ')';
			if ( $type->has_archive ) {
				/* translators: %s: post type name. */
				$out[ 'archive:' . $type->name ] = sprintf( __( 'Archive page: %s', 'calmora-seo' ), $type->labels->name );
			}
		}
		return $out;
	}

	private static function purpose_label( string $purpose ): string {
		switch ( $purpose ) {
			case 'training':
				return __( 'training', 'calmora-seo' );
			case 'search':
				return __( 'search', 'calmora-seo' );
			case 'user':
				return __( 'fetches for a user', 'calmora-seo' );
		}
		return $purpose;
	}

	/**
	 * Title and description templates for single post types, taxonomies and archives.
	 *
	 * @param array<string,mixed> $o
	 */
	private function templates( array $o ): void {
		$titles       = (array) $o['title_types'];
		$descriptions = (array) $o['description_types'];
		$sections     = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$sections[ $type->name ] = $type->labels->name;
			if ( $type->has_archive ) {
				/* translators: %s: post type name. */
				$sections[ 'archive:' . $type->name ] = sprintf( __( 'Archive page: %s', 'calmora-seo' ), $type->labels->name );
			}
		}
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$sections[ $taxonomy->name ] = $taxonomy->labels->name;
		}
		$sections['author'] = __( 'Author archives', 'calmora-seo' );
		$sections['date']   = __( 'Date archives', 'calmora-seo' );
		// Keep templates of types that are not registered right now, such as those of a paused plugin.
		foreach ( array_keys( $titles + $descriptions ) as $name ) {
			$sections += array( $name => $name );
		}
		?>
		<details <?php echo $titles || $descriptions ? 'open' : ''; ?>>
			<summary><?php esc_html_e( 'Own templates for single content types', 'calmora-seo' ); ?></summary>
			<p><?php esc_html_e( 'Leave a field empty to use the general template above, and a description made from the text.', 'calmora-seo' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( $sections as $name => $label ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td>
							<?php
							foreach ( array(
								'title_types'       => array( __( 'Title', 'calmora-seo' ), $titles ),
								'description_types' => array( __( 'Description', 'calmora-seo' ), $descriptions ),
							) as $option => $field ) :
								?>
								<label style="display:block"><?php echo esc_html( $field[0] ); ?><br />
									<input type="text" class="large-text" name="<?php echo esc_attr( Options::OPTION . '[' . $option . '][' . $name . ']' ); ?>" value="<?php echo esc_attr( (string) ( $field[1][ $name ] ?? '' ) ); ?>" /></label>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
		</details>
		<?php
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
	private function textarea( string $key, string $label, array $o, string $help = '' ): void {
		$id = 'fwseo-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><textarea id="<?php echo esc_attr( $id ); ?>" class="large-text" rows="3" name="<?php echo esc_attr( Options::OPTION . '[' . $key . ']' ); ?>"><?php echo esc_textarea( (string) $o[ $key ] ); ?></textarea>
				<?php if ( '' !== $help ) : ?>
					<p class="description"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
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
