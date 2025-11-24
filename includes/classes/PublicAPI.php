<?php
/**
 * Public API
 *
 * Provides global helper functions for developers to interact with OpenTelemetry.
 *
 * @package OPA
 */

namespace OPA;

use OPA\Services\SpanManager;
use OPA\Services\LoggingService;

/**
 * PublicAPI Class
 *
 * Static API for adding custom instrumentation.
 */
class PublicAPI {

	/**
	 * Span manager instance.
	 *
	 * @var SpanManager|null
	 */
	private static $span_manager = null;

	/**
	 * Logging service instance.
	 *
	 * @var LoggingService|null
	 */
	private static $logging_service = null;

	/**
	 * Initialize the API.
	 *
	 * @param SpanManager          $span_manager Span manager instance.
	 * @param LoggingService|null $logging_service Logging service instance.
	 * @return void
	 */
	public static function init( SpanManager $span_manager, ?LoggingService $logging_service = null ) {
		self::$span_manager    = $span_manager;
		self::$logging_service = $logging_service;
	}

	/**
	 * Add a single attribute to the current span.
	 *
	 * @param string $key Attribute key.
	 * @param mixed  $value Attribute value.
	 * @return bool True if successful.
	 */
	public static function add_span_attribute( $key, $value ) {
		if ( ! self::$span_manager ) {
			return false;
		}

		return self::$span_manager->add_span_attribute( $key, $value );
	}

	/**
	 * Add multiple attributes to the current span.
	 *
	 * @param array $attributes Associative array of attributes.
	 * @return bool True if successful.
	 */
	public static function add_span_attributes( array $attributes ) {
		if ( ! self::$span_manager ) {
			return false;
		}

		return self::$span_manager->add_span_attributes( $attributes );
	}

	/**
	 * Get the current span.
	 *
	 * @return \OPA\Vendor_Prefixed\OpenTelemetry\API\Trace\SpanInterface|null
	 */
	public static function get_current_span() {
		if ( ! self::$span_manager ) {
			return null;
		}

		return self::$span_manager->get_current_span();
	}

	/**
	 * Record an error.
	 *
	 * @param string          $message Error message.
	 * @param \Throwable|null $exception Optional exception object.
	 * @return bool True if successful.
	 */
	public static function record_error( $message, ?\Throwable $exception = null ) {
		if ( ! self::$span_manager ) {
			return false;
		}

		if ( $exception ) {
			return self::$span_manager->record_exception( $exception );
		}

		return self::$span_manager->add_span_attribute( 'error.message', $message );
	}

	/**
	 * Check if instrumentation is active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return null !== self::$span_manager && self::$span_manager->is_active();
	}

	/**
	 * Log a message to OTEL collector.
	 *
	 * @param string $level Log level (debug, info, warning, error, critical).
	 * @param string $message Log message.
	 * @param array  $context Optional context attributes.
	 * @return bool True if successful.
	 */
	public static function log( $level, $message, array $context = array() ) {
		if ( ! self::$logging_service ) {
			return false;
		}

		return self::$logging_service->log( $level, $message, $context );
	}

	/**
	 * Log debug message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public static function debug( $message, array $context = array() ) {
		return self::log( 'debug', $message, $context );
	}

	/**
	 * Log info message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public static function info( $message, array $context = array() ) {
		return self::log( 'info', $message, $context );
	}

	/**
	 * Log warning message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public static function warning( $message, array $context = array() ) {
		return self::log( 'warning', $message, $context );
	}

	/**
	 * Log error message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public static function error( $message, array $context = array() ) {
		return self::log( 'error', $message, $context );
	}

	/**
	 * Log critical message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public static function critical( $message, array $context = array() ) {
		return self::log( 'critical', $message, $context );
	}
}
