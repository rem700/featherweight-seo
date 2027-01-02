<?php
/**
 * Tools → Search performance. No JavaScript.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

use Featherweight\SEO\Support\Text;

defined( 'ABSPATH' ) || exit;

final class SearchStatsPage {

	public const SLUG = 'fwseo-search-stats';

	private const PER_PAGE = 50;

	public function __construct( private readonly Accounts $accounts, private readonly Google $google, private readonly Report $report ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		foreach ( array( 'save', 'connect', 'callback', 'disconnect', 'refresh' ) as $action ) {
			$hook = in_array( $action, array( 'connect', 'callback', 'disconnect' ), true ) ? 'fwseo_google_' : 'fwseo_search_';
			add_action( 'admin_post_' . $hook . $action, array( $this, $action ) );
		}
	}

	public function menu(): void {
		$title = __( 'Search performance', 'featherweight-seo' );
		add_management_page( $title, $title, 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * @param array<string,string> $args
	 */
	private static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'tools.php' ) );
	}

	private static function guard( string $action, string $field = '_wpnonce' ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'featherweight-seo' ), 403 );
		}
		check_admin_referer( $action, $field );
	}

	private static function back( string $view = '', string $error = '' ): never {
		if ( '' !== $error ) {
			set_transient( 'fwseo_search_error', $error, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::url( '' === $view ? array() : array( 'view' => $view ) ) );
		exit;
	}

	public function save(): void {
		self::guard( 'fwseo_search_save' );
		$values = array();
		foreach ( array( 'google_id', 'google_secret', 'bing_key' ) as $key ) {
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
			if ( '' !== $value && ! $this->accounts->is_constant( $key ) ) {
				$values[ $key ] = $value; // An empty field keeps the saved value.
			}
		}
		if ( ! empty( $_POST['bing_remove'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
			$values['bing_key'] = '';
		}
		if ( isset( $values['google_id'] ) && $values['google_id'] !== $this->accounts->get( 'google_id' ) ) {
			$values['google_refresh'] = ''; // The old permission belongs to another client.
		}
		$this->accounts->save( $values );
		if ( isset( $values['bing_key'] ) ) {
			$this->report->refresh();
		}
		self::back( 'accounts' );
	}

	public function connect(): void {
		self::guard( 'fwseo_google_connect' );
		wp_redirect( $this->google->auth_url( wp_create_nonce( 'fwseo_google_callback' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google's consent page.
		exit;
	}

	public function callback(): void {
		self::guard( 'fwseo_google_callback', 'state' );
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked in guard().
		if ( '' === $code ) {
			self::back( 'accounts', __( 'Access was not given.', 'featherweight-seo' ) );
		}
		try {
			$this->google->connect( $code );
		} catch ( \RuntimeException $e ) {
			self::back( 'accounts', $e->getMessage() );
		}
		$this->report->refresh();
		self::back();
	}

	public function disconnect(): void {
		self::guard( 'fwseo_google_disconnect' );
		$this->google->disconnect();
		$this->report->refresh();
		self::back( 'accounts' );
	}

	public function refresh(): void {
		self::guard( 'fwseo_search_refresh' );
		$this->report->refresh();
		self::back();
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$accounts = ! $this->accounts->connected() || ( isset( $_GET['view'] ) && 'accounts' === $_GET['view'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch.
		echo '<div class="wrap"><h1>' . esc_html__( 'Search performance', 'featherweight-seo' ) . '</h1><nav class="nav-tab-wrapper">';
		foreach ( array(
			''         => __( 'Pages', 'featherweight-seo' ),
			'accounts' => __( 'Accounts', 'featherweight-seo' ),
		) as $view => $label ) {
			echo '<a class="nav-tab' . ( ( 'accounts' === $view ) === $accounts ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( '' === $view ? array() : array( 'view' => $view ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		$error = (string) get_transient( 'fwseo_search_error' );
		if ( '' !== $error ) {
			delete_transient( 'fwseo_search_error' );
			self::error( $error );
		}
		$report = $this->report->get();
		foreach ( $report['errors'] as $source => $message ) {
			self::error( ( 'google' === $source ? 'Google' : 'Bing' ) . ': ' . $message );
		}
		if ( $accounts ) {
			$this->render_accounts();
		} else {
			$this->render_pages( $report );
		}
		echo '</div>';
	}

	private static function error( string $message ): void {
		echo '<div class="notice notice-error inline"><p>' . esc_html( wp_specialchars_decode( $message, ENT_QUOTES ) ) . '</p></div>';
	}

	/**
	 * @param array{time:int,google:array<string,array{0:int,1:int,2:float}>,bing:array<string,array{0:int,1:int,2:float}>,errors:array<string,string>} $report
	 */
	private function render_pages( array $report ): void {
		$engines = array_filter(
			array(
				'google' => $this->accounts->google_connected() ? 'Google' : '',
				'bing'   => '' !== $this->accounts->get( 'bing_key' ) ? 'Bing' : '',
			)
		);
		$metrics = array(
			'clicks'      => __( 'clicks', 'featherweight-seo' ),
			'impressions' => __( 'impressions', 'featherweight-seo' ),
			'ctr'         => __( 'click rate', 'featherweight-seo' ),
			'position'    => __( 'position', 'featherweight-seo' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view arguments.
		$order  = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		if ( ! preg_match( '/^(google|bing)_(clicks|impressions|position)$/', $order ) ) {
			$order = array_key_first( $engines ) . '_clicks';
		}
		$rows = Rows::table( $report['google'], $report['bing'], $order );

		echo '<p>';
		foreach ( $engines as $engine => $name ) {
			/* translators: 1: Google or Bing, 2: number of clicks, 3: number of impressions. */
			echo '<strong>' . esc_html( sprintf( __( '%1$s: %2$s clicks, %3$s impressions.', 'featherweight-seo' ), $name, number_format_i18n( array_sum( array_column( $rows, $engine . '_clicks' ) ) ), number_format_i18n( array_sum( array_column( $rows, $engine . '_impressions' ) ) ) ) ) . '</strong> ';
		}
		/* translators: %s: date and time. */
		echo esc_html__( 'Last 28 days for which data is available.', 'featherweight-seo' ) . ' ' . esc_html( sprintf( __( 'Loaded %s, then once a day.', 'featherweight-seo' ), $report['time'] ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $report['time'] ) : '—' ) );
		echo ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fwseo_search_refresh' ), 'fwseo_search_refresh' ) ) . '">' . esc_html__( 'Load now', 'featherweight-seo' ) . '</a></p>';

		echo '<form method="get"><p class="search-box"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><label class="screen-reader-text" for="fwseo-search-page">' . esc_html__( 'Address contains', 'featherweight-seo' ) . '</label><input type="search" id="fwseo-search-page" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Address contains', 'featherweight-seo' ) . '" /> <button class="button">' . esc_html__( 'Filter', 'featherweight-seo' ) . '</button></p></form>';
		if ( '' !== $search ) {
			$rows = array_filter( $rows, static fn( $page ): bool => false !== stripos( rawurldecode( (string) $page ), $search ), ARRAY_FILTER_USE_KEY );
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No data yet.', 'featherweight-seo' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr><th style="width:35%">' . esc_html__( 'Page', 'featherweight-seo' ) . '</th>';
		foreach ( $engines as $engine => $name ) {
			foreach ( $metrics as $metric => $label ) {
				$column = $engine . '_' . $metric;
				$label  = esc_html( $name . ': ' . $label );
				if ( $column === $order ) {
					$label .= ' ' . ( 'position' === $metric ? '▲' : '▼' );
				} elseif ( 'ctr' !== $metric ) {
					$label = '<a href="' . esc_url( self::url( array_filter( array( 'order' => $column, 's' => rawurlencode( $search ) ) ) ) ) . '">' . $label . '</a>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				}
				echo '<th>' . $label . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			}
		}
		echo '</tr></thead><tbody>';
		$origin = (string) preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url( '/' ) );
		foreach ( array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE, true ) as $page => $row ) {
			$id   = url_to_postid( $origin . $page );
			$edit = $id ? get_edit_post_link( $id ) : null;
			echo '<tr><td style="overflow-wrap:anywhere"><a href="' . esc_url( $origin . $page ) . '">' . esc_html( rawurldecode( (string) $page ) ) . '</a>';
			if ( $edit ) {
				echo '<br /><a href="' . esc_url( $edit ) . '">' . esc_html( Text::plain( get_the_title( $id ) ) ) . '</a>';
			}
			echo '</td>';
			foreach ( array_keys( $engines ) as $engine ) {
				$clicks      = (int) $row[ $engine . '_clicks' ];
				$impressions = (int) $row[ $engine . '_impressions' ];
				$position    = (float) $row[ $engine . '_position' ];
				foreach ( array( number_format_i18n( $clicks ), number_format_i18n( $impressions ), $impressions ? number_format_i18n( 100 * $clicks / $impressions, 1 ) . '%' : '—', $position > 0 ? number_format_i18n( $position, 1 ) : '—' ) as $cell ) {
					echo '<td>' . esc_html( $cell ) . '</td>';
				}
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $paged,
				'total'   => (int) ceil( count( $rows ) / self::PER_PAGE ),
			)
		);
		if ( $links ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
		}
	}

	private function render_accounts(): void {
		echo '<p>' . esc_html__( 'The numbers come straight from your own accounts to this site. Nothing passes through the plugin author.', 'featherweight-seo' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fwseo_search_save" />';
		wp_nonce_field( 'fwseo_search_save' );

		echo '<h2>Google Search Console</h2>';
		if ( $this->accounts->google_connected() ) {
			/* translators: %s: Search Console property. */
			echo '<p>' . esc_html( sprintf( __( 'Connected: %s', 'featherweight-seo' ), $this->accounts->get( 'google_property' ) ) ) . ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fwseo_google_disconnect' ), 'fwseo_google_disconnect' ) ) . '">' . esc_html__( 'Disconnect', 'featherweight-seo' ) . '</a></p>';
		} else {
			echo '<ol><li>' . wp_kses_post( __( 'In <a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com">Google Cloud</a> create a free project and enable the Google Search Console API.', 'featherweight-seo' ) ) . '</li><li>' . esc_html__( 'Fill in the OAuth consent screen (type External) and set its publishing status to "In production". In "Testing" Google ends the connection after 7 days. Google will warn that the app is not verified; it is your own app, so you can continue.', 'featherweight-seo' ) . '</li><li>' . esc_html__( 'Create an OAuth client of the type "Web application" with this authorized redirect URI:', 'featherweight-seo' ) . ' <code>' . esc_html( Google::redirect_uri() ) . '</code></li><li>' . esc_html__( 'Save the client ID and secret here, then press "Connect Google".', 'featherweight-seo' ) . '</li></ol>';
		}
		echo '<table class="form-table" role="presentation">';
		$this->field( 'google_id', __( 'Client ID', 'featherweight-seo' ), 'text' );
		$this->field( 'google_secret', __( 'Client secret', 'featherweight-seo' ), 'password' );
		echo '</table>';
		if ( $this->accounts->google_ready() && ! $this->accounts->google_connected() ) {
			echo '<p><a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fwseo_google_connect' ), 'fwseo_google_connect' ) ) . '">' . esc_html__( 'Connect Google', 'featherweight-seo' ) . '</a></p>';
		}

		echo '<h2>Bing Webmaster Tools</h2><p>' . wp_kses_post( __( 'Create an API key in <a href="https://www.bing.com/webmasters">Bing Webmaster Tools</a> under Settings → API access. The site must be verified there.', 'featherweight-seo' ) ) . '</p><table class="form-table" role="presentation">';
		$this->field( 'bing_key', __( 'API key', 'featherweight-seo' ), 'password' );
		if ( '' !== $this->accounts->get( 'bing_key' ) && ! $this->accounts->is_constant( 'bing_key' ) ) {
			echo '<tr><th></th><td><label><input type="checkbox" name="bing_remove" value="1" /> ' . esc_html__( 'Remove the saved key', 'featherweight-seo' ) . '</label></td></tr>';
		}
		echo '</table>';
		submit_button();
		echo '</form>';
	}

	private function field( string $key, string $label, string $type ): void {
		$value    = $this->accounts->get( $key );
		$constant = $this->accounts->is_constant( $key );
		echo '<tr><th scope="row"><label for="fwseo-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( $constant ) {
			echo esc_html__( 'Set in wp-config.php.', 'featherweight-seo' );
		} else {
			echo '<input class="regular-text" autocomplete="off" type="' . esc_attr( $type ) . '" id="fwseo-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( 'text' === $type ? $value : '' ) . '" placeholder="' . esc_attr( '' !== $value ? __( 'Saved. Type to replace.', 'featherweight-seo' ) : '' ) . '" />';
		}
		echo '</td></tr>';
	}
}
