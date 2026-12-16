<?php
/**
 * Transaction Naming Service
 *
 * Provides rich, descriptive transaction names for WordPress requests.
 * Differentiates between frontend, admin, REST API, and AJAX requests.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

/**
 * Transaction Naming Service Class
 *
 * Handles rich transaction naming for WordPress requests based on context.
 */
class TransactionNamingService {

	/**
	 * Span manager.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Constructor
	 *
	 * @param SpanManager $span_manager Span manager.
	 */
	public function __construct( SpanManager $span_manager ) {
		$this->span_manager = $span_manager;

		// Hook into WordPress routing
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			add_action( 'plugins_loaded', [ $this, 'set_cron_transaction' ], 10 );
		} elseif ( is_admin() ) {
			add_action( 'admin_init', [ $this, 'set_admin_transaction' ], 10 );
		} else {
			add_action( 'template_redirect', [ $this, 'set_frontend_transaction' ], 10 );
			add_action( 'rest_api_init', [ $this, 'set_rest_api_transaction' ], 10 );
		}
	}

	/**
	 * Set transaction name for frontend requests
	 */
	public function set_frontend_transaction() {
		global $wp_query;

		if ( ! $wp_query ) {
			return;
		}

		$transaction = $this->determine_frontend_transaction( $wp_query );

		if ( $transaction ) {
			/**
			 * Filter the frontend transaction name
			 *
			 * @param string $transaction Transaction name
			 * @param \WP_Query $wp_query The main query
			 */
			$transaction = apply_filters( 'wp_otel_transaction_name', $transaction, $wp_query );
			$this->span_manager->update_span_name( $transaction );
		}
	}

	/**
	 * Determine transaction name based on WordPress query
	 *
	 * @param \WP_Query $wp_query The main query.
	 * @return string|null
	 */
	private function determine_frontend_transaction( $wp_query ) {
		// Check for sitemap first
		if ( $wp_query->get( 'sitemap', false ) ) {
			return 'WordPress: Sitemap';
		}

		// Home page detection
		if ( is_front_page() && is_home() ) {
			return 'WordPress: Default Home';
		}

		if ( is_front_page() ) {
			return 'WordPress: Front Page';
		}

		if ( is_home() ) {
			return 'WordPress: Blog';
		}

		// Single post/CPT
		if ( is_single() ) {
			$post_type = ! empty( $wp_query->query['post_type'] )
				? $wp_query->query['post_type']
				: 'post';
			return 'WordPress: Single - ' . $post_type;
		}

		// Page
		if ( is_page() ) {
			return 'WordPress: Page';
		}

		// Archives
		if ( is_post_type_archive() ) {
			$post_type = post_type_archive_title( '', false );
			return 'WordPress: Archive - ' . $post_type;
		}

		if ( is_date() ) {
			return 'WordPress: Date Archive';
		}

		if ( is_category() ) {
			return 'WordPress: Category';
		}

		if ( is_tag() ) {
			return 'WordPress: Tag';
		}

		if ( is_tax() ) {
			$tax = is_object( $wp_query->tax_query ) && ! empty( $wp_query->tax_query->queried_terms )
				? key( $wp_query->tax_query->queried_terms )
				: 'taxonomy';
			return 'WordPress: Tax - ' . $tax;
		}

		if ( is_author() ) {
			return 'WordPress: Author Archive';
		}

		// Search
		if ( is_search() ) {
			return 'WordPress: Search';
		}

		// Feed
		if ( is_feed() ) {
			return 'WordPress: Feed';
		}

		// 404
		if ( is_404() ) {
			return 'WordPress: 404';
		}

		// Default fallback
		return 'WordPress: Frontend';
	}

	/**
	 * Set transaction name for admin requests
	 */
	public function set_admin_transaction() {
		global $pagenow, $typenow, $taxnow;

		// Determine action
		$action = $this->get_admin_action();

		$transaction = null;

		// Determine transaction based on page
		switch ( $pagenow ) {
			case 'post.php':
			case 'post-new.php':
				$transaction = 'WordPress: Admin - ' . ( $typenow ? $typenow : 'post' ) . '/' . $action;
				break;

			case 'edit-tags.php':
			case 'term.php':
				$transaction = 'WordPress: Admin - ' . ( $taxnow ? $taxnow : 'taxonomy' ) . '/' . $action;
				break;

			case 'admin-ajax.php':
				if ( $action ) {
					$transaction = 'WordPress: Admin AJAX - ' . $action;
				} else {
					$transaction = 'WordPress: Admin AJAX';
				}
				break;

			default:
				if ( defined( 'DOING_AJAX' ) && DOING_AJAX && $action ) {
					$transaction = 'WordPress: Admin AJAX - ' . $action;
				} elseif ( is_network_admin() ) {
					$transaction = 'WordPress: Network Dashboard';
				} else {
					$transaction = 'WordPress: Admin Dashboard';
				}
				break;
		}

		if ( $transaction ) {
			/**
			 * Filter the admin transaction name
			 *
			 * @param string $transaction Transaction name
			 * @param string $pagenow Current admin page
			 */
			$transaction = apply_filters( 'wp_otel_admin_transaction_name', $transaction, $pagenow );
			$this->span_manager->update_span_name( $transaction );
		}
	}

	/**
	 * Set transaction name for REST API requests
	 */
	public function set_rest_api_transaction() {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return;
		}

		// Extract REST route from request URI
		$route = $this->extract_rest_route();

		if ( $route ) {
			$transaction = 'WordPress: REST API - ' . $route;
		} else {
			$transaction = 'WordPress: REST API';
		}

		/**
		 * Filter the REST API transaction name
		 *
		 * @param string $transaction Transaction name
		 * @param string $route REST route
		 */
		$transaction = apply_filters( 'wp_otel_rest_transaction_name', $transaction, $route );
		$this->span_manager->update_span_name( $transaction );
	}

	/**
	 * Get the current admin action
	 *
	 * @return string
	 */
	private function get_admin_action() {
		$action = '';

		// Check $_POST first (admin forms), then $_GET (links).
		$request_action = sanitize_key( wp_unslash( $_POST['action'] ?? $_GET['action'] ?? '' ) );
		if ( ! empty( $request_action ) && '-1' !== $request_action ) {
			$action = $request_action;
		} else {
			$request_action2 = sanitize_key( wp_unslash( $_POST['action2'] ?? $_GET['action2'] ?? '' ) );
			if ( ! empty( $request_action2 ) && '-1' !== $request_action2 ) {
				$action = $request_action2;
			}
		}

		return $action;
	}

	/**
	 * Extract REST route from request URI
	 *
	 * @return string
	 */
	private function extract_rest_route() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only used to name the span; invalid UTF-8 is removed because a span containing it cannot be exported.
		$request_uri = wp_check_invalid_utf8( wp_unslash( $_SERVER['REQUEST_URI'] ), true );
		$rest_prefix = rest_get_url_prefix();

		// Find REST prefix in URI
		$rest_pos = strpos( $request_uri, '/' . $rest_prefix . '/' );
		if ( false === $rest_pos ) {
			return '';
		}

		// Extract everything after REST prefix
		$route = substr( $request_uri, $rest_pos + strlen( $rest_prefix ) + 2 );

		// Remove query string
		$route = strtok( $route, '?' );

		return $route;
	}

	/**
	 * Set transaction name for cron requests
	 */
	public function set_cron_transaction() {
		// Default cron transaction name
		$transaction = 'WordPress: Cron Run';

		/**
		 * Filter the cron transaction name
		 *
		 * @param string $transaction Transaction name
		 */
		$transaction = apply_filters( 'wp_otel_cron_transaction_name', $transaction );

		$this->span_manager->update_span_name( $transaction );
	}
}
