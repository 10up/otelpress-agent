<?php
/**
 * Low-Level PHP Function Instrumentation
 *
 * Registers hooks for mysqli, file I/O, HTTP, directory, serialization,
 * and exec operations with threshold-based filtering.
 *
 * Requires the OpenTelemetry PHP extension.
 *
 * @package OPA
 */

namespace OPA;

use OPA\VendorPrefixed\OpenTelemetry\API\Globals;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanKind;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\StatusCode;

/**
 * LowLevelInstrumentation Class
 *
 * Static class for registering PHP function hooks and creating spans
 * for slow operations.
 */
class LowLevelInstrumentation {

	/**
	 * Tracking data for operations in progress.
	 *
	 * @var array
	 */
	private static $tracking_data = array();

	/**
	 * Statistics for aggregated operation metrics.
	 *
	 * @var array
	 */
	private static $stats = array();

	/**
	 * Stack tracking for mysqli operations.
	 *
	 * @var array
	 */
	private static $mysqli_stack = array();

	/**
	 * Stack tracking for I/O operations.
	 *
	 * @var array
	 */
	private static $io_stack = array();

	/**
	 * Stack tracking for HTTP operations.
	 *
	 * @var array
	 */
	private static $http_stack = array();

	/**
	 * Stack tracking for directory operations.
	 *
	 * @var array
	 */
	private static $dir_stack = array();

	/**
	 * Stack tracking for serialization operations.
	 *
	 * @var array
	 */
	private static $serial_stack = array();

	/**
	 * Stack tracking for exec operations.
	 *
	 * @var array
	 */
	private static $exec_stack = array();

	/**
	 * Stack tracking for WordPress hook operations.
	 *
	 * @var array
	 */
	private static $hook_stack = array();

	/**
	 * Current WordPress hook context.
	 *
	 * @var array|null
	 */
	private static $current_hook_context = null;

	/**
	 * Configuration instance.
	 *
	 * @var Config
	 */
	private static $config;

	/**
	 * Operation configuration mapping.
	 *
	 * @var array
	 */
	private const OPERATION_CONFIG = array(
		'io'            => array(
			'operations'    => array( 'fopen', 'fread', 'fwrite', 'fclose', 'file_get_contents', 'file_put_contents', 'file', 'readfile', 'copy', 'rename', 'unlink' ),
			'threshold_key' => 'slow_io_threshold',
			'stat_category' => 'io',
			'stack_var'     => 'io_stack',
			'span_kind'     => SpanKind::KIND_CLIENT,
		),
		'http'          => array(
			'operations'    => array(),  // Handled specially due to different signatures.
			'threshold_key' => 'slow_http_threshold',
			'stat_category' => 'http',
			'stack_var'     => 'http_stack',
			'span_kind'     => SpanKind::KIND_CLIENT,
		),
		'directory'     => array(
			'operations'    => array( 'scandir', 'glob' ),
			'threshold_key' => 'slow_dir_threshold',
			'stat_category' => 'dir',
			'stack_var'     => 'dir_stack',
			'span_kind'     => SpanKind::KIND_INTERNAL,
		),
		'serialization' => array(
			'operations'    => array( 'serialize', 'unserialize', 'json_encode', 'json_decode' ),
			'threshold_key' => 'slow_serialization_threshold',
			'stat_category' => 'serialization',
			'stack_var'     => 'serial_stack',
			'span_kind'     => SpanKind::KIND_INTERNAL,
		),
		'exec'          => array(
			'operations'    => array( 'exec', 'shell_exec', 'system', 'proc_open' ),
			'threshold_key' => 'slow_exec_threshold',
			'stat_category' => 'exec',
			'stack_var'     => 'exec_stack',
			'span_kind'     => SpanKind::KIND_INTERNAL,
		),
	);

	/**
	 * Register all instrumentation hooks.
	 *
	 * @param Config $config Configuration instance.
	 * @return void
	 */
	public static function register_hooks( Config $config ) {
		if ( ! function_exists( 'OpenTelemetry\Instrumentation\hook' ) ) {
			return;
		}

		self::$config = $config;

		// Register mysqli hooks (special handling for queries).
		self::register_mysqli_hooks();

		// Register HTTP hooks (special handling for different signatures).
		self::register_http_hooks();

		// Register generic operation hooks.
		foreach ( self::OPERATION_CONFIG as $type => $config_data ) {
			if ( ! empty( $config_data['operations'] ) ) {
				foreach ( $config_data['operations'] as $operation ) {
					self::register_generic_operation_hook( $type, $operation, $config_data );
				}
			}
		}

		// NOTE: WordPress hook tracking via call_user_func_array hooks does NOT work
		// because the OpenTelemetry extension cannot intercept that function.
		// Use HookPerformanceService instead for WordPress hook tracking.
		// self::register_wordpress_hook_hooks();
	}

