<?php
/**
 * Content Context Service
 *
 * Tracks WordPress content context including posts, pages, taxonomies,
 * and search queries. Provides detailed metadata about viewed content.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

/**
 * Content Context Service Class
 *
 * Tracks content context (posts, taxonomies, search queries).
 */
class ContentContextService {

	/**
	 * Span manager.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Config.
	 *
	 * @var \OPA\Config
	 */
	private $config;

	/**
	 * Constructor
	 *
	 * @param SpanManager $span_manager Span manager instance.
	 * @param \OPA\Config $config       Configuration instance.
	 */
	public function __construct( SpanManager $span_manager, \OPA\Config $config ) {
		$this->span_manager = $span_manager;
		$this->config       = $config;

		// Hook after main query is set up
		add_action( 'wp', [ $this, 'set_content_context' ], 20 );
	}

	/**
	 * Get the configured attribute prefix
	 *
	 * @return string Attribute prefix (e.g., 'opa.')
	 */
	private function get_prefix() {
		return $this->config->get_attribute_prefix();
	}

	/**
	 * Set content context attributes based on current query
	 */
	public function set_content_context() {
		if ( ! $this->span_manager->is_active() ) {
			return;
		}

		$attributes = $this->get_content_attributes();

		if ( empty( $attributes ) ) {
			return;
		}

		/**
		 * Filter content context attributes
		 *
		 * @param array $attributes Content attributes
		 */
		$attributes = apply_filters( 'wp_otel_content_attributes', $attributes );

		$this->span_manager->add_span_attributes( $attributes );
	}

	/**
	 * Get content attributes based on query type
	 *
	 * @return array
	 */
	private function get_content_attributes() {
		global $wp_query;

		if ( ! $wp_query ) {
			return array();
		}

		$prefix     = $this->get_prefix();
		$attributes = array();

		// Single post context
		if ( is_single() ) {
			$post_id = get_the_ID();
			if ( $post_id ) {
				$attributes[ $prefix . 'wp.post.id' ]   = (string) $post_id;
				$attributes[ $prefix . 'wp.post.type' ] = get_post_type( $post_id );

				// Add post title if configured
				if ( defined( 'WP_OTEL_TRACK_POST_TITLE' ) && WP_OTEL_TRACK_POST_TITLE ) {
					$attributes[ $prefix . 'wp.post.title' ] = get_the_title( $post_id );
				}
			}
		}

		// Page context
		if ( is_page() ) {
			if ( isset( $wp_query->query['pagename'] ) ) {
				$attributes[ $prefix . 'wp.page.slug' ] = $wp_query->query['pagename'];
			}

			$post_id = get_the_ID();
			if ( $post_id ) {
				$attributes[ $prefix . 'wp.page.id' ] = (string) $post_id;
			}
		}

		// Category context
		if ( is_category() ) {
			if ( isset( $wp_query->query['category_name'] ) ) {
				$attributes[ $prefix . 'wp.taxonomy.category.slug' ] = $wp_query->query['category_name'];
			}

			$category = get_queried_object();
			if ( $category && isset( $category->term_id ) ) {
				$attributes[ $prefix . 'wp.taxonomy.category.id' ] = (string) $category->term_id;
			}
		}

		// Tag context
		if ( is_tag() ) {
			if ( isset( $wp_query->query['tag'] ) ) {
				$attributes[ $prefix . 'wp.taxonomy.tag.slug' ] = $wp_query->query['tag'];
			}

			$tag = get_queried_object();
			if ( $tag && isset( $tag->term_id ) ) {
				$attributes[ $prefix . 'wp.taxonomy.tag.id' ] = (string) $tag->term_id;
			}
		}

		// Custom taxonomy context
		if ( is_tax() ) {
			if ( is_object( $wp_query->tax_query ) && ! empty( $wp_query->tax_query->queried_terms ) ) {
				$tax   = key( $wp_query->tax_query->queried_terms );
				$terms = $wp_query->tax_query->queried_terms[ $tax ]['terms'];

				$attributes[ $prefix . 'wp.taxonomy.name' ] = $tax;
				$attributes[ $prefix . 'wp.taxonomy.term' ] = is_array( $terms ) ? implode( ',', $terms ) : $terms;
			}
		}

		// Search context
		if ( is_search() ) {
			if ( isset( $wp_query->query['s'] ) ) {
				// Sanitize search query
				$search_query = wp_strip_all_tags( $wp_query->query['s'] );
				$search_query = substr( $search_query, 0, 100 ); // Limit length

				$attributes[ $prefix . 'wp.search.query' ] = $search_query;
			}

			// Add result count
			$attributes[ $prefix . 'wp.search.results' ] = (int) $wp_query->found_posts;
		}

		// Author context
		if ( is_author() ) {
			$author = get_queried_object();
			if ( $author && isset( $author->ID ) ) {
				$attributes[ $prefix . 'wp.author.id' ] = (string) $author->ID;

				if ( defined( 'WP_OTEL_TRACK_AUTHOR_NAME' ) && WP_OTEL_TRACK_AUTHOR_NAME ) {
					$attributes[ $prefix . 'wp.author.name' ] = $author->display_name;
				}
			}
		}

		// Post type archive context
		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( $post_type ) {
				$attributes[ $prefix . 'wp.archive.post_type' ] = is_array( $post_type ) ? implode( ',', $post_type ) : $post_type;
			}
		}

		// Date archive context
		if ( is_date() ) {
			if ( is_year() ) {
				$attributes[ $prefix . 'wp.archive.date.year' ] = get_query_var( 'year' );
			}
			if ( is_month() ) {
				$attributes[ $prefix . 'wp.archive.date.month' ] = get_query_var( 'monthnum' );
			}
			if ( is_day() ) {
				$attributes[ $prefix . 'wp.archive.date.day' ] = get_query_var( 'day' );
			}
		}

		return $attributes;
	}
}
