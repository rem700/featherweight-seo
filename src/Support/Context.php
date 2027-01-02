<?php
/**
 * Everything the front-end modules need to know about the current request:
 * what page it is, and the title, description, robots and URLs to use for it.
 *
 * Computed once per request on first use and shared by the meta and schema
 * modules, so the two never repeat the same lookups.
 *
 * @package Calmora\SEO
 */

declare(strict_types=1);

namespace Calmora\SEO\Support;

use Calmora\SEO\Fields;
use Calmora\SEO\Options;
use Calmora\SEO\PostMeta;
use Calmora\SEO\TermMeta;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class Context {

	/** @var array<string,string>|null */
	private ?array $vars = null;

	/** @var array<string,mixed> */
	private array $memo = array();

	private readonly PageUrl $page_url;

	/**
	 * @param array<string,string|bool> $meta SEO fields of the post or term, or the defaults.
	 */
	public function __construct(
		private readonly Options $options,
		public readonly PageType $type,
		public readonly ?WP_Post $post,
		public readonly ?WP_Term $term,
		public readonly int $paged,
		public readonly array $meta
	) {
		$this->page_url = new PageUrl( $type, $post, $term, $paged );
	}

	/** Build the context from the current main query. Call after `wp`. */
	public static function from_query( Options $options, PostMeta $post_meta, TermMeta $term_meta ): self {
		$type   = PageType::from_query();
		$object = get_queried_object();
		$post   = $type->has_post() && $object instanceof WP_Post ? $object : null;
		$term   = PageType::Term === $type && $object instanceof WP_Term ? $object : null;
		$meta   = match ( true ) {
			null !== $post => $post_meta->get( (int) $post->ID ),
			null !== $term => $term_meta->get( (int) $term->term_id ),
			default        => Fields::defaults(),
		};
		return new self( $options, $type, $post, $term, max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) ), $meta );
	}

	public function is_singular_like(): bool {
		return null !== $this->post && $this->type->has_post();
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
			'sep'          => (string) $this->options->get( 'separator', '–' ),
			'title'        => $this->object_title(),
			'excerpt'      => $this->object_excerpt(),
			'searchphrase' => is_search() ? Text::plain( (string) get_search_query( false ) ) : '',
			/* translators: %d: page number. */
			'page'         => $this->paged > 1 ? sprintf( __( 'Page %d', 'calmora-seo' ), $this->paged ) : '',
		) + PostVars::today() + $this->post_vars();

		/**
		 * Filters the variables available to title and description templates.
		 *
		 * @param array<string,string> $vars
		 * @param Context              $context
		 */
		$this->vars = (array) apply_filters( 'fwseo_template_vars', $this->vars, $this );
		return $this->vars;
	}

	/**
	 * Variables of the post, or the closest match on archives.
	 *
	 * @return array<string,string>
	 */
	private function post_vars(): array {
		if ( $this->post ) {
			return PostVars::of( $this->post );
		}
		return array(
			'author'           => PageType::Author === $this->type ? $this->object_title() : '',
			'published'        => PageType::Date === $this->type ? $this->object_title() : '',
			'primary_category' => $this->term ? $this->object_title() : '',
		);
	}

	private function object_excerpt(): string {
		if ( $this->post ) {
			return $this->post_excerpt( $this->post );
		}
		return $this->term ? Template::excerpt( Text::plain( (string) term_description( $this->term->term_id ) ) ) : '';
	}

	/** The template set for this post type, taxonomy or archive, or '' when it follows the general one. */
	private function type_template( string $option ): string {
		$name = match ( $this->type ) {
			PageType::Singular, PageType::Term => $this->object_name(),
			PageType::PostTypeArchive => 'archive:' . $this->object_name(),
			PageType::Author => 'author',
			PageType::Date => 'date',
			default => '',
		};
		return (string) ( ( (array) $this->options->get( $option, array() ) )[ $name ] ?? '' );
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
				$own = $this->type_template( 'title_types' );
				if ( '' !== $own ) {
					$title = Template::render( $own, $vars );
					if ( '' !== $title ) {
						return $title;
					}
				}
				$tpl = match ( $this->type ) {
					PageType::Home, PageType::FrontPage => $this->options->get( 'title_home' ),
					PageType::Singular => $this->options->get( 'title_singular' ),
					PageType::Search => $this->options->get( 'title_search' ),
					PageType::NotFound => $this->options->get( 'title_404' ),
					default => $this->options->get( 'title_archive' ),
				};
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
				$own = $this->type_template( 'description_types' );
				$own = '' !== $own ? Template::render( $own, $this->vars() ) : '';
				if ( '' !== $own ) {
					return $own;
				}
				switch ( $this->type ) {
					case PageType::Home:
					case PageType::FrontPage:
						$home = (string) $this->options->get( 'description_home', '' );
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
					case PageType::Singular:
					case PageType::PostsPage:
						return $this->post ? $this->post_excerpt( $this->post ) : '';
					case PageType::Term:
						return $this->object_excerpt();
					case PageType::Author:
						return Template::excerpt( Text::plain( (string) get_the_author_meta( 'description', (int) get_query_var( 'author' ) ) ) );
					case PageType::PostTypeArchive:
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

		if ( PageType::Date === $this->type && $this->options->get( 'noindex_date' ) ) {
			$noindex = true;
		}
		if ( PageType::Author === $this->type && $this->options->get( 'noindex_author' ) ) {
			$noindex = true;
		}
		if ( in_array( $this->type, array( PageType::Search, PageType::NotFound ), true ) ) {
			$noindex = true;
		}

		if ( NoindexRules::match( array_map( 'strval', (array) $this->options->get( 'noindex_types', array() ) ), (bool) $this->options->get( 'noindex_paged' ), $this->type, $this->object_name(), $this->paged ) ) {
			$noindex = true;
		}

		return array(
			'noindex'  => $noindex,
			'nofollow' => $nofollow,
		);
	}

	/** Post type or taxonomy of the current page, or ''. */
	private function object_name(): string {
		if ( $this->post ) {
			return $this->post->post_type;
		}
		if ( $this->term ) {
			return $this->term->taxonomy;
		}
		$type = PageType::PostTypeArchive === $this->type ? get_query_var( 'post_type' ) : '';
		return (string) ( is_array( $type ) ? reset( $type ) : $type );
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
				return $this->page_url->canonical();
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
		return $this->page_url->own();
	}

	/**
	 * Primary image for social cards and schema.
	 *
	 * @return array{url:string,width:int,height:int,alt:string}|null
	 */
	public function image(): ?array {
		return $this->remember(
			'image',
			fn (): ?array => ShareImage::find( (string) ( $this->meta['og_image'] ?? '' ), $this->post, (string) $this->options->get( 'og_default_image', '' ) )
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
				/**
				 * Filters the breadcrumb trail used in schema.
				 *
				 * @param array<int,array{name:string,url:string}> $crumbs
				 * @param Context                                  $context
				 */
				return (array) apply_filters( 'fwseo_breadcrumbs', Breadcrumbs::trail( $this ), $this );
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

	/** Plain name of the post, term, author or archive, without any template. */
	public function object_title(): string {
		switch ( $this->type ) {
			case PageType::Singular:
			case PageType::FrontPage:
			case PageType::PostsPage:
				return $this->post ? Text::plain( (string) get_the_title( $this->post ) ) : '';
			case PageType::Term:
				return $this->term ? Text::plain( $this->term->name ) : '';
			case PageType::PostTypeArchive:
				return Text::plain( (string) post_type_archive_title( '', false ) );
			case PageType::Author:
				return Text::plain( (string) get_the_author_meta( 'display_name', (int) get_query_var( 'author' ) ) );
			case PageType::Date:
				return Text::plain( (string) get_the_archive_title() );
			case PageType::NotFound:
				return __( 'Page not found', 'calmora-seo' );
		}
		return '';
	}

	private function post_excerpt( WP_Post $post ): string {
		$text = '' !== $post->post_excerpt ? $post->post_excerpt : strip_shortcodes( $post->post_content );
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text );
		return Template::excerpt( Text::plain( excerpt_remove_blocks( $text ) ) );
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