	/**
	 * Check if backtraces should be captured.
	 *
	 * @return bool
	 */
	private static function should_capture_backtraces() {
		return self::$config->is_enabled( 'capture_backtraces' );
	}

	/**
	 * Get threshold for operation type.
	 *
	 * @param string $type Operation type.
	 * @return float Threshold in milliseconds.
	 */
	private static function get_threshold_for( $type ) {
		$config = self::OPERATION_CONFIG[ $type ] ?? null;
		if ( ! $config ) {
			return 100;
		}
		return self::$config->get( $config['threshold_key'] );
	}

	/**
	 * Register generic operation hook.
	 *
	 * @param string $type Operation type (io, directory, serialization, exec).
	 * @param string $operation Operation name.
	 * @param array  $config_data Configuration data for this type.
	 * @return void
	 */
	private static function register_generic_operation_hook( $type, $operation, $config_data ) {
		$stack_var = $config_data['stack_var'];

		\OpenTelemetry\Instrumentation\hook(
			null,
			$operation,
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $type, $operation, $stack_var ) {
				$capture_backtraces = self::should_capture_backtraces();
				return self::start_operation( $type, $operation, null, $params, $capture_backtraces, self::${$stack_var} );
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) use ( $type, $operation, $stack_var ) {
				return self::finish_operation( $type, $operation, $params, $retval, $exception, self::${$stack_var} );
			}
		);
	}

	/**
	 * Register mysqli operation hooks.
	 *
	 * @return void
	 */
	private static function register_mysqli_hooks() {
		// Hook mysqli::query.
		\OpenTelemetry\Instrumentation\hook(
			\mysqli::class, // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli -- Hooks the class to measure queries; it does not query the database.
			'query',
			pre: function ( $mysqli, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				$capture_backtraces = self::should_capture_backtraces();
				return self::start_operation( 'mysqli', 'mysqli::query', $params[0] ?? '', null, $capture_backtraces, self::$mysqli_stack );
			},
			post: function ( $mysqli, array $params, $retval, ?\Throwable $exception ) {
				return self::finish_operation( 'mysqli', 'mysqli::query', $params, $retval, $exception, self::$mysqli_stack );
			}
		);

		// Hook procedural mysqli_query.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'mysqli_query',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				$capture_backtraces = self::should_capture_backtraces();
				return self::start_operation( 'mysqli', 'mysqli_query', $params[1] ?? '', null, $capture_backtraces, self::$mysqli_stack );
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) {
				return self::finish_operation( 'mysqli', 'mysqli_query', $params, $retval, $exception, self::$mysqli_stack );
			}
		);
	}

	/**
	 * Register HTTP/cURL operation hooks.
	 *
	 * @return void
	 */
	private static function register_http_hooks() {
		// curl_exec.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'curl_exec',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				$capture_backtraces = self::should_capture_backtraces();
				$ch                 = $params[0] ?? null;
				$url                = $ch ? curl_getinfo( $ch, CURLINFO_EFFECTIVE_URL ) : '';
				return self::start_operation(
					'http',
					'curl_exec',
					null,
					array(
						'url'    => $url,
						'handle' => $ch,
					),
					$capture_backtraces,
					self::$http_stack
				);
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) {
				return self::finish_operation( 'http', 'curl_exec', $params, $retval, $exception, self::$http_stack );
			}
		);

		// curl_multi_exec.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'curl_multi_exec',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				$capture_backtraces = self::should_capture_backtraces();
				return self::start_operation( 'http', 'curl_multi_exec', null, array(), $capture_backtraces, self::$http_stack );
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) {
				return self::finish_operation( 'http', 'curl_multi_exec', $params, $retval, $exception, self::$http_stack );
			}
		);

		// fsockopen.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'fsockopen',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				$capture_backtraces = self::should_capture_backtraces();
				$host               = $params[0] ?? '';
				$port               = $params[1] ?? 80;
				return self::start_operation(
					'http',
					'fsockopen',
					null,
					array(
						'host' => $host,
						'port' => $port,
					),
					$capture_backtraces,
					self::$http_stack
				);
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) {
				return self::finish_operation( 'http', 'fsockopen', $params, $retval, $exception, self::$http_stack );
			}
		);

		// stream_socket_client.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'stream_socket_client',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				$capture_backtraces = self::should_capture_backtraces();
				$remote             = $params[0] ?? '';
				return self::start_operation( 'http', 'stream_socket_client', null, array( 'remote' => $remote ), $capture_backtraces, self::$http_stack );
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) {
				return self::finish_operation( 'http', 'stream_socket_client', $params, $retval, $exception, self::$http_stack );
			}
		);
	}

	/**
	 * Register WordPress hook operation hooks.
	 *
	 * Hooks into call_user_func_array and call_user_func (PHP built-ins)
	 * to capture WordPress hook callback executions.
	 *
	 * @return void
	 */
	private static function register_wordpress_hook_hooks() {
		$threshold          = self::$config->get( 'slow_hook_threshold', 0.05 );
		$capture_backtraces = self::should_capture_backtraces();

		// Hook call_user_func_array - used by WordPress WP_Hook::apply_filters().
		$result = \OpenTelemetry\Instrumentation\hook(
			null,
			'call_user_func_array',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $threshold, $capture_backtraces ) {
				// Check if we're being called from WordPress hook execution.
				$hook_context = self::detect_wordpress_hook_context();

				if ( ! $hook_context ) {
					return; // Not a WordPress hook, skip.
				}

				// Start tracking this callback execution.
				return self::start_operation(
					'hook',
					'callback',
					null,
					array(
						'hook_name' => $hook_context['hook_name'],
						'callback'  => $params[0] ?? null,
					),
					$capture_backtraces,
					self::$hook_stack
				);
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) use ( $threshold ) {
				// Check if we were tracking this.
				if ( empty( self::$hook_stack ) ) {
					return;
				}

				return self::finish_hook_operation( 'callback', $threshold, $params, $exception, self::$hook_stack );
			}
		);

		// Hook call_user_func - also used sometimes.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'call_user_func',
			pre: function ( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $threshold, $capture_backtraces ) {
				// Check if we're being called from WordPress hook execution.
				$hook_context = self::detect_wordpress_hook_context();

				if ( ! $hook_context ) {
					return; // Not a WordPress hook, skip.
				}

				// Start tracking this callback execution.
				return self::start_operation(
					'hook',
					'callback',
					null,
					array(
						'hook_name' => $hook_context['hook_name'],
						'callback'  => $params[0] ?? null,
					),
					$capture_backtraces,
					self::$hook_stack
				);
			},
			post: function ( $obj, array $params, $retval, ?\Throwable $exception ) use ( $threshold ) {
				// Check if we were tracking this.
				if ( empty( self::$hook_stack ) ) {
					return;
				}

				return self::finish_hook_operation( 'callback', $threshold, $params, $exception, self::$hook_stack );
			}
		);
	}

	/**
	 * Detect if we're currently executing a WordPress hook callback.
	 *
	 * Checks the backtrace for WP_Hook::apply_filters or similar.
	 *
	 * @return array|null Array with 'hook_name' or null if not in hook context.
	 */
	private static function detect_wordpress_hook_context() {
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 10 );

		foreach ( $backtrace as $frame ) {
			// Look for WP_Hook::apply_filters or WP_Hook::do_action.
			if ( isset( $frame['class'] ) && 'WP_Hook' === $frame['class'] &&
				isset( $frame['function'] ) && in_array( $frame['function'], array( 'apply_filters', 'do_action' ), true ) ) {

				// Try to get hook name from the frame's object.
				// Unfortunately, we can't easily get it from debug_backtrace without args.
				// We need to look further back in the stack for do_action/apply_filters call.
				continue;
			}

			// Look for do_action or apply_filters function calls.
			if ( ! isset( $frame['class'] ) && isset( $frame['function'] ) &&
				in_array( $frame['function'], array( 'do_action', 'do_action_ref_array', 'apply_filters', 'apply_filters_ref_array' ), true ) ) {

				// We found a WordPress hook invocation. Get the hook name from global current_filter.
				global $wp_current_filter;
				if ( ! empty( $wp_current_filter ) ) {
					$hook_name = end( $wp_current_filter );
					return array( 'hook_name' => $hook_name );
				}
			}
		}

		return null;
	}

	/**
	 * Start tracking an operation.
	 *
	 * @param string      $type Type of operation.
	 * @param string      $operation Operation name.
	 * @param string|null $query SQL query (for mysqli).
	 * @param array|null  $params Operation parameters.
	 * @param bool        $capture_backtraces Whether to capture backtraces.
	 * @param array       $stack Stack array to track this operation.
	 * @return void
	 */
	private static function start_operation( $type, $operation, $query, $params, $capture_backtraces, &$stack ) {
		$key = uniqid( $type . '_', true );

		self::$tracking_data[ $key ] = array(
			'type'      => $type,
			'operation' => $operation,
			'query'     => $query,
			'params'    => $params,
			'start'     => hrtime( true ),
			'backtrace' => $capture_backtraces ? self::capture_backtrace() : null,
		);

		$stack[] = $key;
	}

	/**
	 * Unified operation finish handler.
	 *
	 * @param string          $type Operation type.
	 * @param string          $operation Operation name.
	 * @param array           $params Operation parameters.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_operation( $type, $operation, $params, $retval, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		unset( self::$tracking_data[ $key ] );

		$threshold = self::get_threshold_for( $type );

		// Track statistics.
		$stat_category = 'mysqli' === $type ? 'db.query' : self::get_stat_category( $type, $operation );
		self::track_stat( $stat_category, $duration, $duration >= $threshold );

		// Create span if threshold exceeded.
		if ( $duration >= $threshold ) {
			self::create_span( $type, $operation, $data, $duration, $params, $retval, $exception, $threshold );
		}
	}

	/**
	 * Get stat category for operation.
	 *
	 * @param string $type Operation type.
	 * @param string $operation Operation name.
	 * @return string
	 */
	private static function get_stat_category( $type, $operation ) {
		if ( 'http' === $type ) {
			return 'http.request';
		}

		$config = self::OPERATION_CONFIG[ $type ] ?? null;
		if ( ! $config ) {
			return $type;
		}

		$stat_category = $config['stat_category'];
		return $stat_category . '.' . $operation;
	}

	/**
	 * Finish WordPress hook operation tracking.
	 *
	 * @param string          $operation Operation name (callback).
	 * @param float           $threshold Threshold in milliseconds.
	 * @param array           $params Operation parameters.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_hook_operation( $operation, $threshold, $params, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data      = self::$tracking_data[ $key ];
		$duration  = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		$hook_name = $data['params']['hook_name'] ?? '';
		$callback  = $data['params']['callback'] ?? null;
		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'hook.' . $hook_name, $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_hook_span( $operation, $hook_name, $callback, $duration, $data['backtrace'], $exception, $threshold );
		}
	}

	/**
	 * Pop last element from stack safely.
	 *
	 * @param array $stack Stack array.
	 * @return string|null
	 */
	private static function pop_stack( &$stack ) {
		if ( empty( $stack ) ) {
			return null;
		}

		$count = count( $stack );
		$key   = $stack[ $count - 1 ];
		$stack = array_slice( $stack, 0, -1, true );

		return $key;
	}

	/**
	 * Create a span for a slow operation.
	 *
	 * @param string          $type Operation type.
	 * @param string          $operation Operation name.
	 * @param array           $data Tracking data.
	 * @param float           $duration Duration in milliseconds.
	 * @param array           $params Operation parameters.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_span( $type, $operation, $data, $duration, $params, $retval, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		// Determine span kind.
		$config    = self::OPERATION_CONFIG[ $type ] ?? null;
		$span_kind = $config ? $config['span_kind'] : SpanKind::KIND_INTERNAL;

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( $span_kind )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		// Build attributes based on type.
		$attributes = self::build_span_attributes( $type, $operation, $data, $duration, $params, $retval, $threshold, $prefix );

		$span->setAttributes( $attributes );

		// Handle exceptions and status.
		if ( $exception ) {
			$span->recordException( $exception );
			$span->setStatus( StatusCode::STATUS_ERROR, $exception->getMessage() );
		} elseif ( 'http' === $type ) {
			// Special handling for HTTP status codes.
			$http_code = self::get_http_status_code( $operation, $params );
			if ( $http_code && $http_code >= 500 ) {
				$span->setStatus( StatusCode::STATUS_ERROR, "HTTP $http_code" );
			} else {
				$span->setStatus( StatusCode::STATUS_OK );
			}
		} else {
			$span->setStatus( StatusCode::STATUS_OK );
		}

		$span->end();
	}

	/**
	 * Build span attributes based on operation type.
	 *
	 * @param string $type Operation type.
	 * @param string $operation Operation name.
	 * @param array  $data Tracking data.
	 * @param float  $duration Duration in milliseconds.
	 * @param array  $params Operation parameters.
	 * @param mixed  $retval Return value.
	 * @param float  $threshold Threshold in milliseconds.
	 * @param string $prefix Attribute prefix.
	 * @return array
	 */
	private static function build_span_attributes( $type, $operation, $data, $duration, $params, $retval, $threshold, $prefix ) {
		$attributes = array(
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		// Add backtrace if available.
		if ( $data['backtrace'] ) {
			$attributes[ $prefix . 'code.backtrace' ] = $data['backtrace'];
		}

		// Type-specific attributes.
		switch ( $type ) {
			case 'mysqli':
				$query = $data['query'] ?? '';

				// Apply obfuscation if enabled, otherwise just sanitize.
				$query_statement = self::$config->is_enabled( 'obfuscate_queries' )
					? self::sanitize_query( self::obfuscate_query( $query ) )
					: self::sanitize_query( $query );

				$attributes[ $prefix . 'db.system' ]      = 'mysql';
				$attributes[ $prefix . 'db.operation' ]   = self::extract_query_operation( $query );
				$attributes[ $prefix . 'db.statement' ]   = $query_statement;
				$attributes[ $prefix . 'db.duration_ms' ] = round( $duration, 2 );
				break;

			case 'io':
				$attributes[ $prefix . 'io.operation' ]   = $operation;
				$attributes[ $prefix . 'io.duration_ms' ] = round( $duration, 2 );
				$attributes                               = array_merge( $attributes, self::get_io_attributes( $operation, $params, $retval, $prefix ) );
				break;

			case 'http':
				$url       = self::get_http_url( $operation, $params, $data );
				$http_code = self::get_http_status_code( $operation, $params );

				$attributes[ $prefix . 'http.operation' ]   = $operation;
				$attributes[ $prefix . 'http.url' ]         = $url;
				$attributes[ $prefix . 'http.duration_ms' ] = round( $duration, 2 );
				if ( $http_code ) {
					$attributes[ $prefix . 'http.status_code' ] = $http_code;
				}
				break;

			case 'directory':
				$attributes[ $prefix . 'dir.operation' ]   = $operation;
				$attributes[ $prefix . 'dir.duration_ms' ] = round( $duration, 2 );
				$attributes                                = array_merge( $attributes, self::get_directory_attributes( $operation, $params, $retval, $prefix ) );
				break;

			case 'serialization':
				$attributes[ $prefix . 'serialization.operation' ]   = $operation;
				$attributes[ $prefix . 'serialization.duration_ms' ] = round( $duration, 2 );
				if ( is_string( $retval ) ) {
					$attributes[ $prefix . 'serialization.result_bytes' ] = strlen( $retval );
				}
				break;

			case 'exec':
				$command                                    = $data['params']['command'] ?? '';
				$sanitized_command                          = strlen( $command ) > 200 ? substr( $command, 0, 200 ) . '...' : $command;
				$attributes[ $prefix . 'exec.operation' ]   = $operation;
				$attributes[ $prefix . 'exec.command' ]     = $sanitized_command;
				$attributes[ $prefix . 'exec.duration_ms' ] = round( $duration, 2 );
				break;
		}

		return $attributes;
	}

	/**
	 * Get I/O operation attributes.
	 *
	 * @param string $operation Operation name.
	 * @param array  $params Operation parameters.
	 * @param mixed  $retval Return value.
	 * @param string $prefix Attribute prefix.
	 * @return array
	 */
	private static function get_io_attributes( $operation, $params, $retval, $prefix ) {
		$attributes = array();

		switch ( $operation ) {
			case 'fopen':
				$attributes[ $prefix . 'io.file.path' ] = $params[0] ?? '';
				$attributes[ $prefix . 'io.file.mode' ] = $params[1] ?? '';
				break;
			case 'fread':
			case 'fwrite':
				$attributes[ $prefix . 'io.bytes' ] = is_int( $retval ) ? $retval : 0;
				break;
			case 'file_get_contents':
				$attributes[ $prefix . 'io.file.path' ] = $params[0] ?? '';
				$attributes[ $prefix . 'io.bytes' ]     = is_string( $retval ) ? strlen( $retval ) : 0;
				break;
			case 'file_put_contents':
				$attributes[ $prefix . 'io.file.path' ] = $params[0] ?? '';
				$attributes[ $prefix . 'io.bytes' ]     = is_int( $retval ) ? $retval : 0;
				break;
			case 'file':
				$attributes[ $prefix . 'io.file.path' ] = $params[0] ?? '';
				$attributes[ $prefix . 'io.lines' ]     = is_array( $retval ) ? count( $retval ) : 0;
				break;
			case 'readfile':
				$attributes[ $prefix . 'io.file.path' ] = $params[0] ?? '';
				$attributes[ $prefix . 'io.bytes' ]     = is_int( $retval ) ? $retval : 0;
				break;
			case 'copy':
				$attributes[ $prefix . 'io.source' ]      = $params[0] ?? '';
				$attributes[ $prefix . 'io.destination' ] = $params[1] ?? '';
				break;
			case 'rename':
				$attributes[ $prefix . 'io.old_name' ] = $params[0] ?? '';
				$attributes[ $prefix . 'io.new_name' ] = $params[1] ?? '';
				break;
			case 'unlink':
				$attributes[ $prefix . 'io.file.path' ] = $params[0] ?? '';
				break;
		}

		return $attributes;
	}

	/**
	 * Get directory operation attributes.
	 *
	 * @param string $operation Operation name.
	 * @param array  $params Operation parameters.
	 * @param mixed  $retval Return value.
	 * @param string $prefix Attribute prefix.
	 * @return array
	 */
	private static function get_directory_attributes( $operation, $params, $retval, $prefix ) {
		$attributes = array();

		switch ( $operation ) {
			case 'scandir':
				$attributes[ $prefix . 'dir.path' ]  = $params[0] ?? '';
				$attributes[ $prefix . 'dir.count' ] = is_array( $retval ) ? count( $retval ) : 0;
				break;
			case 'glob':
				$attributes[ $prefix . 'dir.pattern' ] = $params[0] ?? '';
				$attributes[ $prefix . 'dir.count' ]   = is_array( $retval ) ? count( $retval ) : 0;
				break;
		}

		return $attributes;
	}

	/**
	 * Get HTTP URL from operation data.
	 *
	 * @param string $operation Operation name.
	 * @param array  $params Operation parameters.
	 * @param array  $data Tracking data.
	 * @return string
	 */
	private static function get_http_url( $operation, $params, $data ) {
		switch ( $operation ) {
			case 'curl_exec':
				$ch = $params[0] ?? null;
				return $ch ? curl_getinfo( $ch, CURLINFO_EFFECTIVE_URL ) : ( $data['params']['url'] ?? '' );
			case 'fsockopen':
				return ( $data['params']['host'] ?? '' ) . ':' . ( $data['params']['port'] ?? 80 );
			case 'stream_socket_client':
				return $data['params']['remote'] ?? '';
			case 'curl_multi_exec':
				return 'multiple';
			default:
				return '';
		}
	}

	/**
	 * Get HTTP status code from operation.
	 *
	 * @param string $operation Operation name.
	 * @param array  $params Operation parameters.
	 * @return int|null
	 */
	private static function get_http_status_code( $operation, $params ) {
		if ( 'curl_exec' === $operation ) {
			$ch = $params[0] ?? null;
			return $ch ? curl_getinfo( $ch, CURLINFO_HTTP_CODE ) : null;
		}
		return null;
	}

	/**
	 * Create a span for a slow WordPress hook callback.
	 *
	 * @param string          $operation Operation name (callback).
	 * @param string          $hook_name Hook name.
	 * @param mixed           $callback Callback function/method.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_hook_span( $operation, $hook_name, $callback, $duration, $backtrace, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		// Extract callback info using reflection.
		$callback_info = self::extract_callback_info( $callback );

		$span = $tracer->spanBuilder( 'hook.' . $hook_name )
			->setSpanKind( SpanKind::KIND_INTERNAL )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		$attributes = array(
			$prefix . 'hook.name'         => $hook_name,
			$prefix . 'hook.operation'    => $operation,
			$prefix . 'hook.duration_ms'  => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		// Add callback info.
		if ( $callback_info ) {
			$attributes[ $prefix . 'code.backtrace' ] = $callback_info;
		} elseif ( $backtrace ) {
			$attributes[ $prefix . 'code.backtrace' ] = $backtrace;
		}

		$span->setAttributes( $attributes );

		if ( $exception ) {
			$span->recordException( $exception );
			$span->setStatus( StatusCode::STATUS_ERROR, $exception->getMessage() );
		} else {
			$span->setStatus( StatusCode::STATUS_OK );
		}

		$span->end();
	}

	/**
	 * Extract callback information for tracing.
	 *
	 * @param mixed $callback Callback function/method.
	 * @return string|null Callback info string or null.
	 */
	private static function extract_callback_info( $callback ) {
		try {
			$reflection = null;

			if ( is_string( $callback ) ) {
				// Function name as string.
				$reflection = new \ReflectionFunction( $callback );
			} elseif ( is_array( $callback ) && count( $callback ) === 2 ) {
				// [object/class, method].
				$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				// Closure or invokable object.
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			}

			if ( $reflection ) {
				$file = $reflection->getFileName();
				$line = $reflection->getStartLine();

				// Only include if it's in wp-content.
				if ( $file && false !== strpos( $file, '/wp-content/' ) ) {
					if ( preg_match( '#/wp-content/(plugins|themes|mu-plugins)/(.+)$#', $file, $matches ) ) {
						$location = $matches[1] . '/' . $matches[2];

						// Get function name.
						$function = '';
						if ( $reflection instanceof \ReflectionMethod ) {
							$function = $reflection->getDeclaringClass()->getName() . '::' . $reflection->getName();
						} else {
							$function = $reflection->getName();
							// Show {closure} instead of {closure:...}.
							if ( strpos( $function, '{closure}' ) === 0 ) {
								$function = '{closure}';
							}
						}

						return $location . ':' . $line . ( $function ? ' (' . $function . ')' : '' );
					}
				}
			}
		} catch ( \ReflectionException $e ) {
			// Ignore.
		}

		return null;
	}

	/**
	 * Capture concise backtrace.
	 *
	 * Only includes wp-content files, limited to 3 frames.
	 *
	 * @return string
	 */
	private static function capture_backtrace() {
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 10 );
		$frames    = array();

		// Get plugin directory dynamically to filter out our own frames.
		$plugin_dir = dirname( __DIR__ );

		foreach ( $backtrace as $frame ) {
			$file = $frame['file'] ?? '';

			// Only include wp-content files.
			if ( false === strpos( $file, '/wp-content/' ) ) {
				continue;
			}

			// Skip our own instrumentation code.
			if ( strpos( $file, $plugin_dir ) === 0 ) {
				continue;
			}

			// Extract relevant path.
			if ( preg_match( '#/wp-content/(plugins|themes|mu-plugins)/(.+)$#', $file, $matches ) ) {
				$location = $matches[1] . '/' . $matches[2];
				$line     = $frame['line'] ?? 0;
				$function = '';

				if ( isset( $frame['class'] ) ) {
					$function = $frame['class'] . $frame['type'] . $frame['function'];
				} elseif ( isset( $frame['function'] ) ) {
					$function = $frame['function'];
				}

				$frames[] = $location . ':' . $line . ( $function ? ' (' . $function . ')' : '' );

				// Limit to 3 frames.
				if ( count( $frames ) >= 3 ) {
					break;
				}
			}
		}

		return implode( ' → ', $frames );
	}

	/**
	 * Extract operation from SQL query.
	 *
	 * @param string $query SQL query.
	 * @return string
	 */
	private static function extract_query_operation( $query ) {
		if ( preg_match( '/^\s*(\w+)/i', $query, $matches ) ) {
			return strtoupper( $matches[1] );
		}
		return 'UNKNOWN';
	}

	/**
	 * Sanitize query for storage.
	 *
	 * @param string $query SQL query.
	 * @return string
	 */
	private static function sanitize_query( $query ) {
		$query = trim( $query );
		if ( strlen( $query ) > 1000 ) {
			return substr( $query, 0, 1000 ) . '... [truncated]';
		}
		return $query;
	}

	/**
	 * Obfuscate query by replacing values with placeholders.
	 *
	 * Replaces quoted strings, numbers, and other literal values with ? placeholders
	 * while preserving SQL structure and keywords.
	 *
	 * @param string $query SQL query.
	 * @return string Obfuscated query.
	 */
	private static function obfuscate_query( $query ) {
		$obfuscated = preg_replace(
			array(
				// Quoted strings (single and double quotes). The quantifiers are possessive: with the default
				// ones, a value of a few thousand characters exhausts the PCRE stack and nothing is replaced.
				"/'(?:[^'\\\\]++|\\\\.)*+'/s",
				'/"(?:[^"\\\\]++|\\\\.)*+"/s',
				// Numeric values (integers and floats) that are not part of identifiers.
				'/\b\d+\.?\d*\b/',
				// NULL.
				'/\bNULL\b/i',
				// Lists of placeholders, so IN (?, ?, ?) becomes IN (?).
				'/\(\s*\?\s*(?:,\s*\?\s*)+\)/',
			),
			array( '?', '?', '?', '?', '(?)' ),
			$query
		);

		// Never fall back to the original query: it has the values this method exists to remove.
		return is_string( $obfuscated ) ? trim( $obfuscated ) : '[statement not available]';
	}

	/**
	 * Track statistics for an operation.
	 *
	 * @param string $category Operation category.
	 * @param float  $duration Duration in milliseconds.
	 * @param bool   $is_slow Whether exceeded threshold.
	 * @return void
	 */
	private static function track_stat( $category, $duration, $is_slow ) {
		if ( ! isset( self::$stats[ $category ] ) ) {
			self::$stats[ $category ] = array(
				'total_count' => 0,
				'slow_count'  => 0,
				'total_time'  => 0.0,
			);
		}

		++self::$stats[ $category ]['total_count'];
		self::$stats[ $category ]['total_time'] += $duration;

		if ( $is_slow ) {
			++self::$stats[ $category ]['slow_count'];
		}
	}

	/**
	 * Get aggregated statistics.
	 *
	 * @return array
	 */
	public static function get_stats() {
		if ( empty( self::$stats ) ) {
			return array();
		}

		$detailed   = self::$config && self::$config->is_enabled( 'detailed_stats' );
		$prefix     = self::$config ? self::$config->get_attribute_prefix() : 'tenup.';
		$stats      = array();
		$aggregated = array();

		foreach ( self::$stats as $category => $data ) {
			$avg_time = $data['total_count'] > 0 ? ( $data['total_time'] / $data['total_count'] ) : 0;

			if ( $detailed ) {
				// Detailed mode: individual operation stats.
				$stats[ $prefix . $category . '.total_count' ]   = $data['total_count'];
				$stats[ $prefix . $category . '.slow_count' ]    = $data['slow_count'];
				$stats[ $prefix . $category . '.avg_time_ms' ]   = round( $avg_time, 2 );
				$stats[ $prefix . $category . '.total_time_ms' ] = round( $data['total_time'], 2 );
			} else {
				// Aggregate by top-level category.
				$parts        = explode( '.', $category, 2 );
				$top_category = $parts[0];

				if ( ! isset( $aggregated[ $top_category ] ) ) {
					$aggregated[ $top_category ] = array(
						'total_count' => 0,
						'slow_count'  => 0,
						'total_time'  => 0.0,
					);
				}

				$aggregated[ $top_category ]['total_count'] += $data['total_count'];
				$aggregated[ $top_category ]['slow_count']  += $data['slow_count'];
				$aggregated[ $top_category ]['total_time']  += $data['total_time'];
			}
		}

		// Format aggregated stats.
		if ( ! $detailed ) {
			foreach ( $aggregated as $category => $data ) {
				$avg_time = $data['total_count'] > 0 ? ( $data['total_time'] / $data['total_count'] ) : 0;

				$stats[ $prefix . $category . '.total_count' ]   = $data['total_count'];
				$stats[ $prefix . $category . '.slow_count' ]    = $data['slow_count'];
				$stats[ $prefix . $category . '.avg_time_ms' ]   = round( $avg_time, 2 );
				$stats[ $prefix . $category . '.total_time_ms' ] = round( $data['total_time'], 2 );
			}
		}

		return $stats;
	}
}
