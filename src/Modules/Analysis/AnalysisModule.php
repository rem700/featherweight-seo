<?php
/**
 * Page analysis in the post editor: a live checklist for the focus keyword,
 * headings, text length, images and links, plus a search result preview.
 *
 * Runs only in the editor; nothing is loaded on the front end.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Modules\Analysis;

use Calmora\SEO\Admin\BlockEditor;
use Calmora\SEO\Modules\Module;
use Calmora\SEO\Options;
use Calmora\SEO\PostMeta;
use Calmora\SEO\Support\PostVars;
use Calmora\SEO\Support\Template;
use Calmora\SEO\Support\Text;
use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class AnalysisModule implements Module {

	public const REST_NAMESPACE = 'fwseo/v1';

	public function __construct( private readonly Options $options, private readonly PostMeta $post_meta ) {
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		if ( is_admin() ) {
			BlockEditor::add_panel( 'analysis', array( 'wp-api-fetch', 'wp-hooks' ) );
			add_action( 'add_meta_boxes', array( $this, 'add_box' ), 11 );
			add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		}
	}

	private function option( string $key ): string {
		return (string) $this->options->get( $key, '' );
	}

	public function routes(): void {
		$text = array(
			'type'    => 'string',
			'default' => '',
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/analyze',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_analyze' ),
				'permission_callback' => static function ( WP_REST_Request $request ): bool {
					return current_user_can( 'edit_post', (int) $request['id'] );
				},
				'args'                => array(
					'id'          => array(
						'type'     => 'integer',
						'required' => true,
					),
					'title'       => $text,
					'content'     => $text,
					'excerpt'     => $text,
					'slug'        => $text,
					'seo_title'   => $text,
					'description' => $text,
					'keyword'     => $text,
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request<array<string,mixed>> $request
	 * @return array<string,mixed>
	 */
	public function rest_analyze( WP_REST_Request $request ): array {
		$fields = array();
		foreach ( array( 'title', 'content', 'excerpt', 'slug', 'seo_title', 'description', 'keyword' ) as $key ) {
			$fields[ $key ] = (string) $request[ $key ];
		}
		return $this->analyze( (int) $request['id'], $fields );
	}

	/**
	 * @param array<string,string> $fields Current editor values: title, content, excerpt, slug, seo_title, description, keyword.
	 * @return array{preview:array<string,string>,checks:array<int,array{id:string,status:string,text:string}>,summary:array{good:int,total:int}}
	 */
	public function analyze( int $post_id, array $fields ): array {
		$excerpt = '' !== trim( $fields['excerpt'] ) ? $fields['excerpt'] : strip_shortcodes( excerpt_remove_blocks( $fields['content'] ) );
		$vars    = array(
			'sitename' => Text::plain( (string) get_bloginfo( 'name', 'display' ) ),
			'tagline'  => Text::plain( (string) get_bloginfo( 'description', 'display' ) ),
			'sep'      => $this->option( 'separator' ),
			'title'    => Text::plain( $fields['title'] ),
			'excerpt'  => Template::excerpt( Text::plain( $excerpt ) ),
			'page'     => '',
		) + PostVars::today();
		$post    = get_post( $post_id );
		if ( $post ) {
			$vars += PostVars::of( $post );
		}
		$is_home = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post_id;
		$type    = $is_home ? '' : (string) get_post_type( $post_id );
		$own     = (string) ( ( (array) $this->options->get( 'title_types', array() ) )[ $type ] ?? '' );
		$general = '' !== $own ? $own : $this->option( $is_home ? 'title_home' : 'title_singular' );
		$title   = '' !== $fields['seo_title'] ? $fields['seo_title'] : $general;
		$desc    = $fields['description'];
		if ( '' === $desc && $is_home ) {
			$desc = $this->option( 'description_home' );
		} elseif ( '' === $desc ) {
			$desc = (string) ( ( (array) $this->options->get( 'description_types', array() ) )[ $type ] ?? '' );
		}

		$preview = array(
			'title'       => Template::render( $title, $vars ),
			'description' => '' !== $desc ? Template::render( $desc, $vars ) : $vars['excerpt'],
			'url'         => (string) get_permalink( $post_id ),
		);
		$checks  = Analyzer::check(
			array(
				'keyword'     => $fields['keyword'],
				'title'       => $preview['title'],
				'description' => $preview['description'],
				'slug'        => $is_home ? '' : $fields['slug'],
				'content'     => $fields['content'],
				'home_url'    => home_url( '/' ),
			)
		);
		$other   = $this->same_keyword_post( $post_id, $fields['keyword'] );
		if ( $other ) {
			$checks[] = array(
				'id'     => 'keyword_unique',
				'status' => Analyzer::WARN,
				/* translators: %s: post title. */
				'text'   => sprintf( __( 'Another page already uses this focus keyword: "%s". The two may compete in search.', 'calmora-seo' ), Text::plain( get_the_title( $other ) ) ),
			);
		}

		/**
		 * Filters the page analysis checks shown in the editor.
		 *
		 * @param array<int,array{id:string,status:string,text:string}> $checks  Status is good, warn or bad.
		 * @param int                                                   $post_id
		 * @param array<string,string>                                  $fields  Current editor values.
		 */
		$checks = array_values( (array) apply_filters( 'fwseo_analysis_checks', $checks, $post_id, $fields ) );

		return array(
			'preview' => $preview,
			'checks'  => $checks,
			'summary' => Analyzer::summary( $checks ),
		);
	}

	/** Another post with the same main focus keyword, or 0. */
	private function same_keyword_post( int $post_id, string $keyword ): int {
		global $wpdb;
		$main = trim( explode( ',', $keyword )[0] );
		if ( '' === $main ) {
			return 0;
		}
		$rows = (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must see the current state while editing.
			$wpdb->prepare(
				"SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = %s AND m.post_id <> %d AND m.meta_value LIKE %s LIMIT 5",
				PostMeta::KEY,
				$post_id,
				'%"focus_keyword";s:%:"' . $wpdb->esc_like( $main ) . '%'
			)
		);
		foreach ( $rows as $id ) {
			$theirs = trim( explode( ',', (string) $this->post_meta->get( (int) $id )['focus_keyword'] )[0] );
			if ( mb_strtolower( $theirs ) === mb_strtolower( $main ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	public function add_box(): void {
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			if ( 'attachment' !== $post_type ) {
				add_meta_box( 'fwseo-analysis', __( 'SEO page analysis', 'calmora-seo' ), array( $this, 'render' ), $post_type, 'normal', 'default', BlockEditor::meta_box_args( $post_type ) );
			}
		}
	}

	public function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || ! is_post_type_viewable( $screen->post_type ) || 'attachment' === $screen->post_type || $screen->is_block_editor() ) {
			return;
		}
		wp_enqueue_script( 'fwseo-analysis-classic', plugins_url( 'assets/analysis-classic.js', FWSEO_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), FWSEO_VERSION, true );
		wp_set_script_translations( 'fwseo-analysis-classic', 'calmora-seo' );
	}

	/** First result comes from the server, so the box also works before the script runs. */
	public function render( WP_Post $post ): void {
		$meta   = $this->post_meta->get( (int) $post->ID );
		$result = $this->analyze(
			(int) $post->ID,
			array(
				'title'       => $post->post_title,
				'content'     => $post->post_content,
				'excerpt'     => $post->post_excerpt,
				'slug'        => $post->post_name,
				'seo_title'   => (string) $meta['title'],
				'description' => (string) $meta['description'],
				'keyword'     => (string) $meta['focus_keyword'],
			)
		);
		$marks  = array(
			Analyzer::GOOD => array( '✓', '#007017', __( 'Good', 'calmora-seo' ) ),
			Analyzer::WARN => array( '!', '#8a5a00', __( 'Could be better', 'calmora-seo' ) ),
			Analyzer::BAD  => array( '✕', '#b32d2e', __( 'Needs work', 'calmora-seo' ) ),
		);
		echo '<div id="fwseo-analysis-result" data-post="' . esc_attr( (string) $post->ID ) . '">';
		echo '<div style="max-width:600px;margin:0 0 12px;padding:10px 12px;border:1px solid #dcdcde;border-radius:4px;background:#fff">';
		echo '<div style="color:#4d5156;font-size:12px;overflow-wrap:anywhere">' . esc_html( $result['preview']['url'] ) . '</div>';
		echo '<div style="color:#1a0dab;font-size:18px;line-height:1.3">' . esc_html( $result['preview']['title'] ) . '</div>';
		echo '<div style="color:#4d5156">' . esc_html( $result['preview']['description'] ) . '</div></div>';
		/* translators: 1: passed checks, 2: all checks. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Checks passed: %1$d of %2$d', 'calmora-seo' ), $result['summary']['good'], $result['summary']['total'] ) ) . '</strong></p><ul>';
		foreach ( $result['checks'] as $check ) {
			$mark = $marks[ $check['status'] ] ?? $marks[ Analyzer::WARN ];
			printf(
				'<li style="display:flex;gap:8px;margin:4px 0"><span aria-hidden="true" style="flex:0 0 1em;text-align:center;font-weight:700;color:%1$s">%2$s</span><span><span class="screen-reader-text">%3$s: </span>%4$s</span></li>',
				esc_attr( $mark[1] ),
				esc_html( $mark[0] ),
				esc_html( $mark[2] ),
				esc_html( $check['text'] )
			);
		}
		echo '</ul></div>';
	}
}
