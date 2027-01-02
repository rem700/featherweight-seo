<?php
/**
 * Broken link monitoring and a report of orphaned pages (Tools → Link report).
 *
 * Works in the background through WP-Cron; visitors' requests are not touched.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\LinkReport;

use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\PostMeta;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class LinkReportModule implements Module {

	public const CRON_HOOK = 'fwseo_check_links';

	/** Seconds of work per WP-Cron run. */
	private const CRON_SECONDS = 25;

	public function __construct( private readonly LinkStore $store, private readonly Scanner $scanner, private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'run' ) );
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'on_delete' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			( new LinkReportPage( $this->store, $this->scanner, $this->post_meta ) )->register();
		}
	}

	public function admin_init(): void {
		$this->store->maybe_install();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	public function run(): void {
		if ( $this->store->installed() ) {
			$this->scanner->step( self::CRON_SECONDS );
		}
	}

	public function on_save( int $post_id, WP_Post $post ): void {
		if ( $this->store->installed() && ! wp_is_post_revision( $post ) && in_array( $post->post_type, Scanner::sources(), true ) ) {
			$this->scanner->read_post( $post );
		}
	}

	public function on_delete( int $post_id ): void {
		if ( $this->store->installed() ) {
			$this->store->remove_post( $post_id );
		}
	}
}
