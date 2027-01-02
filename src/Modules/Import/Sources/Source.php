<?php
/**
 * A plugin we can import SEO data from.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Import\Sources;

defined( 'ABSPATH' ) || exit;

interface Source {

	public function id(): string;

	public function label(): string;

	/**
	 * Folder names of the plugin and its add-ons in wp-content/plugins. They
	 * are deactivated together when the site moves to us.
	 *
	 * @return string[]
	 */
	public function folders(): array;

	/** True when the database holds data from this plugin (active or not). */
	public function detected(): bool;

	/**
	 * Next batch of post IDs that have data, in ascending order.
	 *
	 * @return int[]
	 */
	public function post_ids( int $after, int $limit ): array;

	/**
	 * Mapped fields per post. Keys: title, description, canonical, noindex, nofollow,
	 * plus "unsupported" listing source fields we cannot store yet.
	 *
	 * @param int[] $ids
	 * @return array<int,array<string,mixed>>
	 */
	public function posts( array $ids ): array;

	/**
	 * Next batch of term IDs that have data, in ascending order.
	 *
	 * @return int[]
	 */
	public function term_ids( int $after, int $limit ): array;

	/**
	 * Mapped fields per term, same keys as posts().
	 *
	 * @param int[] $ids
	 * @return array<int,array<string,mixed>>
	 */
	public function terms( array $ids ): array;

	/**
	 * @return array<int,array{source:string,target:string,code:int,regex:bool}>
	 */
	public function redirects(): array;

	/**
	 * Our settings keys mapped from the source's site settings, plus
	 * "unsupported" listing what the owner has to carry over by hand.
	 *
	 * @return array<string,mixed>
	 */
	public function settings(): array;
}
