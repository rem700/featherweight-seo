<?php
/**
 * Plugin bootstrap.
 *
 * @package Featherweight\SEO
 */

namespace Featherweight\SEO;

use Featherweight\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var array<string,Module> */
	private static $modules = array();

	/** @var bool */
	private static $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		PostMeta::register();

		foreach ( self::manifest() as $id => $class ) {
			if ( ! Options::module_enabled( $id ) || ! class_exists( $class ) ) {
				continue;
			}
			$module = new $class();
			if ( $module instanceof Module ) {
				$module->register();
				self::$modules[ $id ] = $module;
			}
		}

		if ( is_admin() ) {
			( new Admin\SettingsPage() )->register();
			( new Admin\PostMetabox() )->register();
			( new Admin\Notices() )->register();
		}

		/**
		 * Fires after Featherweight SEO has loaded its enabled modules.
		 *
		 * @param array<string,Module> $modules Active modules keyed by id.
		 */
		do_action( 'fwseo_loaded', self::$modules );
	}

	/**
	 * @return array<string,string> Module id => class name.
	 */
	public static function manifest(): array {
		$manifest = require FWSEO_DIR . 'src/modules.php';

		/**
		 * Filters the module manifest. Extensions can add their own modules here.
		 *
		 * @param array<string,string> $manifest Module id => class implementing Modules\Module.
		 */
		return (array) apply_filters( 'fwseo_modules', $manifest );
	}

	public static function module( string $id ): ?Module {
		return self::$modules[ $id ] ?? null;
	}

	public static function activate(): void {
		add_option( Options::OPTION, Options::defaults(), '', true );
		Modules\Redirects\Store::maybe_install();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( Modules\Redirects\RedirectsModule::CRON_HOOK );
	}
}
