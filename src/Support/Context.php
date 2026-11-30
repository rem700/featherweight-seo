<?php
/**
 * Everything the front-end modules need to know about the current request.
 *
 * Computed once per request on first use and shared by the meta and schema
 * modules, so the two never repeat the same lookups.
 *
 * @package Featherweight\SEO
 */

declare(strict_types=1);

namespace Featherweight\SEO\Support;

use Featherweight\SEO\Options;
use Featherweight\SEO\PostMeta;
use Featherweight\SEO\TermMeta;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class Context {

	/** home|front_page|posts_page|singular|term|post_type_archive|author|date|search|404|other */
	public string $type = 'other';

	public ?WP_Post $post = null;

	public ?WP_Term $term = null;

	public int $paged = 1;

	/** @var array<string,string|bool> */
	public array $meta = array();

	/** @var array<string,string>|null */
	private ?array $vars = null;

	/** @var array<string,mixed> */
	private array $memo = array();

	/** Build the context from the current main query. Call after `wp`. */
	public static function from_query(): self {
		$ctx        = new self();
		$ctx->paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );

		if ( is_404() ) {
			$ctx->type = '404';
		} elseif ( is_search() ) {
			$ctx->type = 'search';
		} elseif ( is_front_page() && is_home() ) {
			$ctx->type = 'home';
		} elseif ( is_front_page() ) {
			$ctx->type = 'front_page';
			$ctx->post = get_queried_object() instanceof WP_Post ? get_queried_object() : null;
		} elseif ( is_home() ) {
			$ctx->type = 'posts_page';
			$ctx->post = get_queried_object() instanceof WP_Post ? get_queried_object() : null;
		} elseif ( is_singular() ) {
			$ctx->type = 'singular';
			$ctx->post = get_queried_object() instanceof WP_Post ? get_queried_object() : null;
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$ctx->type = 'term';
			$ctx->term = get_queried_object() instanceof WP_Term ? get_queried_object() : null;
		} elseif ( is_post_type_archive() ) {
			$ctx->type = 'post_type_archive';
		} elseif ( is_author() ) {
			$ctx->type = 'author';
		} elseif ( is_date() ) {
			$ctx->type = 'date';
		}

		if ( $ctx->post ) {
			$ctx->meta = PostMeta::get( (int) $ctx->post->ID );
		} elseif ( $ctx->term ) {
			$ctx->meta = TermMeta::get( (int) $ctx->term->term_id );
		} else {
			$ctx->meta = PostMeta::defaults();
		}

		return $ctx;
	}

	public function is_singular_like(): bool {
		return null !== $this->post && in_array( $this->type, array( 'singular', 'front_page', 'posts_page' ), true );
	}

	/**
	 * Template variables.
	 *
	 * @return array<string,string>
	 */
	public function vars(): array {
		if ( null !== $this->vars ) {
			return $this->vars;
		}
		$this->vars = array(
			'sitename'     => $this->site_name(),
			'tagline'      => Text::plain( (string) get_bloginfo( 'description', 'display' ) ),
			'sep'          => (string) Options::get( 'separator', '–' ),
			'title'        => $this->object_title(),
			'excerpt'      => $this->post ? $this->post_excerpt( $this->post ) : '',
			'searchphrase' => is_search() ? Text::plain( (string) get_search_query( false ) ) : '',
			/* translators: %d: page number. */
			'page'         => $this->paged > 1 ? sprintf( __( 'Page %d', 'featherweight-seo' ), $this->paged ) : '',
		);

		/**
		 * Filters the variables available to title and description templates.
		 *
		 * @param array<string,string> $vars
		 * @param Context              $context
		 */
		$this->vars = (array) apply_filters( 'fwseo_template_vars', $this->vars, $this );
		return $this->vars;
	}

	public function site_name(): string {
		return Text::plain( (string) get_bloginfo( 'name', 'display' ) );
	}

	public function title(): string {
		return $this->remember(
			'title',
			function (): string {
				$custom = (string) ( $this->meta['title'] ?? '' );
				$vars   = $this->vars();
				if ( '' !== $custom ) {
					return Template::render( $custom, $vars );
				}
				switch ( $this->type ) {
					case 'home':
					case 'front_page':
						$tpl = Options::get( 'title_home' );
						break;
					case 'singular':
						$tpl = Options::get( 'title_singular' );
						break;
					case 'search':
						$tpl = Options::get( 'title_search' );
						break;
					case '404':
						$tpl = Options::get( 'title_404' );
						break;
					default:
						$tpl = Options::get( 'title_archive' );
				}
				return Template::render( (string) $tpl, $vars );
			}
		);
	}

	public function description(): string {
		return $this->remember(
			'description',
			function (): string {
				$custom = (string) ( $this->meta['description'] ?? '' );
				if ( '' !== $custom ) {
					return Template::render( $custom, $this->vars() );
				}
				switch ( $this->type ) {
					case 'home':
					case 'front_page':
						$home = (string) Options::get( 'description_home', '' );
						if ( '' !== $home ) {
							return Template::render( $home, $this->vars() );
						}
						if ( $this->post ) {
							$excerpt = $this->post_excerpt( $this->post );
							if ( '' !== $excerpt ) {
								return $excerpt;
							}
						}
						return $this->vars()['tagline'];
					case 'singular':
					case 'posts_page':
						return $this->post ? $this->post_excerpt( $this->post ) : '';
					case 'term':
						return $this->term ? Template::excerpt( Text::plain( (string) term_description( $this->term->term_id ) ) ) : '';
					case 'author':
						return Template::excerpt( Text::plain( (string) get_the_author_meta( 'description', (int) get_query_var( 'author' ) ) ) );
					case 'post_type_archive':
						$pto = get_post_type_object( (string) get_query_var( 'post_type' ) );
						return $pto && ! empty( $pto->description ) ? Template::excerpt( Text::plain( $pto->description ) ) : '';
				}
				return '';
			}
		);
	}

	/** Title for social sharing: the custom Open Graph title, else the SEO title. */
	public function og_title(): string {
		$custom = (string) ( $this->meta['og_title'] ?? '' );
		return '' !== $custom ? Template::render( $custom, $this->vars() ) : $this->title();
	}

	/** Description for social sharing: the custom Open Graph description, else the meta description. */
	public function og_description(): string {
		$custom = (string) ( $this->meta['og_description'] ?? '' );
		return '' !== $custom ? Template::render( $custom, $this->vars() ) : $this->description();
	}

	/**
	 * @return array{noindex:bool,nofollow:bool}
	 */
	public function robots(): array {
		$noindex  = ! empty( $this->meta['noindex'] );
		$nofollow = ! empty( $this->meta['nofollow'] );

		if ( 'date' === $this->type && Options::get( 'noindex_date' ) ) {
			$noindex = true;
		}
		if ( 'author' === $this->type && Options::get( 'noindex_author' ) ) {
			$noindex = true;
		}
		if ( in_array( $this->type, array( 'search', '404' ), true ) ) {
			$noindex = true;
		}

		return array(
			'noindex'  => $noindex,
			'nofollow' => $nofollow,
		);
	}

	/**
	 * Canonical URL, or '' when the page should not declare one.
	 */
	public function canonical(): string {
		return $this->remember(
			'canonical',
			function (): string {
				if ( $this->robots()['noindex'] ) {
					return '';
				}
				$custom = (string) ( $this->meta['canonical'] ?? '' );
				if ( '' !== $custom ) {
					return $custom;
				}
				if ( $this->post && in_array( $this->type, array( 'singular', 'front_page' ), true ) ) {
					return (string) wp_get_canonical_url( $this->post );
				}
				$base = $this->archive_base_url();
				return '' === $base ? '' : $this->paginate( $base, $this->paged );
			}
		);
	}

	/**
	 * The page's own URL even when no canonical is printed (used by schema @id values).
	 */
	public function url(): string {
		$canonical = $this->canonical();
		if ( '' !== $canonical ) {
			return $canonical;
		}
		if ( $this->post ) {
			return (string) get_permalink( $this->post );
		}
		$base = $this->archive_base_url();
		if ( '' !== $base ) {
			return $this->paginate( $base, $this->paged );
		}
		if ( 'search' === $this->type ) {
			return (string) get_search_link();
		}
		if ( 'date' === $this->type ) {
			$year  = (int) get_query_var( 'year' );
			$month = (int) get_query_var( 'monthnum' );
			$day   = (int) get_query_var( 'day' );
			if ( $day ) {
				return (string) get_day_link( $year, $month, $day );
			}
			return $month ? (string) get_month_link( $year, $month ) : (string) get_year_link( $year );
		}
		return home_url( '/' );
	}

	/**
	 * Primary image for social cards and schema.
	 *
	 * @return array{url:string,width:int,height:int,alt:string}|null
	 */
	public function image(): ?array {
		return $this->remember(
			'image',
			function (): ?array {
				$custom = (string) ( $this->meta['og_image'] ?? '' );
				if ( '' !== $custom ) {
					return array(
						'url'    => $custom,
						'width'  => 0,
						'height' => 0,
						'alt'    => '',
					);
				}
				if ( $this->post && has_post_thumbnail( $this->post ) ) {
					$id  = (int) get_post_thumbnail_id( $this->post );
					$src = wp_get_attachment_image_src( $id, 'full' );
					if ( $src ) {
						return array(
							'url'    => (string) $src[0],
							'width'  => (int) $src[1],
							'height' => (int) $src[2],
							'alt'    => Text::plain( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
						);
					}
				}
				$default = (string) Options::get( 'og_default_image', '' );
				if ( '' !== $default ) {
					return array(
						'url'    => $default,
						'width'  => 0,
						'height' => 0,
						'alt'    => '',
					);
				}
				return null;
			}
		);
	}

	/**
	 * Breadcrumb trail from the home page to the current page.
	 *
	 * @return array<int,array{name:string,url:string}>
	 */
	public function breadcrumbs(): array {
		return $this->remember(
			'breadcrumbs',
			function (): array {
				$crumbs = array(
					array(
						'name' => __( 'Home', 'featherweight-seo' ),
						'url'  => home_url( '/' ),
					),
				);

				if ( 'singular' === $this->type && $this->post ) {
					$post = $this->post;
					if ( 'post' === $post->post_type ) {
						$cats = get_the_category( $post->ID );
						if ( $cats ) {
							$crumbs = array_merge( $crumbs, $this->term_trail( $cats[0] ) );
						}
					} elseif ( is_post_type_hierarchical( $post->post_type ) ) {
						foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
							$crumbs[] = array(
								'name' => Text::plain( get_the_title( $ancestor_id ) ),
								'url'  => (string) get_permalink( $ancestor_id ),
							);
						}
					} else {
						$archive = get_post_type_archive_link( $post->post_type );
						$pto     = get_post_type_object( $post->post_type );
						if ( $archive && $pto ) {
							$crumbs[] = array(
								'name' => Text::plain( (string) $pto->labels->name ),
								'url'  => (string) $archive,
							);
						}
					}
					$crumbs[] = array(
						'name' => $this->object_title(),
						'url'  => (string) get_permalink( $post ),
					);
				} elseif ( 'posts_page' === $this->type && $this->post ) {
					$crumbs[] = array(
						'name' => $this->object_title(),
						'url'  => (string) get_permalink( $this->post ),
					);
				} elseif ( 'term' === $this->type && $this->term ) {
					$crumbs = array_merge( $crumbs, $this->term_trail( $this->term ) );
				} elseif ( in_array( $this->type, array( 'post_type_archive', 'author', 'date', 'search' ), true ) ) {
					$crumbs[] = array(
						'name' => 'search' === $this->type ? $this->vars()['searchphrase'] : $this->object_title(),
						'url'  => $this->url(),
					);
				}

				/**
				 * Filters the breadcrumb trail used in schema.
				 *
				 * @param array<int,array{name:string,url:string}> $crumbs
				 * @param Context                                  $context
				 */
				return (array) apply_filters( 'fwseo_breadcrumbs', $crumbs, $this );
			}
		);
	}

	public function author_name(): string {
		return $this->post ? Text::plain( (string) get_the_author_meta( 'display_name', (int) $this->post->post_author ) ) : '';
	}

	public function author_url(): string {
		return $this->post ? (string) get_author_posts_url( (int) $this->post->post_author ) : '';
	}

	public function published(): string {
		return $this->post ? (string) get_post_time( 'c', true, $this->post ) : '';
	}

	public function modified(): string {
		return $this->post ? (string) get_post_modified_time( 'c', true, $this->post ) : '';
	}

	private function object_title(): string {
		switch ( $this->type ) {
			case 'singular':
			case 'front_page':
			case 'posts_page':
				return $this->post ? Text::plain( (string) get_the_title( $this->post ) ) : '';
			case 'term':
				return $this->term ? Text::plain( $this->term->name ) : '';
			case 'post_type_archive':
				return Text::plain( (string) post_type_archive_title( '', false ) );
			case 'author':
				return Text::plain( (string) get_the_author_meta( 'display_name', (int) get_query_var( 'author' ) ) );
			case 'date':
				return Text::plain( (string) get_the_archive_title() );
			case '404':
				return __( 'Page not found', 'featherweight-seo' );
		}
		return '';
	}

	private function post_excerpt( WP_Post $post ): string {
		$text = '' !== $post->post_excerpt ? $post->post_excerpt : strip_shortcodes( $post->post_content );
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text );
		return Template::excerpt( Text::plain( excerpt_remove_blocks( $text ) ) );
	}

	/**
	 * @return array<int,array{name:string,url:string}>
	 */
	private function term_trail( WP_Term $term ): array {
		$trail = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof WP_Term ) {
				$link    = get_term_link( $ancestor );
				$trail[] = array(
					'name' => Text::plain( $ancestor->name ),
					'url'  => is_string( $link ) ? $link : '',
				);
			}
		}
		$link    = get_term_link( $term );
		$trail[] = array(
			'name' => Text::plain( $term->name ),
			'url'  => is_string( $link ) ? $link : '',
		);
		return $trail;
	}

	private function archive_base_url(): string {
		switch ( $this->type ) {
			case 'home':
				return home_url( '/' );
			case 'posts_page':
				return $this->post ? (string) get_permalink( $this->post ) : '';
			case 'term':
				if ( $this->term ) {
					$link = get_term_link( $this->term );
					return is_string( $link ) ? $link : '';
				}
				return '';
			case 'post_type_archive':
				return (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
			case 'author':
				return (string) get_author_posts_url( (int) get_query_var( 'author' ) );
		}
		return '';
	}

	private function paginate( string $base, int $page ): string {
		if ( $page < 2 ) {
			return $base;
		}
		global $wp_rewrite;
		if ( $wp_rewrite && $wp_rewrite->using_permalinks() && false === strpos( $base, '?' ) ) {
			return user_trailingslashit( trailingslashit( $base ) . $wp_rewrite->pagination_base . '/' . $page, 'paged' );
		}
		return add_query_arg( 'paged', $page, $base );
	}

	/**
	 * @param callable():mixed $compute
	 * @return mixed
	 */
	private function remember( string $key, callable $compute ) {
		if ( ! array_key_exists( $key, $this->memo ) ) {
			$this->memo[ $key ] = $compute();
		}
		return $this->memo[ $key ];
	}
}
