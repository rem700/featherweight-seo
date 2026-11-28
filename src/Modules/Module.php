<?php
/**
 * Contract for a feature module.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules;

defined( 'ABSPATH' ) || exit;

interface Module {

	/**
	 * Attach hooks. Called once on plugins_loaded, only when the module is enabled.
	 * Keep this cheap: add hooks, do no queries.
	 */
	public function register(): void;
}
