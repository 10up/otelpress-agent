<?php
/**
 * Error Recording Service
 *
 * Handles error recording and exception tracking in OpenTelemetry spans.
 * Records PHP errors, warnings, and uncaught exceptions with full context.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

use OPA\VendorPrefixed\OpenTelemetry\API\Trace\StatusCode;

/**
 * Error Recording Service Class
 *
 * Handles error recording and exception tracking.
 */
class ErrorRecordingService {

	/**
	 * Span manager.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Error count limiter.
	 *
	 * @var int
	 */
	private $error_count = 0;

	/**
	 * Maximum errors to record per request.
	 *
	 * @var int
	 */
	private $max_errors = 10;

	/**
	 * Previous error handler.
	 *
	 * @var callable|null
	 */
	private $previous_error_handler = null;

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

		// Hook into WordPress error handling
		add_action( 'wp_die_handler', [ $this, 'record_wp_die' ], 1 );

		// Set custom error and exception handlers
		$this->setup_error_handlers();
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
	 * Set up custom error and exception handlers
	 */
	private function setup_error_handlers() {
		// Only set up if not in CLI mode (WP-CLI has its own error handling)
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		// Set exception handler
		set_exception_handler( [ $this, 'handle_exception' ] );

		// Set custom error handler (save previous handler to chain calls)
		$this->previous_error_handler = set_error_handler( [ $this, 'handle_error' ] );
	}

	/**
	 * Handle uncaught exceptions
	 *
	 * @param \Throwable $exception The uncaught exception.
	 * @throws \Throwable Always, so WordPress can handle the exception.
	 */
	public function handle_exception( \Throwable $exception ) {
		$this->record_error( $exception->getMessage(), $exception );

		// Re-throw to allow WordPress to handle it
		throw $exception;
	}

	/**
	 * Handle PHP errors (warnings, notices, etc.)
	 *
	 * @param int    $errno   Error level.
	 * @param string $errstr  Error message.
	 * @param string $errfile File where error occurred.
	 * @param int    $errline Line number where error occurred.
	 * @return bool Whether to prevent default PHP error handler.
	 */
	public function handle_error( $errno, $errstr, $errfile, $errline ) {
		// Skip if error reporting is disabled for this error level.
		if ( ! ( error_reporting() & $errno ) ) {
			return false;
		}

		// Limit errors per request.
		if ( $this->error_count >= $this->max_errors ) {
			return false;
		}

		// Map PHP error codes to names.
		$error_names = array(
			E_ERROR             => 'E_ERROR',
			E_WARNING           => 'E_WARNING',
			E_PARSE             => 'E_PARSE',
			E_NOTICE            => 'E_NOTICE',
			E_CORE_ERROR        => 'E_CORE_ERROR',
			E_CORE_WARNING      => 'E_CORE_WARNING',
			E_COMPILE_ERROR     => 'E_COMPILE_ERROR',
			E_COMPILE_WARNING   => 'E_COMPILE_WARNING',
			E_USER_ERROR        => 'E_USER_ERROR',
			E_USER_WARNING      => 'E_USER_WARNING',
			E_USER_NOTICE       => 'E_USER_NOTICE',
			E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
			E_DEPRECATED        => 'E_DEPRECATED',
			E_USER_DEPRECATED   => 'E_USER_DEPRECATED',
		);

		// The E_STRICT constant is deprecated since PHP 8.4 and referencing it emits a
		// deprecation notice, so its value (2048) is used instead.
		$error_names[2048] = 'E_STRICT';

		$error_type = $error_names[ $errno ] ?? 'UNKNOWN';

		// Record error as span event.
		if ( $this->span_manager->is_active() ) {
			++$this->error_count;

			$prefix = $this->get_prefix();

			// Add error as span event.
			$this->span_manager->add_span_event(
				'exception',
				array(
					'exception.type'        => $error_type,
					'exception.message'     => $errstr,
					'code.filepath'         => $errfile,
					'code.lineno'           => $errline,
					$prefix . 'error.level' => $errno,
				)
			);

			// Set span status to error for warnings and above.
			if ( $errno & ( E_WARNING | E_USER_WARNING | E_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR ) ) {
				$this->span_manager->set_span_status(
					StatusCode::STATUS_ERROR,
					sprintf( '%s: %s', $error_type, $errstr )
				);
			}
		}

		// Call previous error handler if it exists.
		if ( $this->previous_error_handler ) {
			return call_user_func(
				$this->previous_error_handler,
				$errno,
				$errstr,
				$errfile,
				$errline
			);
		}

		// Return false to allow PHP's default error handler to run.
		return false;
	}

	/**
	 * Record wp_die calls
	 *
	 * @param string $function The current wp_die handler.
	 * @return string
	 */
	public function record_wp_die( $function ) {
		if ( $this->span_manager->is_active() ) {
			$prefix = $this->get_prefix();
			$this->span_manager->add_span_attribute( $prefix . 'wp.error.wp_die', true );
			$this->span_manager->set_span_status( StatusCode::STATUS_ERROR, 'WordPress wp_die() called' );
		}

		return $function;
	}

	/**
	 * Record an error or exception
	 *
	 * @param string          $message Error message
	 * @param \Throwable|null $exception Optional exception object
	 * @return bool Success status
	 */
	public function record_error( $message, ?\Throwable $exception = null ) {
		// Limit errors per request
		if ( $this->error_count >= $this->max_errors ) {
			return false;
		}

		if ( ! $this->span_manager->is_active() ) {
			return false;
		}

		++$this->error_count;

		$prefix = $this->get_prefix();

		// Record exception if provided
		if ( $exception ) {
			$this->span_manager->record_exception(
				$exception,
				[
					$prefix . 'error.type'    => get_class( $exception ),
					$prefix . 'error.message' => $message,
				]
			);
		} else {
			// Record as span attribute if no exception object
			$this->span_manager->add_span_attributes(
				[
					$prefix . 'error.message' => $message,
					$prefix . 'error.count'   => $this->error_count,
				]
			);
		}

		// Set span status to error
		$this->span_manager->set_span_status( StatusCode::STATUS_ERROR, $message );

		return true;
	}

	/**
	 * Get current error count
	 *
	 * @return int
	 */
	public function get_error_count() {
		return $this->error_count;
	}
}
