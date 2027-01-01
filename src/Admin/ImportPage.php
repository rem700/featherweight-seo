<?php
/**
 * Tools → Import SEO data. Runs in batches without JavaScript: each batch
 * is one request, and the page reloads itself until the job is done.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Admin;

use Featherweight\SEO\Modules\Import\ImportModule;
use Featherweight\SEO\Modules\Import\Report;
use Featherweight\SEO\Modules\Import\Runner;
use Featherweight\SEO\Modules\Import\Sources\Registry;

defined( 'ABSPATH' ) || exit;

final class ImportPage {

	public const SLUG = 'fwseo-import';

	public function __construct( private readonly Registry $sources, private readonly Runner $runner ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_fwseo_import_start', array( $this, 'start' ) );
		add_action( 'admin_post_fwseo_import_step', array( $this, 'step' ) );
	}

	public function menu(): void {
		add_management_page( __( 'Import SEO data', 'featherweight-seo' ), __( 'Import SEO data', 'featherweight-seo' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	private static function job_key(): string {
		return 'fwseo_import_job_' . get_current_user_id();
	}

	private static function page_url(): string {
		return admin_url( 'tools.php?page=' . self::SLUG );
	}

	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'featherweight-seo' ), 403 );
		}
	}

	public function start(): void {
		self::guard();
		check_admin_referer( 'fwseo_import_start' );
		$sources = $this->sources->all();
		$source  = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		if ( ! isset( $sources[ $source ] ) ) {
			wp_safe_redirect( self::page_url() );
			exit;
		}
		$parts = array_values( array_intersect( array( 'posts', 'terms', 'redirects', 'settings' ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['parts'] ?? array() ) ) ) );
		set_transient(
			self::job_key(),
			array(
				'source'    => $source,
				'parts'     => $parts,
				'dry_run'   => isset( $_POST['dry_run'] ),
				'overwrite' => ! empty( $_POST['overwrite'] ),
				'after'     => 0,
				'phase'     => 'posts',
				'started'   => false,
				'done'      => false,
				'report'    => Report::start(),
			),
			DAY_IN_SECONDS
		);
		wp_safe_redirect( self::page_url() );
		exit;
	}

	public function step(): void {
		self::guard();
		check_admin_referer( 'fwseo_import_step' );
		$job     = get_transient( self::job_key() );
		$sources = $this->sources->all();
		if ( ! is_array( $job ) || $job['done'] || ! isset( $sources[ $job['source'] ] ) ) {
			wp_safe_redirect( self::page_url() );
			exit;
		}
		$importer = $this->runner->importer( $sources[ $job['source'] ], (bool) $job['dry_run'], (bool) $job['overwrite'] );
		$report   = $job['report'];
		if ( ! $job['started'] ) {
			if ( in_array( 'settings', $job['parts'], true ) ) {
				$importer->settings( $report );
			}
			if ( in_array( 'redirects', $job['parts'], true ) ) {
				$importer->redirects( $report );
			}
			$job['started'] = true;
		}
		$phase = (string) ( $job['phase'] ?? 'posts' );
		$next  = null;
		if ( 'posts' === $phase && in_array( 'posts', $job['parts'], true ) ) {
			$next = $importer->posts_batch( (int) $job['after'], ImportModule::BATCH, $report );
		} elseif ( 'terms' === $phase && in_array( 'terms', $job['parts'], true ) ) {
			$next = $importer->terms_batch( (int) $job['after'], ImportModule::BATCH, $report );
		}
		if ( null === $next && 'posts' === $phase ) {
			// Posts finished: continue with terms from the start.
			$phase = 'terms';
			$next  = 0;
		} elseif ( null === $next ) {
			$phase = 'done';
		}

		$job['report'] = $report;
		$job['phase']  = $phase;
		$job['after']  = (int) $next;
		$job['done']   = 'done' === $phase;
		if ( $job['done'] && ! $job['dry_run'] ) {
			$this->runner->finish();
		}
		set_transient( self::job_key(), $job, DAY_IN_SECONDS );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$job = get_transient( self::job_key() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Import SEO data', 'featherweight-seo' ) . '</h1>';
		if ( is_array( $job ) ) {
			$this->render_job( $job );
		}
		if ( ! is_array( $job ) || $job['done'] ) {
			$this->render_form();
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $job
	 */
	private function render_job( array $job ): void {
		$sources = $this->sources->all();
		$label   = isset( $sources[ $job['source'] ] ) ? $sources[ $job['source'] ]->label() : $job['source'];
		if ( ! $job['done'] ) {
			$step = wp_nonce_url( admin_url( 'admin-post.php?action=fwseo_import_step' ), 'fwseo_import_step' );
			// Reload into the next batch; works without JavaScript.
			echo '<meta http-equiv="refresh" content="0;url=' . esc_url( $step ) . '">';
			/* translators: 1: source plugin, 2: posts processed. */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Importing from %1$s… %2$d posts processed. Keep this page open.', 'featherweight-seo' ), $label, $job['report']['posts_scanned'] ) ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $step ) . '">' . esc_html__( 'Continue', 'featherweight-seo' ) . '</a></p></div>';
			return;
		}
		$title = $job['dry_run']
			/* translators: %s: source plugin. */
			? sprintf( __( 'Dry run from %s: nothing was changed', 'featherweight-seo' ), $label )
			/* translators: %s: source plugin. */
			: sprintf( __( 'Import from %s finished', 'featherweight-seo' ), $label );
		echo '<div class="notice notice-success"><p><strong>' . esc_html( $title ) . '</strong></p><ul style="list-style:disc;padding-left:20px">';
		foreach ( Report::lines( $job['report'], (bool) $job['dry_run'] ) as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul></div>';
	}

	private function render_form(): void {
		$detected = array_filter(
			$this->sources->all(),
			static function ( $source ): bool {
				return $source->detected();
			}
		);
		if ( ! $detected ) {
			echo '<p>' . esc_html__( 'No data from Yoast SEO, Rank Math, All in One SEO or SEOPress was found in this database.', 'featherweight-seo' ) . '</p>';
			return;
		}
		?>
		<p><?php esc_html_e( 'Copies titles, descriptions, canonical URLs, noindex/nofollow for posts and terms, redirects and organization settings. The other plugin\'s data is never changed or deleted, so you can import again or switch back. Start with a dry run to see what would change.', 'featherweight-seo' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fwseo_import_start" />
			<?php wp_nonce_field( 'fwseo_import_start' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Import from', 'featherweight-seo' ); ?></th>
					<td>
						<?php foreach ( array_values( $detected ) as $i => $source ) : ?>
							<label style="display:block"><input type="radio" name="source" value="<?php echo esc_attr( $source->id() ); ?>" <?php checked( 0, $i ); ?> /> <?php echo esc_html( $source->label() ); ?></label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'What to import', 'featherweight-seo' ); ?></th>
					<td>
						<label style="display:block"><input type="checkbox" name="parts[]" value="posts" checked /> <?php esc_html_e( 'Post and page SEO fields', 'featherweight-seo' ); ?></label>
						<label style="display:block"><input type="checkbox" name="parts[]" value="terms" checked /> <?php esc_html_e( 'Category, tag and custom taxonomy SEO fields', 'featherweight-seo' ); ?></label>
						<label style="display:block"><input type="checkbox" name="parts[]" value="redirects" checked /> <?php esc_html_e( 'Redirects', 'featherweight-seo' ); ?></label>
						<label style="display:block"><input type="checkbox" name="parts[]" value="settings" checked /> <?php esc_html_e( 'Organization and social settings', 'featherweight-seo' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Existing values', 'featherweight-seo' ); ?></th>
					<td><label><input type="checkbox" name="overwrite" value="1" /> <?php esc_html_e( 'Overwrite values already set in Featherweight SEO', 'featherweight-seo' ); ?></label></td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" name="dry_run" value="1" class="button button-primary"><?php esc_html_e( 'Dry run', 'featherweight-seo' ); ?></button>
				<button type="submit" class="button"><?php esc_html_e( 'Import', 'featherweight-seo' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( 'Large sites: the import runs in batches of 200 posts. You can also run it with WP-CLI: wp fwseo import yoast --dry-run', 'featherweight-seo' ); ?></p>
		</form>
		<?php
	}
}
