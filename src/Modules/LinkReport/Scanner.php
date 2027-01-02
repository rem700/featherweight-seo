<?php
/**
 * Goes through posts to collect links and checks them in small batches.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\LinkReport;

use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Scanner {

	/** Scan position: array with after (last post ID) and done (time the last full pass ended). */
	public const STATE_OPTION = 'fwseo_links_state';

	private const POSTS_PER_STEP = 50;
	private const LINKS_PER_STEP = 20;

	/** A full pass over all posts starts again after this many days, in case content changed outside the editor. */
	private const PASS_DAYS = 30;

	public function __construct( private readonly LinkStore $store ) {
	}

	/**
	 * Post types whose content is searched for links: everything public plus menus and synced patterns.
	 *
	 * @return string[]
	 */
	public static function sources(): array {
		return array_merge( self::public_types(), array( 'wp_navigation', 'wp_block' ) );
	}

	/**
	 * @return string[]
	 */
	public static function public_types(): array {
		return array_values( array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) ) );
	}

	/**
	 * @return array{after:int,done:int}
	 */
	public function state(): array {
		$state = get_option( self::STATE_OPTION );
		return array(
			'after' => (int) ( $state['after'] ?? 0 ),
			'done'  => (int) ( $state['done'] ?? 0 ),
		);
	}

	public function restart(): void {
		$this->store->reset();
		delete_option( self::STATE_OPTION );
	}

	/** All posts were read at least once and no link waits for its first check. */
	public function finished(): bool {
		return $this->state()['done'] > 0 && 0 === $this->store->unchecked();
	}

	/**
	 * One slice of work: read some posts, then check links until the time is up.
	 */
	public function step( int $seconds ): void {
		$end   = microtime( true ) + $seconds;
		$state = $this->state();
		if ( $state['done'] < time() - self::PASS_DAYS * DAY_IN_SECONDS ) {
			$this->read_posts( $state );
		}
		foreach ( $this->store->due( self::LINKS_PER_STEP ) as $link ) {
			$this->check( $link );
			if ( microtime( true ) > $end ) {
				break;
			}
		}
	}

	/**
	 * @param array{after:int,done:int} $state
	 */
	private function read_posts( array $state ): void {
		global $wpdb;
		$types = self::sources();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ($in) ORDER BY ID ASC LIMIT %d", $state['after'], ...array_merge( $types, array( self::POSTS_PER_STEP ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Only placeholders are interpolated.
		_prime_post_caches( array_map( 'intval', $ids ), false, false );
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( $post ) {
				$this->read_post( $post );
			}
			$state['after'] = (int) $id;
		}
		if ( count( $ids ) < self::POSTS_PER_STEP ) {
			$state = array(
				'after' => 0,
				'done'  => time(),
			);
		}
		update_option( self::STATE_OPTION, $state, false );
	}

	/** Collect the links of one post, or forget them when it is no longer public. */
	public function read_post( WP_Post $post ): void {
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, self::sources(), true ) ) {
			$this->store->remove_post( (int) $post->ID );
			return;
		}
		$home  = home_url( '/' );
		$links = array();
		foreach ( Rules::links( $post->post_content, (string) get_permalink( $post ) ) as $url ) {
			$links[ $url ] = Rules::same_site( $url, $home ) ? url_to_postid( $url ) : 0;
		}
		$this->store->replace( (int) $post->ID, $links );
	}

	/**
	 * @param array{url:string,hash:string,target_id:int,fails:int} $link
	 */
	private function check( array $link ): void {
		$live    = $link['target_id'] && 'publish' === get_post_status( $link['target_id'] );
		$status  = $live ? 200 : self::request( $link['url'] );
		$fails   = Rules::OK === Rules::verdict( $status, 0 ) ? 0 : $link['fails'] + 1;
		$verdict = Rules::verdict( $status, $fails );
		$this->store->save_check( $link['hash'], $status, $fails, Rules::BROKEN === $verdict );
	}

	/** Final HTTP status of an address, 0 when there is no answer. */
	private static function request( string $url ): int {
		$args   = array(
			'timeout'             => 8,
			'redirection'         => 5,
			'limit_response_size' => 1024,
			'user-agent'          => 'Mozilla/5.0 (compatible; Featherweight SEO link check)',
			// Addresses come from post content, so private networks are refused except for the site itself.
			'reject_unsafe_urls'  => ! Rules::same_site( $url, home_url( '/' ) ),
		);
		$status = (int) wp_remote_retrieve_response_code( wp_remote_head( $url, $args ) );
		if ( $status >= 200 && $status < 400 ) {
			return $status;
		}
		// Some servers answer HEAD wrongly; only a normal request counts as a failure.
		return (int) wp_remote_retrieve_response_code( wp_remote_get( $url, $args ) );
	}
}
