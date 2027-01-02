<?php
/**
 * Tools → Import SEO data. One button copies everything and switches the
 * other plugin off; a preview and single parts are there for those who want them. Runs in batches without JavaScript: each batch
 * is one request, and the page reloads itself until the job is done.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Admin;

use Calmora\SEO\Modules\Import\ImportModule;
use Calmora\SEO\Modules\Import\OldPlugin;
use Calmora\SEO\Modules\Import\Report;
use Calmora\SEO\Modules\Import\Runner;
use Calmora\SEO\Modules\Import\Sources\Registry;
use Calmora\SEO\Modules\Import\Sources\Source;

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
		add_management_page( __( 'Import SEO data', 'calmora-seo' ), __( 'Import SEO data', 'calmora-seo' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	private static function job_key(): string {
		return 'fwseo_import_job_' . get_current_user_id();
	}

	private static function page_url(): string {
		return admin_url( 'tools.php?page=' . self::SLUG );
	}

	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'calmora-seo' ), 403 );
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
		$mode  = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'preview';
		$parts = array_values( array_intersect( array( 'posts', 'terms', 'redirects', 'settings' ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['parts'] ?? array() ) ) ) );
		set_transient(
			self::job_key(),
			array(
				'source'    => $source,
				'parts'     => $parts,
				'dry_run'   => ! in_array( $mode, array( 'move', 'copy' ), true ),
				'switch'    => 'move' === $mode && current_user_can( 'activate_plugins' ),
				'switched'  => false,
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
			if ( ! empty( $job['switch'] ) && current_user_can( 'activate_plugins' ) ) {
				$job['switched'] = OldPlugin::deactivate( $sources[ $job['source'] ] );
			}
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
		echo '<div class="wrap"><h1>' . esc_html__( 'Import SEO data', 'calmora-seo' ) . '</h1>';
		if ( is_array( $job ) ) {
			$this->render_job( $job );
		}
		if ( ! is_array( $job ) || ( $job['done'] && empty( $job['switched'] ) ) ) {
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
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Importing from %1$s… %2$d posts processed. Keep this page open.', 'calmora-seo' ), $label, $job['report']['posts_scanned'] ) ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $step ) . '">' . esc_html__( 'Continue', 'calmora-seo' ) . '</a></p></div>';
			return;
		}
		$switched = ! empty( $job['switched'] );
		if ( $job['dry_run'] ) {
			/* translators: %s: source plugin. */
			$title = sprintf( __( 'Preview of the import from %s: nothing was changed', 'calmora-seo' ), $label );
		} elseif ( $switched ) {
			/* translators: %s: source plugin. */
			$title = sprintf( __( 'Done. The site now runs on Calmora SEO, and %s is deactivated.', 'calmora-seo' ), $label );
		} else {
			/* translators: %s: source plugin. */
			$title = sprintf( __( 'Import from %s finished', 'calmora-seo' ), $label );
		}
		echo '<div class="notice notice-success"><p><strong>' . esc_html( $title ) . '</strong></p>';
		self::list_lines( Report::lines( $job['report'], (bool) $job['dry_run'] ) );
		echo '</div>';

		$warnings = Report::warnings( $job['report'] );
		if ( $warnings ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Worth a look', 'calmora-seo' ) . '</strong></p>';
			self::list_lines( $warnings );
			echo '</div>';
		}
		if ( $switched ) {
			/* translators: %s: source plugin. */
			echo '<p>' . esc_html( sprintf( __( 'Nothing of %s was deleted. To go back, activate it again on the Plugins screen and deactivate Calmora SEO. Delete it only when you are happy with the result.', 'calmora-seo' ), $label ) ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'View the site', 'calmora-seo' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( admin_url( 'options-general.php?page=' . SettingsPage::SLUG ) ) . '">' . esc_html__( 'Check the settings', 'calmora-seo' ) . '</a></p>';
		}
	}

	/**
	 * @param string[] $lines
	 */
	private static function list_lines( array $lines ): void {
		echo '<ul style="list-style:disc;padding-left:20px">';
		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
	}

	/** What was found, e.g. "Rank Math (active): 120 posts, 14 terms, 5 redirects". */
	private static function summary( Source $source ): string {
		$limit = 1000000;
		$label = array() !== OldPlugin::active_files( $source ) || OldPlugin::network_active( $source )
			/* translators: %s: plugin name. */
			? sprintf( __( '%s (active)', 'calmora-seo' ), $source->label() )
			: $source->label();
		return sprintf(
			/* translators: 1: plugin name, 2: number of posts, 3: number of terms, 4: number of redirects. */
			__( '%1$s. Posts and pages with SEO data: %2$s, categories and tags: %3$s, redirects: %4$s.', 'calmora-seo' ),
			$label,
			number_format_i18n( count( $source->post_ids( 0, $limit ) ) ),
			number_format_i18n( count( $source->term_ids( 0, $limit ) ) ),
			number_format_i18n( count( $source->redirects() ) )
		);
	}

	private function render_form(): void {
		$detected = array_values( $this->sources->detected() );
		if ( ! $detected ) {
			echo '<p>' . esc_html__( 'No data from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO was found in this database.', 'calmora-seo' ) . '</p>';
			return;
		}
		$active = array_filter( $detected, static fn ( Source $source ): bool => array() !== OldPlugin::active_files( $source ) );
		$move   = $active && current_user_can( 'activate_plugins' );
		$parts  = array(
			'posts'     => __( 'Posts and pages: titles, descriptions, canonical URLs, noindex, social fields, focus keywords', 'calmora-seo' ),
			'terms'     => __( 'Categories, tags and custom taxonomies', 'calmora-seo' ),
			'redirects' => __( 'Redirects', 'calmora-seo' ),
			'settings'  => __( 'Settings: title templates, sections hidden from search, organization, social profiles, verification codes', 'calmora-seo' ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fwseo_import_start" />
			<?php wp_nonce_field( 'fwseo_import_start' ); ?>
			<h2><?php esc_html_e( 'Found on this site', 'calmora-seo' ); ?></h2>
			<?php if ( 1 === count( $detected ) ) : ?>
				<p><input type="hidden" name="source" value="<?php echo esc_attr( $detected[0]->id() ); ?>" /><?php echo esc_html( self::summary( $detected[0] ) ); ?></p>
			<?php else : ?>
				<p>
					<?php foreach ( $detected as $i => $source ) : ?>
						<label style="display:block"><input type="radio" name="source" value="<?php echo esc_attr( $source->id() ); ?>" <?php checked( 0, $i ); ?> /> <?php echo esc_html( self::summary( $source ) ); ?></label>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
			<p><?php esc_html_e( 'Calmora SEO copies this data. Values you already set here are kept, and nothing of the other plugin is changed or deleted, so you can switch back at any time.', 'calmora-seo' ); ?></p>
			<p class="submit">
				<?php if ( $move ) : ?>
					<button type="submit" name="mode" value="move" class="button button-primary button-hero">
						<?php
						echo esc_html(
							1 === count( $detected )
								/* translators: %s: plugin name. */
								? sprintf( __( 'Import and deactivate %s', 'calmora-seo' ), $detected[0]->label() )
								: __( 'Import and deactivate the other plugin', 'calmora-seo' )
						);
						?>
					</button>
				<?php else : ?>
					<button type="submit" name="mode" value="copy" class="button button-primary button-hero"><?php esc_html_e( 'Import', 'calmora-seo' ); ?></button>
				<?php endif; ?>
				<button type="submit" name="mode" value="preview" class="button button-hero"><?php esc_html_e( 'Preview without changes', 'calmora-seo' ); ?></button>
			</p>
			<?php if ( array_filter( $detected, array( OldPlugin::class, 'network_active' ) ) ) : ?>
				<p><?php esc_html_e( 'The other plugin is active for the whole network. Deactivate it in the network admin after the import.', 'calmora-seo' ); ?></p>
			<?php endif; ?>
			<details>
				<summary><?php esc_html_e( 'More options', 'calmora-seo' ); ?></summary>
				<p>
					<?php foreach ( $parts as $part => $text ) : ?>
						<label style="display:block"><input type="checkbox" name="parts[]" value="<?php echo esc_attr( $part ); ?>" checked /> <?php echo esc_html( $text ); ?></label>
					<?php endforeach; ?>
				</p>
				<p><label><input type="checkbox" name="overwrite" value="1" /> <?php esc_html_e( 'Overwrite values already set in Calmora SEO', 'calmora-seo' ); ?></label></p>
				<?php if ( $move ) : ?>
					<p><button type="submit" name="mode" value="copy" class="button"><?php esc_html_e( 'Import and keep the other plugin active', 'calmora-seo' ); ?></button></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Very large site? Use WP-CLI: wp fwseo import --switch', 'calmora-seo' ); ?></p>
			</details>
		</form>
		<?php
	}
}
