<?php
/**
 * Plugin bootstrap.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO;

use Featherweight\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var array<string,Module> */
	private static array $modules = array();

	private static ?Container $container = null;

	public static function boot(): void {
		if ( null !== self::$container ) {
			return;
		}
		$container = self::$container = self::build_container();

		PostMeta::register();
		TermMeta::register();

		foreach ( self::manifest() as $id => $class ) {
			if ( ! Options::module_enabled( $id ) || ! class_exists( $class ) ) {
				continue;
			}
			// Modules that need services take the container in their constructor.
			$module = new $class( $container );
			if ( $module instanceof Module ) {
				$module->register();
				self::$modules[ $id ] = $module;
			}
		}

		if ( is_admin() ) {
			( new Admin\SettingsPage() )->register();
			( new Admin\PostMetabox() )->register();
			( new Admin\TermFields() )->register();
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

	/**
	 * Services shared by modules. Context is built lazily, on first use,
	 * because the main query is not ready when the plugin boots.
	 */
	private static function build_container(): Container {
		$container = new Container();
		$container->set(
			Support\Context::class,
			static function (): Support\Context {
				return Support\Context::from_query();
			}
		);

		/**
		 * Fires after core services are registered, before modules load.
		 * Use it to replace or add services.
		 *
		 * @param Container $container
		 */
		do_action( 'fwseo_container', $container );
		return $container;
	}

	public static function container(): Container {
		return self::$container ?? self::build_container();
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
