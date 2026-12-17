<?php
/**
 * OpenTelemetry Bootstrap
 *
 * Initializes the OpenTelemetry SDK and creates the root span for WordPress requests.
 * Must be initialized before WordPress loads (from wp-config.php).
 *
 * @package OPA
 */

namespace OPA;

// Define version constant if not already defined (when loaded from wp-config.php).
if ( ! defined( 'OPA_VERSION' ) ) {
	define( 'OPA_VERSION', '1.0.2' );
}

use OPA\VendorPrefixed\OpenTelemetry\API\Globals;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanKind;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\StatusCode;
use OPA\VendorPrefixed\OpenTelemetry\Context\Context;
use OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\LogsExporter;
use OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\SpanExporter;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\Attributes;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LoggerProviderBuilder;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LoggerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\Processor\BatchLogRecordProcessor;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Sampler\AlwaysOnSampler;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Sampler\ParentBased;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\TracerProvider;
use OPA\VendorPrefixed\OpenTelemetry\SemConv\ResourceAttributes;

/**
 * Bootstrap Class
 *
 * Singleton responsible for initializing OpenTelemetry SDK.
 */
class Bootstrap {

	/**
	 * Singleton instance.
	 *
	 * @var Bootstrap|null
	 */
	private static $instance = null;

	/**
	 * Configuration instance.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Tracer provider.
	 *
	 * @var TracerProvider|null
	 */
	private $tracer_provider = null;

	/**
	 * Span processor.
	 *
	 * @var BatchSpanProcessor|null
	 */
	private $span_processor = null;

	/**
	 * Logger provider.
	 *
	 * @var LoggerProviderInterface|null
	 */
	private $logger_provider = null;

	/**
	 * Log processor.
	 *
	 * @var BatchLogRecordProcessor|null
	 */
	private $log_processor = null;

	/**
	 * Root span for the HTTP request.
	 *
	 * @var \OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanInterface|null
	 */
	private $root_span = null;

	/**
	 * Root scope for context activation.
	 *
	 * @var \OPA\VendorPrefixed\OpenTelemetry\Context\ScopeInterface|null
	 */
	private $root_scope = null;

	/**
	 * Whether OpenTelemetry is active.
	 *
	 * @var bool
	 */
	private $active = false;

	/**
	 * Whether shutdown has been called.
	 *
	 * @var bool
	 */
	private $shutdown_called = false;

	/**
	 * Whether early instrumentation hooks have been registered.
	 *
	 * @var bool
	 */
	private $early_instrumentation_registered = false;

