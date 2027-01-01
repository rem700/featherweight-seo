<?php
/**
 * Import SEO data from Yoast SEO, Rank Math, All in One SEO and SEOPress.
 * Admin and WP-CLI only; nothing runs on the front end.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\Import;

use Featherweight\SEO\Admin\ImportPage;
use Featherweight\SEO\Modules\Import\Sources\Registry;
use Featherweight\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class ImportModule implements Module {

	/** Posts per batch in the admin screen; WP-CLI can use larger batches. */
	public const BATCH = 200;

	public function __construct( private readonly Registry $sources, private readonly Runner $runner ) {
	}

	public function register(): void {
		if ( is_admin() ) {
			( new ImportPage( $this->sources, $this->runner ) )->register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'fwseo import', array( new Cli( $this->sources, $this->runner ), 'import' ) );
		}
	}
}
