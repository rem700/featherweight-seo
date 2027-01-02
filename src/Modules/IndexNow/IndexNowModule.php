<?php
/**
 * Tells search engines about new, changed and removed pages through IndexNow.
 *
 * Addresses are collected while editing and sent together a minute later by
 * WP-Cron, so saving a post never waits for another server.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Modules\IndexNow;

use Featherweight\SEO\Admin\SettingsPage;
use Featherweight\SEO\Modules\Module;
use Featherweight\SEO\PostMeta;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class IndexNowModule implements Module {

	public const CRON_HOOK    = 'fwseo_indexnow_send';
	public const KEY_OPTION   = 'fwseo_indexnow_key';
	public const QUEUE_OPTION = 'fwseo_indexnow_queue';
	public const LOG_OPTION   = 'fwseo_indexnow_log';

	private const LOG_SIZE     = 10;
	private const MAX_ATTEMPTS = 3;

	/** @var array<string,int> Addresses collected in this request => post ID. */
	private array $pending = array();

	public function __construct( private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		add_action( 'init', array( $this, 'maybe_serve_key' ), 99 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_update' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_delete' ), 10, 2 );
		add_action( 'shutdown', array( $this, 'store_pending' ) );
		add_action( self::CRON_HOOK, array( $this, 'send' ) );
		if ( is_admin() ) {
			add_action( 'fwseo_settings_indexnow', array( $this, 'render_status' ) );
			add_action( 'admin_post_fwseo_indexnow_all', array( $this, 'submit_all' ) );
		}
	}

	public static function key(): string {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	public function maybe_serve_key(): void {
		$asked = Submission::requested_key( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), home_url( '/' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only matched against a fixed pattern.
		if ( '' === $asked || ! hash_equals( self::key(), $asked ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $asked );
		exit;
	}

	/** Published now, or published before and saved again. */
	public function on_status( string $new_status, string $old_status, WP_Post $post ): void {
		if ( 'publish' === $new_status ) {
			$this->collect( $post );
		}
	}

	/** The old address of a page that was moved, unpublished or sent to the trash. */
	public function on_update( int $post_id, WP_Post $after, WP_Post $before ): void {
		if ( 'publish' === $before->post_status && ( 'publish' !== $after->post_status || get_permalink( $before ) !== get_permalink( $after ) ) ) {
			$this->collect( $before );
		}
	}

	public function on_delete( int $post_id, WP_Post $post ): void {
		if ( 'publish' === $post->post_status ) {
			$this->collect( $post );
		}
	}

	private function collect( WP_Post $post ): void {
		if ( 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type ) || '' !== $post->post_password || wp_is_post_revision( $post ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( $url ) {
			$this->pending[ $url ] = (int) $post->ID;
		}
	}

	public function store_pending(): void {
		if ( $this->pending && self::allowed() ) {
			$this->enqueue( $this->pending );
		}
		$this->pending = array();
	}

	/** Never announce sites that are hidden from search engines or under development. */
	public static function allowed(): bool {
		$allowed = get_option( 'blog_public' ) && ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true );

		/**
		 * Filters whether addresses may be sent to IndexNow from this site.
		 *
		 * @param bool $allowed
		 */
		return (bool) apply_filters( 'fwseo_indexnow_allowed', $allowed );
	}

	/**
	 * @param array<string,int> $urls Address => post ID.
	 */
	private function enqueue( array $urls ): void {
		$queue = (array) get_option( self::QUEUE_OPTION, array() );
		update_option( self::QUEUE_OPTION, array_slice( $urls + $queue, 0, Submission::MAX_URLS, true ), false );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );
		}
	}

	/** Send the queue. Runs in WP-Cron; the argument counts attempts after a temporary failure. */
	public function send( int $attempt = 1 ): void {
		$queue = (array) get_option( self::QUEUE_OPTION, array() );
		delete_option( self::QUEUE_OPTION );
		if ( ! $queue || ! self::allowed() ) {
			return;
		}
		// Checked here, not when collected: the editor saves the SEO fields after the post itself.
		$hidden = array_flip( $this->post_meta->noindex_ids() );
		$urls   = array();
		foreach ( $queue as $url => $post_id ) {
			if ( ! isset( $hidden[ (int) $post_id ] ) ) {
				$urls[] = (string) $url;
			}
		}

		/**
		 * Filters the addresses sent to IndexNow.
		 *
		 * @param string[] $urls
		 */
		$urls = array_map( 'strval', (array) apply_filters( 'fwseo_indexnow_urls', $urls ) );
		$body = Submission::body( $urls, self::key(), home_url( '/' ) );
		if ( ! $body ) {
			return;
		}
		$response = wp_remote_post(
			Submission::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
			)
		);
		$status   = (int) wp_remote_retrieve_response_code( $response );
		self::log( $status, $body['urlList'] );
		if ( Submission::should_retry( $status ) && $attempt < self::MAX_ATTEMPTS ) {
			update_option( self::QUEUE_OPTION, (array) get_option( self::QUEUE_OPTION, array() ) + $queue, false );
			wp_schedule_single_event( time() + $attempt * 30 * MINUTE_IN_SECONDS, self::CRON_HOOK, array( $attempt + 1 ) );
		}
	}

	/**
	 * @param string[] $urls
	 */
	private static function log( int $status, array $urls ): void {
		$log = (array) get_option( self::LOG_OPTION, array() );
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'status' => $status,
				'count'  => count( $urls ),
				'first'  => $urls[0],
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/** Queue every published page once, for a site that has just turned IndexNow on. */
	public function submit_all(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'featherweight-seo' ), 403 );
		}
		check_admin_referer( 'fwseo_indexnow_all' );
		$posts = get_posts(
			array(
				'post_type'              => array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) ),
				'post_status'            => 'publish',
				'posts_per_page'         => Submission::MAX_URLS,
				'has_password'           => false,
				'orderby'                => 'modified',
				'update_post_meta_cache' => false,
			)
		);
		foreach ( $posts as $post ) {
			$this->collect( $post );
		}
		$this->store_pending();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . SettingsPage::SLUG . '#fwseo-indexnow' ) );
		exit;
	}

	/** Key file, queue and the last submissions, shown on the settings screen. */
	public function render_status(): void {
		$key_url = home_url( '/' . self::key() . '.txt' );
		$queue   = count( (array) get_option( self::QUEUE_OPTION, array() ) );
		$log     = (array) get_option( self::LOG_OPTION, array() );
		/* translators: %s: URL of the key file. */
		echo '<p>' . wp_kses_post( sprintf( __( 'Key file, created automatically: %s', 'featherweight-seo' ), '<a href="' . esc_url( $key_url ) . '"><code>' . esc_html( $key_url ) . '</code></a>' ) ) . '</p>';
		if ( ! self::allowed() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Nothing is sent from this site: search engines are discouraged in Settings → Reading, or this is a development copy.', 'featherweight-seo' ) . '</p></div>';
			return;
		}
		/* translators: %d: number of addresses. */
		echo '<p>' . esc_html( sprintf( __( 'Waiting to be sent: %d.', 'featherweight-seo' ), $queue ) ) . ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fwseo_indexnow_all' ), 'fwseo_indexnow_all' ) ) . '">' . esc_html__( 'Send all published pages', 'featherweight-seo' ) . '</a></p>';
		if ( ! $log ) {
			return;
		}
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Sent', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'Pages', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'First page', 'featherweight-seo' ) . '</th><th>' . esc_html__( 'Result', 'featherweight-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $row ) {
			echo '<tr><td>' . esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['time'] ) ) . '</td><td>' . esc_html( (string) $row['count'] ) . '</td><td>' . esc_html( (string) $row['first'] ) . '</td><td>' . esc_html( self::status_label( (int) $row['status'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function status_label( int $status ): string {
		$text = match ( $status ) {
			200     => __( 'accepted', 'featherweight-seo' ),
			202     => __( 'accepted, the key is being checked', 'featherweight-seo' ),
			0       => __( 'no answer', 'featherweight-seo' ),
			403     => __( 'the key file could not be read', 'featherweight-seo' ),
			422     => __( 'the addresses do not match this site', 'featherweight-seo' ),
			429     => __( 'too many requests', 'featherweight-seo' ),
			default => __( 'error', 'featherweight-seo' ),
		};
		return $status ? $text . ' (' . $status . ')' : $text;
	}
}
