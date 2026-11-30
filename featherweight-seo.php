<?php
/**
 * Plugin Name:       Featherweight SEO
 * Plugin URI:        https://github.com/rem700/featherweight-seo
 * Description:       Lightweight, modular SEO for WordPress: meta tags, XML sitemaps, Schema.org and AI visibility. No front-end JavaScript, no upsells.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Featherweight SEO contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       featherweight-seo
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// WordPress blocks activation on older PHP, but an already active copy can
// be updated in place, so stop quietly with a notice instead of a fatal error.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Featherweight SEO needs PHP 8.1 or newer and is not running. Ask your host to update PHP.', 'featherweight-seo' ) . '</p></div>';
		}
	);
	return;
}

define( 'FWSEO_VERSION', '0.1.0' );
define( 'FWSEO_FILE', __FILE__ );
define( 'FWSEO_DIR', __DIR__ . '/' );

require_once FWSEO_DIR . 'src/Autoloader.php';
\Featherweight\SEO\Autoloader::register( FWSEO_DIR . 'src/' );

register_activation_hook( __FILE__, array( \Featherweight\SEO\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Featherweight\SEO\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Featherweight\SEO\Plugin::class, 'boot' ) );
