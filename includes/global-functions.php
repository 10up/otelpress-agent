<?php
/**
 * Global Helper Functions
 *
 * Provides global helper functions for developers to interact with OpenTelemetry.
 * These functions are in the global namespace for easy access.
 *
 * @package OPA
 */

// Do nothing outside WordPress. This file is also loaded by the Composer autoloader,
// so `return` is used instead of `exit` to keep command-line tools (PHPCS, PHPUnit) working.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! function_exists( 'wp_otel_add_span_attribute' ) ) {
	/**
	 * Add a single attribute to the current span.
	 *
	 * @param string $key Attribute key.
	 * @param mixed  $value Attribute value.
	 * @return bool
	 */
	function wp_otel_add_span_attribute( $key, $value ) {
		return \OPA\PublicAPI::add_span_attribute( $key, $value );
	}
}

if ( ! function_exists( 'wp_otel_add_span_attributes' ) ) {
	/**
	 * Add multiple attributes to the current span.
	 *
	 * @param array $attributes Associative array of attributes.
	 * @return bool
	 */
	function wp_otel_add_span_attributes( array $attributes ) {
		return \OPA\PublicAPI::add_span_attributes( $attributes );
	}
}

if ( ! function_exists( 'wp_otel_get_current_span' ) ) {
	/**
	 * Get the current span object.
	 *
	 * @return \OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanInterface|null
	 */
	function wp_otel_get_current_span() {
		return \OPA\PublicAPI::get_current_span();
	}
}

if ( ! function_exists( 'wp_otel_record_error' ) ) {
	/**
	 * Record an error on the current span.
	 *
	 * @param string          $message Error message.
	 * @param \Throwable|null $exception Optional exception object.
	 * @return bool
	 */
	function wp_otel_record_error( $message, ?\Throwable $exception = null ) {
		return \OPA\PublicAPI::record_error( $message, $exception );
	}
}

if ( ! function_exists( 'wp_otel_is_active' ) ) {
	/**
	 * Check if OpenTelemetry instrumentation is active.
	 *
	 * @return bool
	 */
	function wp_otel_is_active() {
		return \OPA\PublicAPI::is_active();
	}
}

if ( ! function_exists( 'wp_otel_log' ) ) {
	/**
	 * Log a message to OTEL collector.
	 *
	 * @param string $level Log level (debug, info, warning, error, critical).
	 * @param string $message Log message.
	 * @param array  $context Optional context attributes.
	 * @return bool
	 */
	function wp_otel_log( $level, $message, array $context = array() ) {
		return \OPA\PublicAPI::log( $level, $message, $context );
	}
}

if ( ! function_exists( 'wp_otel_debug' ) ) {
	/**
	 * Log debug message to OTEL collector.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	function wp_otel_debug( $message, array $context = array() ) {
		return \OPA\PublicAPI::debug( $message, $context );
	}
}

if ( ! function_exists( 'wp_otel_info' ) ) {
	/**
	 * Log info message to OTEL collector.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	function wp_otel_info( $message, array $context = array() ) {
		return \OPA\PublicAPI::info( $message, $context );
	}
}

if ( ! function_exists( 'wp_otel_warning' ) ) {
	/**
	 * Log warning message to OTEL collector.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	function wp_otel_warning( $message, array $context = array() ) {
		return \OPA\PublicAPI::warning( $message, $context );
	}
}

if ( ! function_exists( 'wp_otel_error' ) ) {
	/**
	 * Log error message to OTEL collector.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	function wp_otel_error( $message, array $context = array() ) {
		return \OPA\PublicAPI::error( $message, $context );
	}
}

if ( ! function_exists( 'wp_otel_critical' ) ) {
	/**
	 * Log critical message to OTEL collector.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	function wp_otel_critical( $message, array $context = array() ) {
		return \OPA\PublicAPI::critical( $message, $context );
	}
}
