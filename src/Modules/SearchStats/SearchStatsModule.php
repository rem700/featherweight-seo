<?php
/**
 * Clicks and impressions per page from Search Console and Bing Webmaster
 * Tools, through the site owner's own accounts.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\SearchStats;

use Featherweight\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class SearchStatsModule implements Module {

	public const CRON_HOOK = 'fwseo_search_stats';

	public function __construct( private readonly Accounts $accounts, private readonly Google $google, private readonly Report $report ) {
	}

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this->report, 'refresh' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'schedule' ) );
			( new SearchStatsPage( $this->accounts, $this->google, $this->report ) )->register();
		}
	}

	/** Once a day while an account is connected. */
	public function schedule(): void {
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $this->accounts->connected() && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON_HOOK );
		} elseif ( $next && ! $this->accounts->connected() ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}
}
