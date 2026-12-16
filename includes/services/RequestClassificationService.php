<?php
/**
 * Request Classification Service
 *
 * Classifies and tags different types of WordPress requests including
 * web, AJAX, cron, CLI, REST API, admin, and XML-RPC.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

/**
 * Request Classification Service Class
 *
 * Classifies request types (web, ajax, cron, cli, etc.) and adds appropriate tags.
 */
class RequestClassificationService {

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

		// Hook early to classify request type
		add_action( 'plugins_loaded', [ $this, 'set_request_classification' ], 10 );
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
	 * Set request classification attributes
	 */
	public function set_request_classification() {
		if ( ! $this->span_manager->is_active() ) {
			return;
		}

		$prefix       = $this->get_prefix();
		$request_type = $this->determine_request_type();

		$attributes = [
			$prefix . 'http.request.type' => $request_type,
		];

		// Add additional context based on request type
		if ( 'ajax' === $request_type ) {
			$attributes[ $prefix . 'wp.ajax.action' ] = $this->get_ajax_action();
		} elseif ( 'cron' === $request_type ) {
			$attributes[ $prefix . 'wp.cron.execution_method' ] = $this->get_cron_execution_method();
		}

		/**
		 * Filter request classification attributes
		 *
		 * @param array $attributes Request classification attributes
		 * @param string $request_type Request type
		 */
		$attributes = apply_filters( 'wp_otel_request_attributes', $attributes, $request_type );

		$this->span_manager->add_span_attributes( $attributes );
	}

	/**
	 * Determine the type of request
	 *
	 * @return string
	 */
	private function determine_request_type() {
		// Check for AJAX
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return 'ajax';
		}

		// Check for cron (both wp-cron.php and WP-CLI cron commands)
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return 'cron';
		}

		// Check for WP-CLI
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			// Check if this is a cron-related CLI command
			if ( $this->is_cli_cron_command() ) {
				return 'cron';
			}
			return 'cli';
		}

		// Check for Gearman (if still in use)
		if ( defined( 'WP_GEARS' ) && WP_GEARS ) {
			return 'gearman';
		}

		// Check for REST API
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}

		// Check for XML-RPC
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return 'xmlrpc';
		}

		// Default to web request
		return 'web';
	}

	/**
	 * Check if current WP-CLI command is a cron command.
	 *
	 * @return bool True if CLI cron command.
	 */
	private function is_cli_cron_command() {
		if ( isset( $_SERVER['argv'] ) && is_array( $_SERVER['argv'] ) ) {
			$args = implode( ' ', $_SERVER['argv'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only searched for a fixed string.
			return strpos( $args, 'cron' ) !== false;
		}
		return false;
	}

	/**
	 * Get the cron execution method (wp-cron.php or WP-CLI).
	 *
	 * @return string Execution method.
	 */
	private function get_cron_execution_method() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'wp-cli';
		}
		return 'wp-cron.php';
	}

	/**
	 * Get the AJAX action if available
	 *
	 * @return string
	 */
	private function get_ajax_action() {
		// Check $_POST first (AJAX typically uses POST), then $_GET.
		$action = sanitize_key( wp_unslash( $_POST['action'] ?? $_GET['action'] ?? '' ) );
		if ( ! empty( $action ) ) {
			return $action;
		}

		return 'unknown';
	}
}
