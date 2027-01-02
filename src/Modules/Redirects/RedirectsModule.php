<?php
/**
 * Redirects, 404 log and automatic redirects for changed URLs.
 *
 * Lookups run only when WordPress has already decided the request is a
 * 404, so normal page views pay nothing.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Redirects;

use Featherweight\SEO\Admin\RedirectsPage;
use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\Options;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class RedirectsModule implements Module {

	public const CRON_HOOK = 'fwseo_prune_404';

	public function __construct( private readonly Options $options, private readonly Store $store ) {
	}

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle_404' ), 1 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this->store, 'prune_log' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			( new RedirectsPage( $this->store ) )->register();
		}
	}

	public function admin_init(): void {
		$this->store->maybe_install();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function home_path(): string {
		return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	}

	public function handle_404(): void {
		if ( ! is_404() || ! $this->store->installed() ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalised to a path and bound as a query parameter.
		$path = Path::normalize( $uri, self::home_path() );

		$redirect = $this->store->find( $path );
		if ( $redirect ) {
			$this->store->hit( $redirect['id'] );
			if ( 410 === $redirect['code'] ) {
				status_header( 410 );
				nocache_headers();
				return; // Let the theme render its 404 template with a 410 status.
			}
			$target = $redirect['target'];
			if ( '' !== $target && '/' === $target[0] ) {
				$target = home_url( $target );
			}
			if ( '' !== $target && ! Path::is_loop( $path, $target, home_url( '/' ) ) ) {
				// wp_redirect, not wp_safe_redirect: admins may point to other domains on purpose.
				wp_redirect( $target, $redirect['code'], 'Featherweight SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}
		}

		/**
		 * Filters whether a 404 on this path goes into the log.
		 *
		 * @param bool   $log  True unless the path is an asset, hidden file or scanner probe.
		 * @param string $path Normalized path.
		 */
		if ( $this->options->get( 'log_404' ) && apply_filters( 'fwseo_log_404', Path::loggable( $path ), $path ) ) {
			$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$this->store->log_404( $path, $referrer );
		}
	}

	/**
	 * Add a 301 when a published post's URL changes (slug, parent or date).
	 */
	public function on_post_updated( int $post_id, WP_Post $after, WP_Post $before ): void {
		if ( ! $this->options->get( 'redirect_slugs' ) ) {
			return;
		}
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status ) {
			return;
		}
		$type = get_post_type_object( $after->post_type );
		if ( ! $type || ! $type->public || wp_is_post_revision( $after ) ) {
			return;
		}
		$this->store->maybe_install();

		$old = (string) get_permalink( $before );
		$new = (string) get_permalink( $after );
		if ( '' === $old || '' === $new || $old === $new ) {
			return;
		}
		$home   = self::home_path();
		$source = Path::normalize( $old, $home );
		if ( '/' === $source ) {
			return;
		}
		// The new URL must not itself redirect, or visitors would loop.
		$this->store->delete_source( Path::normalize( $new, $home ) );
		// Older redirects to the previous URL now go straight to the new one.
		$this->store->retarget( $old, $new );
		$this->store->save( $source, $new, 301 );
	}
}
