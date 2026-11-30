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

	/** Set when rewrite rules must be rebuilt on the next request. */
	public const FLUSH_OPTION = 'fwseo_flush_rewrites';

	/**
	 * Plugin directories of SEO plugins that replace or disable core sitemaps.
	 */
	public const SEO_PLUGINS = array(
		'wordpress-seo',
		'wordpress-seo-premium',
		'seo-by-rank-math',
		'seo-by-rank-math-pro',
		'all-in-one-seo-pack',
		'all-in-one-seo-pack-pro',
		'wp-seopress',
		'wp-seopress-pro',
		'autodescription',
		'slim-seo',
	);

	/** @var array<string,Module> */
	private static array $modules = array();

	private static ?Container $container = null;

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		$container = self::container();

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

		// Another SEO plugin switching on or off changes the sitemap rewrite rules.
		add_action( 'wp_loaded', array( self::class, 'maybe_flush_rewrites' ) );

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
		// Build once even when asked before boot, so every caller shares one
		// container and fwseo_container fires only once.
		if ( null === self::$container ) {
			self::$container = self::build_container();
		}
		return self::$container;
	}

	public static function module( string $id ): ?Module {
		return self::$modules[ $id ] ?? null;
	}

	public static function activate(): void {
		add_option( Options::OPTION, Options::defaults(), '', true );
		Modules\Redirects\Store::maybe_install();
		self::refresh_rewrites();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( Modules\Redirects\RedirectsModule::CRON_HOOK );
		delete_option( self::FLUSH_OPTION );
		delete_option( 'rewrite_rules' ); // We add no rules of our own, so WordPress can rebuild them any time.
	}

	public static function is_seo_plugin( string $plugin ): bool {
		return in_array( strtok( str_replace( '\\', '/', $plugin ), '/' ), self::SEO_PLUGINS, true );
	}

	/**
	 * Ask for the rewrite rules to be rebuilt on the next request.
	 */
	public static function refresh_rewrites(): void {
		update_option( self::FLUSH_OPTION, '', true );
	}

	/**
	 * Rebuild rewrite rules once the set of active SEO plugins differs from
	 * the one they were last built for. Watching activation hooks was not
	 * enough: after Rank Math was deactivated its "*-sitemap.xml" rules (which
	 * also match wp-sitemap.xml) stayed stored and every core sitemap was a
	 * 404. Comparing on each request also covers WP-CLI, deleted plugin
	 * folders and anything else that skips those hooks. It costs one
	 * autoloaded option read.
	 */
	public static function maybe_flush_rewrites(): void {
		$state = self::seo_plugin_state();
		if ( get_option( self::FLUSH_OPTION, null ) !== $state ) {
			update_option( self::FLUSH_OPTION, $state, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Active SEO plugins as a stable string, e.g. "on|seo-by-rank-math".
	 *
	 * @param string[]|null $active Plugin basenames; read from the database when null.
	 */
	public static function seo_plugin_state( ?array $active = null ): string {
		if ( null === $active ) {
			$active = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
		}
		$found = array();
		foreach ( $active as $plugin ) {
			if ( self::is_seo_plugin( (string) $plugin ) ) {
				$found[] = strtok( str_replace( '\\', '/', (string) $plugin ), '/' );
			}
		}
		$found = array_unique( $found );
		sort( $found );
		return 'on|' . implode( ',', $found );
	}
}
