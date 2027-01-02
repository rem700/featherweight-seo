<?php
/**
 * Tools → Link report: broken links and orphaned pages. No JavaScript.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\LinkReport;

use Featherweight\SEO\PostMeta;
use Featherweight\SEO\Support\Text;

defined( 'ABSPATH' ) || exit;

final class LinkReportPage {

	public const SLUG = 'fwseo-links-report';

	private const LIMIT = 200;

	/** Seconds of work per page load during a manual scan. */
	private const STEP_SECONDS = 10;

	public function __construct( private readonly LinkStore $store, private readonly Scanner $scanner, private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_fwseo_links_scan', array( $this, 'start' ) );
		add_action( 'admin_post_fwseo_links_step', array( $this, 'step' ) );
		add_action( 'admin_post_fwseo_links_recheck', array( $this, 'recheck' ) );
	}

	public function menu(): void {
		$title = __( 'Link report', 'featherweight-seo' );
		add_management_page( $title, $title, 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * @param array<string,string> $args
	 */
	private static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'tools.php' ) );
	}

	private static function action_url( string $action, string $query = '' ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . $query ), $action );
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'featherweight-seo' ), 403 );
		}
		check_admin_referer( $action );
	}

	public function start(): void {
		self::guard( 'fwseo_links_scan' );
		$this->store->maybe_install();
		$this->scanner->restart();
		wp_safe_redirect( self::url( array( 'scan' => '1' ) ) );
		exit;
	}

	public function step(): void {
		self::guard( 'fwseo_links_step' );
		$this->scanner->step( self::STEP_SECONDS );
		wp_safe_redirect( self::url( $this->scanner->finished() ? array() : array( 'scan' => '1' ) ) );
		exit;
	}

	public function recheck(): void {
		self::guard( 'fwseo_links_recheck' );
		$hash = isset( $_GET['link'] ) ? sanitize_key( wp_unslash( $_GET['link'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked in guard().
		if ( '' !== $hash ) {
			$this->store->reset( $hash );
			$this->scanner->step( 1 ); // Unchecked links come first, so this one is checked now.
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$orphans = isset( $_GET['view'] ) && 'orphans' === $_GET['view']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch.
		echo '<div class="wrap"><h1>' . esc_html__( 'Link report', 'featherweight-seo' ) . '</h1>';
		$this->render_status();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( array(
			''        => __( 'Broken links', 'featherweight-seo' ),
			'orphans' => __( 'Orphaned pages', 'featherweight-seo' ),
		) as $view => $label ) {
			$active = ( 'orphans' === $view ) === $orphans;
			echo '<a class="nav-tab' . ( $active ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( '' === $view ? array() : array( 'view' => $view ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( $orphans ) {
			$this->render_orphans();
		} else {
			$this->render_broken();
		}
		echo '</div>';
	}

	private function render_status(): void {
		$state  = $this->scanner->state();
		$totals = $this->store->totals();
		$left   = $this->store->unchecked();
		if ( isset( $_GET['scan'] ) && ! $this->scanner->finished() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The step itself is protected by a nonce.
			$step = self::action_url( 'fwseo_links_step' );
			// Reload into the next step; works without JavaScript.
			echo '<meta http-equiv="refresh" content="0;url=' . esc_url( $step ) . '">';
			/* translators: 1: links found, 2: links not checked yet. */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Scanning… Links found: %1$d, still to check: %2$d. You can close this page: the scan continues in the background, only slower.', 'featherweight-seo' ), $totals['links'], $left ) ) . '</p></div>';
			return;
		}
		if ( $state['done'] ) {
			/* translators: 1: number of links, 2: broken links, 3: links not checked yet. */
			echo '<p>' . esc_html( sprintf( __( 'Different links: %1$d, broken: %2$d, waiting for a check: %3$d. New and changed posts are checked within about an hour, all links every two weeks.', 'featherweight-seo' ), $totals['links'], $totals['broken'], $left ) ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'The site has not been scanned completely yet. The scan runs in the background every hour; start it here to get the report now.', 'featherweight-seo' ) . '</p>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self::action_url( 'fwseo_links_scan' ) ) . '">' . esc_html__( 'Scan now', 'featherweight-seo' ) . '</a></p>';
	}

	private function render_broken(): void {
		$rows = $this->store->broken( self::LIMIT );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No broken links found.', 'featherweight-seo' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Addresses that answer "not found", or whose server failed twice in a row. Sites that refuse automatic checks are not listed.', 'featherweight-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Broken address', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'Problem', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'Found in', 'featherweight-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$status = (int) $row['status'];
			/* translators: %d: HTTP status code. */
			$problem = $status ? sprintf( __( 'Error %d', 'featherweight-seo' ), $status ) : __( 'No answer', 'featherweight-seo' );
			echo '<tr><td style="overflow-wrap:anywhere"><a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $row['url'] ) . '</a></td><td>' . esc_html( $problem ) . '</td><td>';
			self::post_link( (int) $row['post_id'] );
			echo '</td><td><a href="' . esc_url( self::action_url( 'fwseo_links_recheck', '&link=' . $row['hash'] ) ) . '">' . esc_html__( 'Check again', 'featherweight-seo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		self::limit_note( count( $rows ) );
	}

	private function render_orphans(): void {
		if ( ! $this->scanner->state()['done'] ) {
			echo '<p>' . esc_html__( 'The list appears after the first complete scan.', 'featherweight-seo' ) . '</p>';
			return;
		}
		$ids = $this->orphans();
		if ( ! $ids ) {
			echo '<p>' . esc_html__( 'Every published page is linked from another page or a menu.', 'featherweight-seo' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'No text or menu on the site links to these pages, so visitors and search engines find them only through archives and the sitemap. Add a link from a related page, or remove pages nobody needs.', 'featherweight-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'Type', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'Published', 'featherweight-seo' ) . '</th></tr></thead><tbody>';
		_prime_post_caches( $ids, false, false );
		foreach ( $ids as $id ) {
			$type = get_post_type_object( (string) get_post_type( $id ) );
			echo '<tr><td>';
			self::post_link( $id );
			echo ' <a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html__( 'View', 'featherweight-seo' ) . '</a></td><td>' . esc_html( $type ? $type->labels->singular_name : '' ) . '</td><td>' . esc_html( (string) get_the_date( '', $id ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		self::limit_note( count( $ids ) );
	}

	/**
	 * @return int[]
	 */
	public function orphans(): array {
		$exclude = array_merge(
			$this->store->menu_targets(),
			$this->post_meta->noindex_ids(),
			array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ), (int) get_option( 'wp_page_for_privacy_policy' ) )
		);

		/**
		 * Filters post IDs left out of the orphaned pages report.
		 *
		 * @param int[] $exclude
		 */
		$exclude = array_map( 'intval', (array) apply_filters( 'fwseo_orphans_exclude', array_values( array_unique( $exclude ) ) ) );
		return $this->store->orphans( Scanner::public_types(), $exclude, self::LIMIT );
	}

	private static function post_link( int $post_id ): void {
		$title = Text::plain( get_the_title( $post_id ) );
		$title = '' === $title ? '#' . $post_id : $title;
		$edit  = get_edit_post_link( $post_id );
		echo $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	private static function limit_note( int $count ): void {
		if ( $count >= self::LIMIT ) {
			/* translators: %d: number of rows. */
			echo '<p>' . esc_html( sprintf( __( 'Only the first %d are shown.', 'featherweight-seo' ), self::LIMIT ) ) . '</p>';
		}
	}
}
