<?php
/**
 * Span Manager Service
 *
 * Manages access to the current OpenTelemetry span and provides
 * helper methods for updating span names and attributes.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

use OPA\VendorPrefixed\OpenTelemetry\API\Trace\Span;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Context;

/**
 * Span Manager Class
 *
 * Manages access to the current OpenTelemetry span.
 */
class SpanManager {

	/**
	 * Get the current active span
	 *
	 * @return SpanInterface|null
	 */
	public function get_current_span() {
		try {
			return Span::getCurrent();
		} catch ( \Throwable $e ) {
			// OTel not initialized or no active span
			return null;
		}
	}

	/**
	 * Update the name of the current span (typically the root span)
	 *
	 * @param string $name New span name
	 * @return bool Success status
	 */
	public function update_span_name( $name ) {
		$span = $this->get_current_span();
		if ( ! $span ) {
			return false;
		}

		try {
			$span->updateName( $name );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Add an attribute to the current span
	 *
	 * @param string $key Attribute key
	 * @param mixed  $value Attribute value
	 * @return bool Success status
	 */
	public function add_span_attribute( $key, $value ) {
		$span = $this->get_current_span();
		if ( ! $span ) {
			return false;
		}

		try {
			$span->setAttribute( $key, $value );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Add multiple attributes to the current span
	 *
	 * @param array $attributes Associative array of attributes
	 * @return bool Success status
	 */
	public function add_span_attributes( array $attributes ) {
		$span = $this->get_current_span();
		if ( ! $span ) {
			return false;
		}

		try {
			foreach ( $attributes as $key => $value ) {
				$span->setAttribute( $key, $value );
			}
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Record an exception on the current span
	 *
	 * @param \Throwable $exception Exception to record
	 * @param array      $attributes Optional additional attributes
	 * @return bool Success status
	 */
	public function record_exception( \Throwable $exception, array $attributes = array() ) {
		$span = $this->get_current_span();
		if ( ! $span ) {
			return false;
		}

		try {
			$span->recordException( $exception, $attributes );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Set the span status
	 *
	 * @param string $code Status code (OK, ERROR, UNSET)
	 * @param string $description Optional status description
	 * @return bool Success status
	 */
	public function set_span_status( $code, $description = '' ) {
		$span = $this->get_current_span();
		if ( ! $span ) {
			return false;
		}

		try {
			$span->setStatus( $code, $description );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Add an event to the current span
	 *
	 * @param string $name Event name
	 * @param array  $attributes Event attributes
	 * @return bool Success status
	 */
	public function add_span_event( $name, array $attributes = array() ) {
		$span = $this->get_current_span();
		if ( ! $span ) {
			return false;
		}

		try {
			$span->addEvent( $name, $attributes );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Check if OpenTelemetry instrumentation is active
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->get_current_span() !== null;
	}
}
