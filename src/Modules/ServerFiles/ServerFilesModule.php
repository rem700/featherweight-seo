<?php
/**
 * robots.txt and .htaccess editor (Tools → robots.txt and .htaccess).
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\ServerFiles;

use Featherweight\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class ServerFilesModule implements Module {

	public function register(): void {
		// Before the sitemap and AI crawler lines are added, so those stay.
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), -10, 2 );
		if ( is_admin() ) {
			( new FilesPage() )->register();
		}
	}

	/**
	 * @param string|mixed $output
	 * @param bool|mixed   $is_public
	 */
	public function robots_txt( $output, $is_public ): string {
		$custom = $is_public ? trim( (string) get_option( Files::ROBOTS_OPTION, '' ) ) : '';
		return '' === $custom ? (string) $output : $custom . "\n";
	}
}