	/**
	 * Get singleton instance.
	 *
	 * @param Config|null $config Configuration instance.
	 * @return Bootstrap
	 */
	public static function get_instance( ?Config $config = null ) {
		if ( null === self::$instance ) {
			if ( null === $config ) {
				$config = new Config();
			}
			self::$instance = new self( $config );
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @param Config $config Configuration instance.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Initialize OpenTelemetry SDK.
	 *
	 * Must be called before WordPress loads.
	 *
	 * @return bool True if initialization succeeded.
	 */
	public function initialize() {
		// Check if OpenTelemetry classes are available.
		if ( ! class_exists( 'OPA\VendorPrefixed\OpenTelemetry\API\Globals' ) ) {
			return false;
		}

		try {
			// Set environment variables for auto-instrumentation.
			$this->set_environment_variables();

			// Create resource.
			$resource = $this->create_resource();

			// Create exporter.
			$exporter = $this->create_exporter();

			// Create span processor.
			$this->span_processor = $this->create_span_processor( $exporter );

			// Create tracer provider.
			$this->tracer_provider = $this->create_tracer_provider( $resource, $this->span_processor );

			// Register tracer provider globally.
			Globals::registerInitializer(
				function ( $configurator ) {
					return $configurator->withTracerProvider( $this->tracer_provider );
				}
			);

			// Initialize logger if log export is enabled.
			if ( $this->config->is_log_export_enabled() ) {
				$log_exporter          = $this->create_log_exporter();
				$this->log_processor   = $this->create_log_processor( $log_exporter );
				$this->logger_provider = $this->create_logger_provider( $resource, $this->log_processor );

				// Register logger provider globally.
				Globals::registerInitializer(
					function ( $configurator ) {
						return $configurator->withLoggerProvider( $this->logger_provider );
					}
				);
			}

			// Create root span for HTTP requests.
			$this->create_root_span();

			// Register error handler for trace ID correlation in logs.
			$this->register_error_handler();

			// CRITICAL: Register low-level instrumentation hooks EARLY
			// Must happen here in wp-config.php, not in plugin hook.
			$this->register_early_instrumentation();

			// Mark as active.
			$this->active = true;

			// Register shutdown function at PHP level (more reliable than WordPress hooks).
			// This ensures spans are exported even if WordPress terminates early.
			register_shutdown_function( array( $this, 'shutdown' ) );

			return true;

		} catch ( \Exception $e ) {
			$this->active = false;
			return false;
		}
	}

	/**
	 * Set environment variables for auto-instrumentation.
	 *
	 * @return void
	 */
	private function set_environment_variables() {
		// Enable auto root span creation for HTTP requests.
		putenv( 'OTEL_PHP_EXPERIMENTAL_AUTO_ROOT_SPAN=true' );

		// Enable extension-based auto-instrumentation.
		putenv( 'OTEL_PHP_AUTOLOAD_ENABLED=true' );

		// Disable generic auto-instrumentations (we use custom threshold-based ones).
		putenv( 'OTEL_PHP_DISABLED_INSTRUMENTATIONS=mysqli,pdo,io' );

		// Suppress OpenTelemetry SDK error logs to prevent stacktraces on export failures.
		// Only log fatal errors, not warnings/info about connection failures.
		putenv( 'OTEL_LOG_LEVEL=none' );
	}

	/**
	 * Create OpenTelemetry resource.
	 *
	 * @return ResourceInfo
	 */
	private function create_resource() {
		// Determine service name based on execution context.
		// Cron jobs get their own service name for better trace separation.
		$service_name = $this->is_cron_context()
			? $this->config->get_cron_service_name()
			: $this->config->get_service_name();

		$attributes = array(
			ResourceAttributes::SERVICE_NAME    => $service_name,
			ResourceAttributes::SERVICE_VERSION => OPA_VERSION,
			'telemetry.sdk.language'            => 'php',
			'telemetry.sdk.name'                => 'opentelemetry',
		);

		// Add environment if specified.
		$environment = $this->config->get_environment();
		if ( ! empty( $environment ) ) {
			$attributes['deployment.environment'] = $environment;
		}

		return ResourceInfo::create( Attributes::create( $attributes ) );
	}

	/**
	 * Check if we're in a cron execution context.
	 *
	 * @return bool True if in cron context.
	 */
	private function is_cron_context() {
		// WordPress wp-cron.php execution.
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return true;
		}

		// WP-CLI cron command execution.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			if ( isset( $_SERVER['argv'] ) && is_array( $_SERVER['argv'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only searched for a fixed string; WordPress may not be loaded yet.
				$args = implode( ' ', $_SERVER['argv'] );
				if ( strpos( $args, 'cron' ) !== false ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Create OTLP exporter.
	 *
	 * @return SpanExporter
	 */
	private function create_exporter() {
		$headers = array( 'Content-Type' => 'application/json' );

		// Use short timeout and minimal retries to prevent blocking on failure.
		$transport = ( new OtlpHttpTransportFactory() )->create(
			$this->config->get_endpoint() . '/v1/traces',
			'application/json',
			$headers,
			null,    // compression
			2.0,     // timeout in seconds
			100,     // retryDelay in ms
			1        // maxRetries
		);

		return new SpanExporter( $transport );
	}

	/**
	 * Create batch span processor.
	 *
	 * @param SpanExporter $exporter Span exporter.
	 * @return BatchSpanProcessor
	 */
	private function create_span_processor( SpanExporter $exporter ) {
		return new BatchSpanProcessor(
			$exporter,
			\OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Time\ClockFactory::getDefault(),
			2048, // maxQueueSize.
			100,  // scheduledDelayMillis - flush every 100ms for faster export.
			2000, // exportTimeoutMillis.
			512   // maxExportBatchSize - batch up to 512 spans.
		);
	}

	/**
	 * Create tracer provider.
	 *
	 * @param ResourceInfo       $resource Resource info.
	 * @param BatchSpanProcessor $processor Span processor.
	 * @return TracerProvider
	 */
	private function create_tracer_provider( ResourceInfo $resource, BatchSpanProcessor $processor ) {
		$sampler = new ParentBased( new AlwaysOnSampler() );

		return TracerProvider::builder()
			->addSpanProcessor( $processor )
			->setResource( $resource )
			->setSampler( $sampler )
			->build();
	}

	/**
	 * Create log exporter.
	 *
	 * @return LogsExporter
	 */
	private function create_log_exporter() {
		$headers = array( 'Content-Type' => 'application/json' );

		// Use short timeout and minimal retries to prevent blocking on failure.
		$transport = ( new OtlpHttpTransportFactory() )->create(
			$this->config->get_endpoint() . '/v1/logs',
			'application/json',
			$headers,
			null,    // compression
			2.0,     // timeout in seconds
			100,     // retryDelay in ms
			1        // maxRetries
		);

		return new LogsExporter( $transport );
	}

	/**
	 * Create batch log record processor.
	 *
	 * @param LogsExporter $exporter Log exporter.
	 * @return BatchLogRecordProcessor
	 */
	private function create_log_processor( LogsExporter $exporter ) {
		return new BatchLogRecordProcessor(
			$exporter,
			\OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Time\ClockFactory::getDefault(),
			2048, // maxQueueSize.
			100,  // scheduledDelayMillis - flush every 100ms for faster export.
			2000, // exportTimeoutMillis.
			512   // maxExportBatchSize - batch up to 512 logs.
		);
	}

	/**
	 * Create logger provider.
	 *
	 * @param ResourceInfo            $resource Resource info.
	 * @param BatchLogRecordProcessor $processor Log processor.
	 * @return LoggerProviderInterface
	 */
	private function create_logger_provider( ResourceInfo $resource, BatchLogRecordProcessor $processor ) {
		return ( new LoggerProviderBuilder() )
			->addLogRecordProcessor( $processor )
			->setResource( $resource )
			->build();
	}

	/**
	 * Create root span for HTTP request.
	 *
	 * Creates and activates the root span that all other spans will nest under.
	 *
	 * @return void
	 */
	private function create_root_span() {
		if ( empty( $_SERVER['REQUEST_METHOD'] ) ) {
			return;
		}

		try {
			$tracer = $this->tracer_provider->getTracer( 'wordpress-http', OPA_VERSION );

			$request_method = $this->get_server_string( 'REQUEST_METHOD', 'GET' );
			$request_uri    = $this->get_server_string( 'REQUEST_URI', '/' );

			// Extract incoming trace context from nginx (W3C Trace Context).
			$parent_context = Context::getCurrent();
			if ( ! empty( $_SERVER['HTTP_TRACEPARENT'] ) ) {
				// Use TraceContextPropagator to extract parent context.
				$propagator = \OPA\VendorPrefixed\OpenTelemetry\API\Trace\Propagation\TraceContextPropagator::getInstance();
				// The propagator validates both headers and discards malformed values; WordPress is not loaded yet.
				$carrier = array(
					'traceparent' => $_SERVER['HTTP_TRACEPARENT'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- See above.
				);
				if ( ! empty( $_SERVER['HTTP_TRACESTATE'] ) ) {
					$carrier['tracestate'] = $_SERVER['HTTP_TRACESTATE']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- See above.
				}
				$parent_context = $propagator->extract( $carrier );
			}

			// Create and start the root span with parent context.
			$this->root_span = $tracer->spanBuilder( $request_method . ' ' . $request_uri )
				->setParent( $parent_context )
				->setSpanKind( SpanKind::KIND_SERVER )
				->startSpan();

			// Activate the span using Context storage.
			// This makes it the parent for all auto-instrumentation.
			$context          = $this->root_span->storeInContext( $parent_context );
			$this->root_scope = Context::storage()->attach( $context );

			// Add basic HTTP attributes.
			$this->root_span->setAttributes(
				array(
					'http.method' => $request_method,
					'http.url'    => $this->get_request_url(),
					'http.target' => $request_uri,
					'http.host'   => $this->get_server_string( 'HTTP_HOST', 'unknown' ),
				)
			);

		} catch ( \Exception $e ) {
			// Silently fail - root span creation is optional.
		}
	}

	/**
	 * Get full request URL.
	 *
	 * @return string
	 */
	private function get_request_url() {
		$protocol = ( isset( $_SERVER['HTTPS'] ) && 'on' === $_SERVER['HTTPS'] ) ? 'https' : 'http';
		$host     = $this->get_server_string( 'HTTP_HOST', 'unknown' );
		$uri      = $this->get_server_string( 'REQUEST_URI', '/' );

		return $protocol . '://' . $host . $uri;
	}

	/**
	 * Get a request value from `$_SERVER` as a valid UTF-8 string.
	 *
	 * The root span is created before WordPress loads, so WordPress sanitizing functions
	 * are not available. The value is only used as telemetry (span name and attributes),
	 * never as output. Invalid UTF-8 is replaced because a span containing it cannot be
	 * exported, which would drop the trace of the whole request.
	 *
	 * @param string $key           Key in `$_SERVER`.
	 * @param string $default_value Value to return when the key is not set.
	 * @return string
	 */
	private function get_server_string( $key, $default_value ) {
		if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
			return $default_value;
		}

		$value = $_SERVER[ $key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Made valid UTF-8 below; see the method description.

		if ( function_exists( 'mb_scrub' ) ) {
			return mb_scrub( $value, 'UTF-8' );
		}

		return (string) preg_replace( '/[^\x20-\x7E]/', '?', $value );
	}

	/**
	 * Shutdown OpenTelemetry.
	 *
	 * Finalizes the root span and ensures all spans are exported.
	 * Should be called on WordPress shutdown hook.
	 *
	 * @return void
	 */
	public function shutdown() {
		if ( $this->shutdown_called || ! $this->active ) {
			return;
		}

		$this->shutdown_called = true;

		try {
			// Finalize root span.
			if ( $this->root_span ) {
				// Add response status code.
				$status_code = http_response_code();
				if ( $status_code ) {
					$this->root_span->setAttribute( 'http.status_code', $status_code );
				}

				// Add aggregate statistics from low-level instrumentation.
				if ( class_exists( 'OPA\LowLevelInstrumentation' ) ) {
					$stats = \OPA\LowLevelInstrumentation::get_stats();
					if ( ! empty( $stats ) ) {
						$this->root_span->setAttributes( $stats );
					}
				}

				// Set span status based on HTTP response code.
				if ( $status_code >= 500 ) {
					$this->root_span->setStatus( StatusCode::STATUS_ERROR, "HTTP $status_code" );
				} else {
					$this->root_span->setStatus( StatusCode::STATUS_OK );
				}

				// Deactivate and end span.
				if ( $this->root_scope ) {
					$this->root_scope->detach();
				}

				$this->root_span->end();
			}

			// Detect if this is an AJAX/async request that needs synchronous export.
			// For AJAX requests, we must wait for export to complete before termination.
			$is_ajax = $this->is_ajax_request();

			// Non-blocking export: Send response to client immediately if in PHP-FPM.
			// Skip for AJAX requests - they need synchronous export to ensure data is captured.
			if ( ! $is_ajax && function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
				// Response sent to client - remaining code runs in background.
			}

			// Trigger export (synchronous for AJAX, non-blocking for regular requests).
			if ( $is_ajax ) {
				// AJAX request: Wait for export to complete to prevent data loss.
				$this->span_processor->forceFlush();
				$this->tracer_provider->shutdown();
			} else {
				// Regular request: Non-blocking export for better performance.
				// Suppress errors since we're running in background after response sent.
				// Note: Some spans may be lost if they haven't been batched yet.
				@$this->span_processor->forceFlush();
				@$this->tracer_provider->shutdown();
			}

			if ( $this->log_processor ) {
				@$this->log_processor->forceFlush();
			}
			if ( $this->logger_provider ) {
				@$this->logger_provider->shutdown();
			}
		} catch ( \Exception $e ) {
			// Silently fail - shutdown errors are not critical.
		}
	}

	/**
	 * Expose trace context to JavaScript for AJAX correlation.
	 *
	 * Exposes the current trace context as window.WP_OTEL_TRACE_CONTEXT
	 * in W3C traceparent format for use in AJAX requests.
	 *
	 * @return void
	 */
	public function expose_trace_context_to_js() {
		if ( ! $this->root_span ) {
			return;
		}

		try {
			$span_context = $this->root_span->getContext();
			$trace_id     = $span_context->getTraceId();
			$span_id      = $span_context->getSpanId();
			$trace_flags  = $span_context->getTraceFlags();

			// Format as W3C traceparent: 00-{trace_id}-{span_id}-{flags}
			$traceparent = sprintf(
				'00-%s-%s-%02x',
				$trace_id,
				$span_id,
				$trace_flags
			);

			// Use inline script to avoid needing to enqueue a separate JS file
			wp_add_inline_script(
				'jquery-core',
				sprintf( 'window.WP_OTEL_TRACE_CONTEXT = %s;', wp_json_encode( $traceparent ) ),
				'before'
			);

		} catch ( \Exception $e ) {
			// Silently fail - trace context exposure is not critical.
		}
	}

	/**
	 * Check if OpenTelemetry is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->active;
	}

	/**
	 * Get tracer provider.
	 *
	 * @return TracerProvider|null
	 */
	public function get_tracer_provider() {
		return $this->tracer_provider;
	}

	/**
	 * Get tracer.
	 *
	 * @param string $name Tracer name.
	 * @param string $version Tracer version.
	 * @return \OPA\VendorPrefixed\OpenTelemetry\API\Trace\TracerInterface|null
	 */
	public function get_tracer( $name = 'WordPress', $version = OPA_VERSION ) {
		if ( ! $this->tracer_provider ) {
			return null;
		}

		return $this->tracer_provider->getTracer( $name, $version );
	}

	/**
	 * Get root span.
	 *
	 * @return \OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanInterface|null
	 */
	public function get_root_span() {
		return $this->root_span;
	}

	/**
	 * Early flush of spans.
	 *
	 * Called early in WordPress shutdown to export root span before response completes.
	 * This ensures root spans are exported even for short-lived requests (like wp-cron.php).
	 *
	 * @return void
	 */
	public function early_flush() {
		if ( ! $this->active || $this->shutdown_called ) {
			return;
		}

		try {
			// Force flush to export all pending spans immediately.
			if ( $this->span_processor && method_exists( $this->span_processor, 'forceFlush' ) ) {
				$this->span_processor->forceFlush();
			}

			// Force flush logs.
			if ( $this->log_processor && method_exists( $this->log_processor, 'forceFlush' ) ) {
				$this->log_processor->forceFlush();
			}
		} catch ( \Exception $e ) {
			// Silently fail - early flush errors are not critical.
		}
	}

	/**
	 * Register error handler for trace ID correlation in logs.
	 *
	 * @return void
	 */
	private function register_error_handler() {
		if ( ! $this->root_span ) {
			return;
		}

		set_error_handler(
			function ( $errno, $errstr, $errfile, $errline ) {
				if ( ! $this->root_span ) {
					return false; // Let PHP handle it.
				}

				// Get current trace context.
				$span_context = $this->root_span->getContext();
				$trace_id     = $span_context->getTraceId();
				$span_id      = $span_context->getSpanId();

				// Log with trace context.
				error_log(
					sprintf(
						'[trace_id=%s span_id=%s] PHP %s: %s in %s on line %d',
						$trace_id,
						$span_id,
						$this->get_error_type_name( $errno ),
						$errstr,
						$errfile,
						$errline
					)
				);

				// Return false to let PHP's normal error handler continue.
				return false;
			}
		);
	}

	/**
	 * Get error type name from error number.
	 *
	 * @param int $errno Error number.
	 * @return string Error type name.
	 */
	private function get_error_type_name( $errno ) {
		$types = array(
			E_ERROR             => 'Error',
			E_WARNING           => 'Warning',
			E_NOTICE            => 'Notice',
			E_USER_ERROR        => 'User Error',
			E_USER_WARNING      => 'User Warning',
			E_USER_NOTICE       => 'User Notice',
			E_RECOVERABLE_ERROR => 'Recoverable Error',
			E_DEPRECATED        => 'Deprecated',
			E_USER_DEPRECATED   => 'User Deprecated',
		);

		return $types[ $errno ] ?? 'Unknown Error';
	}

	/**
	 * Inject trace context into HTTP request headers.
	 *
	 * Adds W3C traceparent header to same-site HTTP requests to enable distributed tracing.
	 * Only injects for requests to the same WordPress site to avoid leaking trace IDs.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array Modified request arguments.
	 */
	public function inject_trace_context( $args, $url ) {
		if ( ! $this->root_span ) {
			return $args;
		}

		// Only inject for same-site requests to avoid leaking trace IDs externally.
		$site_host    = parse_url( home_url(), PHP_URL_HOST );
		$request_host = parse_url( $url, PHP_URL_HOST );

		if ( $site_host !== $request_host ) {
			return $args;
		}

		try {
			// Extract trace context from root span.
			$span_context = $this->root_span->getContext();
			$trace_id     = $span_context->getTraceId();
			$span_id      = $span_context->getSpanId();
			$trace_flags  = $span_context->getTraceFlags();

			// Format as W3C traceparent: 00-{trace_id}-{span_id}-{flags}
			$traceparent = sprintf(
				'00-%s-%s-%02x',
				$trace_id,
				$span_id,
				$trace_flags
			);

			// Add traceparent header.
			if ( ! isset( $args['headers'] ) ) {
				$args['headers'] = array();
			}
			$args['headers']['traceparent'] = $traceparent;

		} catch ( \Exception $e ) {
			// Silently fail - trace propagation is optional.
		}

		return $args;
	}

	/**
	 * Register early instrumentation hooks in wp-config.php.
	 *
	 * This MUST happen before WordPress loads to catch all database queries.
	 *
	 * @return void
	 */
	private function register_early_instrumentation() {
		if ( ! $this->config->is_extension_loaded() ) {
			return;
		}

		if ( ! function_exists( 'OpenTelemetry\Instrumentation\hook' ) ) {
			return;
		}

		if ( ! $this->config->is_enabled( 'low_level_instrumentation' ) ) {
			return;
		}

		// Register all low-level instrumentation hooks.
		// LowLevelInstrumentation works in early context using static properties.
		// Config object already has debug cookie overrides applied via get_early_threshold/get_early_feature.
		\OPA\LowLevelInstrumentation::register_hooks( $this->config );

		// Mark early instrumentation as registered.
		$this->early_instrumentation_registered = true;
	}

	/**
	 * Check if early instrumentation hooks were registered.
	 *
	 * Used by Plugin to determine if late registration should be skipped.
	 *
	 * @return bool True if early instrumentation was registered from wp-config.php.
	 */
	public function has_early_instrumentation() {
		return $this->early_instrumentation_registered;
	}

	/**
	 * Check if current request is an AJAX request.
	 *
	 * Detects WordPress AJAX requests and admin-ajax.php calls.
	 *
	 * @return bool True if this is an AJAX request.
	 */
	private function is_ajax_request() {
		// Check for DOING_AJAX constant (set by WordPress).
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return true;
		}

		// Check if script is admin-ajax.php.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only searched for a fixed string; may run before WordPress loads.
		if ( isset( $_SERVER['SCRIPT_FILENAME'] ) && false !== strpos( $_SERVER['SCRIPT_FILENAME'], 'admin-ajax.php' ) ) {
			return true;
		}

		// Check for XMLHttpRequest header (standard AJAX indicator).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared against a fixed string; may run before WordPress loads.
		if ( ! empty( $_SERVER['HTTP_X_REQUESTED_WITH'] ) && 'xmlhttprequest' === strtolower( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if debug cookie is present.
	 *
	 * @return bool True if debug cookie exists.
	 */
	private function has_debug_cookie() {
		return ! empty( $_COOKIE['otel_debug_cookie'] );
	}
}
