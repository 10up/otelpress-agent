<?php
/**
 * Logging Service
 *
 * Handles log export to OTEL collector with automatic trace context correlation.
 *
 * @package OPA
 */

namespace OPA\Services;

use OPA\VendorPrefixed\OpenTelemetry\API\Globals;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\LoggerInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\Severity;

/**
 * LoggingService Class
 *
 * Provides structured logging to OTEL collector with trace correlation.
 */
class LoggingService {

	/**
	 * Span manager instance.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Config instance.
	 *
	 * @var \OPA\Config
	 */
	private $config;

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface|null
	 */
	private $logger = null;

	/**
	 * Constructor.
	 *
	 * @param SpanManager $span_manager Span manager instance.
	 * @param \OPA\Config $config Configuration instance.
	 */
	public function __construct( SpanManager $span_manager, \OPA\Config $config ) {
		$this->span_manager = $span_manager;
		$this->config       = $config;

		// Get logger from global provider.
		try {
			$logger_provider = Globals::loggerProvider();
			if ( $logger_provider ) {
				$this->logger = $logger_provider->getLogger( 'WordPress', OPA_VERSION );
			}
		} catch ( \Exception $e ) {
			// Logging stays disabled when the logger cannot be created.
		}
	}

	/**
	 * Check if logging service is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return null !== $this->logger;
	}

	/**
	 * Emit a log record.
	 *
	 * @param string $level Log level (debug, info, warning, error, critical).
	 * @param string $message Log message.
	 * @param array  $context Optional context attributes.
	 * @return bool True if successful.
	 */
	public function log( $level, $message, array $context = array() ) {
		if ( ! $this->is_active() ) {
			return false;
		}

		try {
			// Map level to severity.
			$severity = $this->map_severity( $level );

			// Get trace context from current span.
			$attributes = $this->get_trace_context();

			// Add custom context.
			if ( ! empty( $context ) ) {
				$attributes = array_merge( $attributes, $context );
			}

			// Create and emit log record.
			$log_record = ( new \OPA\VendorPrefixed\OpenTelemetry\API\Logs\LogRecord( $message ) )
				->setSeverityNumber( $severity )
				->setAttributes( $attributes );

			$this->logger->emit( $log_record );

			return true;

		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Log debug message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public function debug( $message, array $context = array() ) {
		return $this->log( 'debug', $message, $context );
	}

	/**
	 * Log info message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public function info( $message, array $context = array() ) {
		return $this->log( 'info', $message, $context );
	}

	/**
	 * Log warning message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public function warning( $message, array $context = array() ) {
		return $this->log( 'warning', $message, $context );
	}

	/**
	 * Log error message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public function error( $message, array $context = array() ) {
		return $this->log( 'error', $message, $context );
	}

	/**
	 * Log critical message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return bool
	 */
	public function critical( $message, array $context = array() ) {
		return $this->log( 'critical', $message, $context );
	}

	/**
	 * Get trace context from current span.
	 *
	 * @return array Trace context attributes.
	 */
	private function get_trace_context() {
		$attributes = array();

		if ( ! $this->span_manager->is_active() ) {
			return $attributes;
		}

		$span = $this->span_manager->get_current_span();
		if ( ! $span ) {
			return $attributes;
		}

		$context = $span->getContext();
		if ( $context ) {
			$attributes['trace_id'] = $context->getTraceId();
			$attributes['span_id']  = $context->getSpanId();
		}

		return $attributes;
	}

	/**
	 * Map log level to OpenTelemetry severity.
	 *
	 * @param string $level Log level string.
	 * @return int Severity constant.
	 */
	private function map_severity( $level ) {
		$map = array(
			'debug'     => Severity::DEBUG,
			'info'      => Severity::INFO,
			'notice'    => Severity::INFO,
			'warning'   => Severity::WARN,
			'error'     => Severity::ERROR,
			'critical'  => Severity::FATAL,
			'alert'     => Severity::FATAL,
			'emergency' => Severity::FATAL,
		);

		$normalized_level = strtolower( $level );
		return $map[ $normalized_level ] ?? Severity::INFO;
	}
}
