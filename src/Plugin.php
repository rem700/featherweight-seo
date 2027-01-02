<?php
/**
 * Plugin bootstrap: builds the container and starts the enabled modules.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO;

use Calmora\SEO\Modules\Module;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?self $instance = null;

	/** @var array<string,Module> */
	private array $modules = array();

	private ?Container $container = null;

	private bool $booted = false;

	/**
	 * The running plugin. Only WordPress hooks in the main file and outside
	 * code need this; classes get their services through the constructor.
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$container = $this->container();
		$container->get( PostMeta::class )->register();
		$container->get( TermMeta::class )->register();
		$container->get( Rewrites::class )->register();

		if ( is_admin() ) {
			$container->get( Admin\SettingsPage::class )->register();
			$container->get( Admin\PostMetabox::class )->register();
			$container->get( Admin\TermFields::class )->register();
			$container->get( Admin\Notices::class )->register();
		}

		$options = $container->get( Options::class );
		foreach ( self::manifest() as $id => $class ) {
			if ( ! $options->module_enabled( $id ) || ! class_exists( $class ) ) {
				continue;
			}
			// A module added by an extension without its own service definition takes the container.
			$module = $container->has( $class ) ? $container->get( $class ) : new $class( $container );
			if ( $module instanceof Module ) {
				$module->register();
				$this->modules[ $id ] = $module;
			}
		}

		/**
		 * Fires after Calmora SEO has loaded its enabled modules.
		 *
		 * @param array<string,Module> $modules Active modules keyed by id.
		 */
		do_action( 'fwseo_loaded', $this->modules );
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

	public function container(): Container {
		// Build once even when asked before boot, so every caller shares one
		// container and fwseo_container fires only once.
		if ( null === $this->container ) {
			$this->container = new Container( require FWSEO_DIR . 'src/services.php' );

			/**
			 * Fires after core services are registered, before modules load.
			 * Use it to replace or add services.
			 *
			 * @param Container $container
			 */
			do_action( 'fwseo_container', $this->container );
		}
		return $this->container;
	}

	public function module( string $id ): ?Module {
		return $this->modules[ $id ] ?? null;
	}

	public function activate(): void {
		add_option( Options::OPTION, Options::defaults(), '', true );
		$this->container()->get( Modules\Redirects\Store::class )->maybe_install();
		$this->container()->get( Rewrites::class )->refresh();

		$found = $this->container()->get( Modules\Import\Sources\Registry::class )->detected();
		if ( $found && ! get_option( Modules\Import\Runner::DONE_OPTION ) ) {
			update_option( Modules\Import\Runner::OFFER_OPTION, reset( $found )->label(), true );
		}
	}

	public function deactivate(): void {
		wp_clear_scheduled_hook( Modules\Redirects\RedirectsModule::CRON_HOOK );
		wp_clear_scheduled_hook( Modules\LinkReport\LinkReportModule::CRON_HOOK );
		wp_clear_scheduled_hook( Modules\SearchStats\SearchStatsModule::CRON_HOOK );
		wp_unschedule_hook( Modules\IndexNow\IndexNowModule::CRON_HOOK );
		$this->container()->get( Rewrites::class )->reset();
	}
}
