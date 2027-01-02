<?php
/**
 * Gives modules the context of the current page on first use.
 *
 * Modules are built on plugins_loaded, before the main query exists, so
 * they cannot receive a Context directly.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

use Featherweight\SEO\Container;

defined( 'ABSPATH' ) || exit;

final class CurrentContext {

	public function __construct( private readonly Container $container ) {
	}

	/** Call after `wp`. */
	public function get(): Context {
		return $this->container->get( Context::class );
	}
}
