<?php
/**
 * Tools → Redirects: manage redirects and review the 404 log. No JavaScript.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Admin;

use Featherweight\SEO\Modules\Redirects\Path;
use Featherweight\SEO\Modules\Redirects\RedirectsModule;
use Featherweight\SEO\Modules\Redirects\Store;

defined( 'ABSPATH' ) || exit;

final class RedirectsPage {

	public const SLUG = 'fwseo-redirects';

	public function __construct( private readonly Store $store ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_fwseo_redirect_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_fwseo_redirect_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_fwseo_404_clear', array( $this, 'handle_clear' ) );
	}

	public function menu(): void {
		add_management_page(
			__( 'Redirects', 'featherweight-seo' ),
			__( 'Redirects', 'featherweight-seo' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * @param array<string,string|int> $args Extra query arguments.
	 */
	private static function page_url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	private function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'featherweight-seo' ), 403 );
		}
		$this->store->maybe_install();
	}

	public function handle_save(): void {
		$this->guard();
		check_admin_referer( 'fwseo_redirect_save' );
		$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$target = isset( $_POST['target'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['target'] ) ) ) : '';
		$code   = isset( $_POST['code'] ) ? Path::valid_code( (int) $_POST['code'] ) : 301;

		$source = Path::normalize( $source, RedirectsModule::home_path() );
		if ( '' !== $target && '/' !== $target[0] ) {
			$target = esc_url_raw( $target );
		}

		$error = '';
		if ( '/' === $source ) {
			$error = 'source';
		} elseif ( 410 !== $code && '' === $target ) {
			$error = 'target';
		} elseif ( 410 !== $code && Path::is_loop( $source, '/' === $target[0] ? home_url( $target ) : $target, home_url( '/' ) ) ) {
			$error = 'loop';
		}
		if ( '' === $error ) {
			$this->store->save( $source, 410 === $code ? '' : $target, $code );
		}
		wp_safe_redirect( self::page_url( array( 'fwseo_msg' => '' === $error ? 'saved' : $error ) ) );
		exit;
	}

	public function handle_delete(): void {
		$this->guard();
		check_admin_referer( 'fwseo_redirect_delete' );
		$this->store->delete( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 );
		wp_safe_redirect( self::page_url( array( 'fwseo_msg' => 'deleted' ) ) );
		exit;
	}

	public function handle_clear(): void {
		$this->guard();
		check_admin_referer( 'fwseo_404_clear' );
		$this->store->clear_log();
		wp_safe_redirect(
			self::page_url(
				array(
					'fwseo_msg' => 'cleared',
					'tab'       => 'log',
				)
			)
		);
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->store->maybe_install();
		$tab      = isset( $_GET['tab'] ) && 'log' === $_GET['tab'] ? 'log' : 'redirects'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg      = isset( $_GET['fwseo_msg'] ) ? sanitize_key( $_GET['fwseo_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill  = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'saved'   => array( 'success', __( 'Redirect saved.', 'featherweight-seo' ) ),
			'deleted' => array( 'success', __( 'Redirect deleted.', 'featherweight-seo' ) ),
			'cleared' => array( 'success', __( '404 log cleared.', 'featherweight-seo' ) ),
			'source'  => array( 'error', __( 'Enter the old URL or path. The home page cannot be redirected here.', 'featherweight-seo' ) ),
			'target'  => array( 'error', __( 'Enter where the redirect should go.', 'featherweight-seo' ) ),
			'loop'    => array( 'error', __( 'The target is the same as the source, which would loop.', 'featherweight-seo' ) ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Redirects', 'featherweight-seo' ); ?></h1>
			<?php if ( isset( $messages[ $msg ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $msg ][1] ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( self::page_url() ); ?>" class="nav-tab <?php echo 'redirects' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Redirects', 'featherweight-seo' ); ?></a>
				<a href="<?php echo esc_url( self::page_url( array( 'tab' => 'log' ) ) ); ?>" class="nav-tab <?php echo 'log' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '404 log', 'featherweight-seo' ); ?></a>
			</nav>
			<?php
			if ( 'log' === $tab ) {
				$this->render_log();
			} else {
				$this->render_redirects( $prefill );
			}
			?>
		</div>
		<?php
	}

	private function render_redirects( string $prefill ): void {
		?>
		<h2><?php esc_html_e( 'Add redirect', 'featherweight-seo' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Redirects apply only to URLs that would otherwise return 404, so they never slow down existing pages. Saving a source that already exists replaces it.', 'featherweight-seo' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fwseo_redirect_save" />
			<?php wp_nonce_field( 'fwseo_redirect_save' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="fwseo-source"><?php esc_html_e( 'Old URL or path', 'featherweight-seo' ); ?></label></th>
					<td><input type="text" id="fwseo-source" name="source" class="large-text" value="<?php echo esc_attr( $prefill ); ?>" placeholder="/old-page" required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="fwseo-target"><?php esc_html_e( 'New URL or path', 'featherweight-seo' ); ?></label></th>
					<td><input type="text" id="fwseo-target" name="target" class="large-text" placeholder="/new-page" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="fwseo-code"><?php esc_html_e( 'Type', 'featherweight-seo' ); ?></label></th>
					<td>
						<select id="fwseo-code" name="code">
							<option value="301"><?php esc_html_e( '301 Moved permanently', 'featherweight-seo' ); ?></option>
							<option value="302"><?php esc_html_e( '302 Found (temporary)', 'featherweight-seo' ); ?></option>
							<option value="307"><?php esc_html_e( '307 Temporary redirect', 'featherweight-seo' ); ?></option>
							<option value="410"><?php esc_html_e( '410 Gone (no target)', 'featherweight-seo' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save redirect', 'featherweight-seo' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Existing redirects', 'featherweight-seo' ); ?></h2>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'From', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'To', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'Type', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'Hits', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'Last hit (UTC)', 'featherweight-seo' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php
			$rows = $this->store->list_redirects();
			if ( ! $rows ) :
				?>
				<tr><td colspan="6"><?php esc_html_e( 'No redirects yet.', 'featherweight-seo' ); ?></td></tr>
				<?php
			endif;
			foreach ( $rows as $row ) :
				$delete = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'fwseo_redirect_delete',
							'id'     => (int) $row['id'],
						),
						admin_url( 'admin-post.php' )
					),
					'fwseo_redirect_delete'
				);
				?>
				<tr>
					<td><code><?php echo esc_html( $row['source'] ); ?></code></td>
					<td><?php echo '' === $row['target'] ? '—' : '<code>' . esc_html( $row['target'] ) . '</code>'; ?></td>
					<td><?php echo esc_html( $row['code'] ); ?></td>
					<td><?php echo esc_html( $row['hits'] ); ?></td>
					<td><?php echo esc_html( (string) $row['last_hit'] ); ?></td>
					<td><a href="<?php echo esc_url( $delete ); ?>"><?php esc_html_e( 'Delete', 'featherweight-seo' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function render_log(): void {
		$rows = $this->store->list_log();
		?>
		<p class="description">
			<?php
			printf(
				/* translators: %d: number of days. */
				esc_html__( 'URLs that returned 404 in the last %d days, most frequent first.', 'featherweight-seo' ),
				(int) Store::LOG_DAYS
			);
			?>
		</p>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Path', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'Hits', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'Last seen (UTC)', 'featherweight-seo' ); ?></th>
				<th><?php esc_html_e( 'Referrer', 'featherweight-seo' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No 404s recorded.', 'featherweight-seo' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td><code><?php echo esc_html( $row['path'] ); ?></code></td>
					<td><?php echo esc_html( $row['hits'] ); ?></td>
					<td><?php echo esc_html( $row['last_seen'] ); ?></td>
					<td><?php echo esc_html( $row['referrer'] ); ?></td>
					<td><a href="<?php echo esc_url( self::page_url( array( 'source' => $row['path'] ) ) ); ?>"><?php esc_html_e( 'Redirect', 'featherweight-seo' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $rows ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fwseo_404_clear" />
				<?php wp_nonce_field( 'fwseo_404_clear' ); ?>
				<?php submit_button( __( 'Clear log', 'featherweight-seo' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>
		<?php
	}
}
