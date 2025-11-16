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

use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;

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

		// Register all hook types.
		self::register_mysqli_hooks();
		self::register_io_hooks();
		self::register_http_hooks();
		self::register_directory_hooks();
		self::register_serialization_hooks();
		self::register_exec_hooks();
		// NOTE: WordPress hook tracking via call_user_func_array hooks does NOT work
		// because the OpenTelemetry extension cannot intercept that function.
		// Use HookPerformanceService instead for WordPress hook tracking.
		// self::register_wordpress_hook_hooks();

	}

	/**
	 * Register mysqli operation hooks.
	 *
	 * @return void
	 */
	private static function register_mysqli_hooks() {
		// Hook mysqli::query.
		\OpenTelemetry\Instrumentation\hook(
			\mysqli::class,
			'query',
			pre: function( $mysqli, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				// Check capture_backtraces dynamically so debug cookie changes are reflected.
				$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
				return self::start_operation( 'mysqli', 'mysqli::query', $params[0] ?? '', null, $capture_backtraces, self::$mysqli_stack );
			},
			post: function( $mysqli, array $params, $retval, ?\Throwable $exception ) {
				$threshold = self::$config->get( 'slow_query_threshold' );
				return self::finish_mysqli_operation( $threshold, $exception, self::$mysqli_stack );
			}
		);

		// Hook procedural mysqli_query.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'mysqli_query',
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				// Check capture_backtraces dynamically so debug cookie changes are reflected.
				$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
				return self::start_operation( 'mysqli', 'mysqli_query', $params[1] ?? '', null, $capture_backtraces, self::$mysqli_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) {
				$threshold = self::$config->get( 'slow_query_threshold' );
				return self::finish_mysqli_operation( $threshold, $exception, self::$mysqli_stack );
			}
		);
	}

	/**
	 * Register file I/O operation hooks.
	 *
	 * @return void
	 */
	private static function register_io_hooks() {
		$operations = array( 'fopen', 'fread', 'fwrite', 'fclose', 'file_get_contents', 'file_put_contents', 'file', 'readfile', 'copy', 'rename', 'unlink' );

		foreach ( $operations as $operation ) {
			\OpenTelemetry\Instrumentation\hook(
				null,
				$operation,
				pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $operation ) {
					// Check capture_backtraces dynamically so debug cookie changes are reflected.
					$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
					return self::start_operation( 'io', $operation, null, $params, $capture_backtraces, self::$io_stack );
				},
				post: function( $obj, array $params, $retval, ?\Throwable $exception ) use ( $operation ) {
					$threshold = self::$config->get( 'slow_io_threshold' );
					return self::finish_io_operation( $operation, $threshold, $params, $retval, $exception, self::$io_stack );
				}
			);
		}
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
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				// Check capture_backtraces dynamically so debug cookie changes are reflected.
				$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
				$ch  = $params[0] ?? null;
				$url = $ch ? curl_getinfo( $ch, CURLINFO_EFFECTIVE_URL ) : '';
				return self::start_operation( 'http', 'curl_exec', null, array( 'url' => $url, 'handle' => $ch ), $capture_backtraces, self::$http_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) {
				$threshold = self::$config->get( 'slow_http_threshold' );
				return self::finish_http_operation( 'curl_exec', $threshold, $params, $exception, self::$http_stack );
			}
		);

		// curl_multi_exec.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'curl_multi_exec',
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				// Check capture_backtraces dynamically so debug cookie changes are reflected.
				$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
				return self::start_operation( 'http', 'curl_multi_exec', null, array(), $capture_backtraces, self::$http_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) {
				$threshold = self::$config->get( 'slow_http_threshold' );
				return self::finish_http_operation( 'curl_multi_exec', $threshold, $params, $exception, self::$http_stack );
			}
		);

		// fsockopen.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'fsockopen',
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				// Check capture_backtraces dynamically so debug cookie changes are reflected.
				$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
				$host = $params[0] ?? '';
				$port = $params[1] ?? 80;
				return self::start_operation( 'http', 'fsockopen', null, array( 'host' => $host, 'port' => $port ), $capture_backtraces, self::$http_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) {
				$threshold = self::$config->get( 'slow_http_threshold' );
				return self::finish_http_operation( 'fsockopen', $threshold, $params, $exception, self::$http_stack );
			}
		);

		// stream_socket_client.
		\OpenTelemetry\Instrumentation\hook(
			null,
			'stream_socket_client',
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) {
				// Check capture_backtraces dynamically so debug cookie changes are reflected.
				$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
				$remote = $params[0] ?? '';
				return self::start_operation( 'http', 'stream_socket_client', null, array( 'remote' => $remote ), $capture_backtraces, self::$http_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) {
				$threshold = self::$config->get( 'slow_http_threshold' );
				return self::finish_http_operation( 'stream_socket_client', $threshold, $params, $exception, self::$http_stack );
			}
		);
	}

	/**
	 * Register directory operation hooks.
	 *
	 * @return void
	 */
	private static function register_directory_hooks() {
		$operations = array( 'scandir', 'glob' );

		foreach ( $operations as $operation ) {
			\OpenTelemetry\Instrumentation\hook(
				null,
				$operation,
				pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $operation ) {
					// Check capture_backtraces dynamically so debug cookie changes are reflected.
					$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
					return self::start_operation( 'directory', $operation, null, $params, $capture_backtraces, self::$dir_stack );
				},
				post: function( $obj, array $params, $retval, ?\Throwable $exception ) use ( $operation ) {
					$threshold = self::$config->get( 'slow_dir_threshold' );
					return self::finish_directory_operation( $operation, $threshold, $params, $retval, $exception, self::$dir_stack );
				}
			);
		}
	}

	/**
	 * Register serialization operation hooks.
	 *
	 * @return void
	 */
	private static function register_serialization_hooks() {
		$operations = array( 'serialize', 'unserialize', 'json_encode', 'json_decode' );

		foreach ( $operations as $operation ) {
			\OpenTelemetry\Instrumentation\hook(
				null,
				$operation,
				pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $operation ) {
					// Check capture_backtraces dynamically so debug cookie changes are reflected.
					$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
					return self::start_operation( 'serialization', $operation, null, null, $capture_backtraces, self::$serial_stack );
				},
				post: function( $obj, array $params, $retval, ?\Throwable $exception ) use ( $operation ) {
					$threshold = self::$config->get( 'slow_serialization_threshold' );
					return self::finish_serialization_operation( $operation, $threshold, $retval, $exception, self::$serial_stack );
				}
			);
		}
	}

	/**
	 * Register external process execution hooks.
	 *
	 * @return void
	 */
	private static function register_exec_hooks() {
		$operations = array( 'exec', 'shell_exec', 'system', 'proc_open' );

		foreach ( $operations as $operation ) {
			\OpenTelemetry\Instrumentation\hook(
				null,
				$operation,
				pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $operation ) {
					// Check capture_backtraces dynamically so debug cookie changes are reflected.
					$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );
					$command = $params[0] ?? '';
					return self::start_operation( 'exec', $operation, null, array( 'command' => $command ), $capture_backtraces, self::$exec_stack );
				},
				post: function( $obj, array $params, $retval, ?\Throwable $exception ) use ( $operation ) {
					$threshold = self::$config->get( 'slow_exec_threshold' );
					return self::finish_exec_operation( $operation, $threshold, $exception, self::$exec_stack );
				}
			);
		}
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
		$capture_backtraces = self::$config->is_enabled( 'capture_backtraces' );


		// Hook call_user_func_array - used by WordPress WP_Hook::apply_filters().
		$result = \OpenTelemetry\Instrumentation\hook(
			null,
			'call_user_func_array',
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $threshold, $capture_backtraces ) {
				static $count = 0;
				if ( ++$count <= 3 ) {
				}

				// Check if we're being called from WordPress hook execution.
				$hook_context = self::detect_wordpress_hook_context();

				if ( ! $hook_context ) {
					return; // Not a WordPress hook, skip.
				}


				// Start tracking this callback execution.
				return self::start_operation( 'hook', 'callback', null, array( 'hook_name' => $hook_context['hook_name'], 'callback' => $params[0] ?? null ), $capture_backtraces, self::$hook_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) use ( $threshold ) {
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
			pre: function( $obj, array $params, ?string $class, string $function, ?string $filename, ?int $lineno ) use ( $threshold, $capture_backtraces ) {
				// Check if we're being called from WordPress hook execution.
				$hook_context = self::detect_wordpress_hook_context();

				if ( ! $hook_context ) {
					return; // Not a WordPress hook, skip.
				}

				// Start tracking this callback execution.
				return self::start_operation( 'hook', 'callback', null, array( 'hook_name' => $hook_context['hook_name'], 'callback' => $params[0] ?? null ), $capture_backtraces, self::$hook_stack );
			},
			post: function( $obj, array $params, $retval, ?\Throwable $exception ) use ( $threshold ) {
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
			if ( isset( $frame['class'] ) && $frame['class'] === 'WP_Hook' &&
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
	 * @param string     $type Type of operation.
	 * @param string     $operation Operation name.
	 * @param string|null $query SQL query (for mysqli).
	 * @param array|null  $params Operation parameters.
	 * @param bool       $capture_backtraces Whether to capture backtraces.
	 * @param array      $stack Stack array to track this operation.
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
	 * Finish mysqli operation tracking.
	 *
	 * @param float           $threshold Threshold in milliseconds.
	 * @param \Throwable|null    $exception Exception if thrown.
	 * @param array             $stack Stack array.
	 * @return void
	 */
	private static function finish_mysqli_operation( $threshold, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'db.query', $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_query_span( $data['operation'], $data['query'], $duration, $data['backtrace'], $exception, $threshold );
		}
	}

	/**
	 * Finish I/O operation tracking.
	 *
	 * @param string          $operation Operation name.
	 * @param float           $threshold Threshold in milliseconds.
	 * @param array           $params Operation parameters.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_io_operation( $operation, $threshold, $params, $retval, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'io.' . $operation, $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_io_span( $operation, $params, $duration, $data['backtrace'], $retval, $exception, $threshold );
		}
	}

	/**
	 * Finish HTTP operation tracking.
	 *
	 * @param string          $operation Operation name.
	 * @param float           $threshold Threshold in milliseconds.
	 * @param array           $params Operation parameters.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_http_operation( $operation, $threshold, $params, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.

		// Get HTTP info.
		$http_code = null;
		$url       = '';

		if ( 'curl_exec' === $operation ) {
			$ch        = $params[0] ?? null;
			$http_code = $ch ? curl_getinfo( $ch, CURLINFO_HTTP_CODE ) : null;
			$url       = $ch ? curl_getinfo( $ch, CURLINFO_EFFECTIVE_URL ) : ( $data['params']['url'] ?? '' );
		} elseif ( 'fsockopen' === $operation ) {
			$url = ( $data['params']['host'] ?? '' ) . ':' . ( $data['params']['port'] ?? 80 );
		} elseif ( 'stream_socket_client' === $operation ) {
			$url = $data['params']['remote'] ?? '';
		} elseif ( 'curl_multi_exec' === $operation ) {
			$url = 'multiple';
		}

		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'http.request', $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_http_span( $operation, $url, $duration, $data['backtrace'], $http_code, $exception, $threshold );
		}
	}

	/**
	 * Finish directory operation tracking.
	 *
	 * @param string          $operation Operation name.
	 * @param float           $threshold Threshold in milliseconds.
	 * @param array           $params Operation parameters.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_directory_operation( $operation, $threshold, $params, $retval, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'dir.' . $operation, $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_directory_span( $operation, $params, $duration, $data['backtrace'], $retval, $exception, $threshold );
		}
	}

	/**
	 * Finish serialization operation tracking.
	 *
	 * @param string          $operation Operation name.
	 * @param float           $threshold Threshold in milliseconds.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_serialization_operation( $operation, $threshold, $retval, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'serialization.' . $operation, $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_serialization_span( $operation, $duration, $data['backtrace'], $retval, $exception, $threshold );
		}
	}

	/**
	 * Finish exec operation tracking.
	 *
	 * @param string          $operation Operation name.
	 * @param float           $threshold Threshold in milliseconds.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param array           $stack Stack array.
	 * @return void
	 */
	private static function finish_exec_operation( $operation, $threshold, $exception, &$stack ) {
		$key = self::pop_stack( $stack );
		if ( ! $key || ! isset( self::$tracking_data[ $key ] ) ) {
			return;
		}

		$data     = self::$tracking_data[ $key ];
		$duration = ( hrtime( true ) - $data['start'] ) / 1e6; // Convert to milliseconds.
		$command  = $data['params']['command'] ?? '';
		unset( self::$tracking_data[ $key ] );

		self::track_stat( 'exec.' . $operation, $duration, $duration >= $threshold );

		if ( $duration >= $threshold ) {
			self::create_exec_span( $operation, $command, $duration, $data['backtrace'], $exception, $threshold );
		}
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
	 * Create a span for a slow query.
	 *
	 * @param string          $operation Operation name.
	 * @param string          $query SQL query.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_query_span( $operation, $query, $duration, $backtrace, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( SpanKind::KIND_CLIENT )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		// Apply obfuscation if enabled, otherwise just sanitize.
		$query_statement = self::$config->is_enabled( 'obfuscate_queries' )
			? self::sanitize_query( self::obfuscate_query( $query ) )
			: self::sanitize_query( $query );

		$attributes = array(
			$prefix . 'db.system'         => 'mysql',
			$prefix . 'db.operation'      => self::extract_query_operation( $query ),
			$prefix . 'db.statement'      => $query_statement,
			$prefix . 'db.duration_ms'    => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		if ( $backtrace ) {
			$attributes[ $prefix . 'code.backtrace' ] = $backtrace;
		}

		$span->setAttributes( $attributes );

		if ( $exception ) {
			$span->recordException( $exception );
			$span->setStatus( StatusCode::STATUS_ERROR, $exception->getMessage() );
		}

		$span->end();
	}

	/**
	 * Create a span for a slow I/O operation.
	 *
	 * @param string          $operation Operation name.
	 * @param array           $params Operation parameters.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_io_span( $operation, $params, $duration, $backtrace, $retval, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( SpanKind::KIND_CLIENT )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		$attributes = array(
			$prefix . 'io.operation'      => $operation,
			$prefix . 'io.duration_ms'    => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		if ( $backtrace ) {
			$attributes[ $prefix . 'code.backtrace' ] = $backtrace;
		}

		// Add operation-specific attributes.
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

		$span->setAttributes( $attributes );

		if ( $exception ) {
			$span->recordException( $exception );
			$span->setStatus( StatusCode::STATUS_ERROR, $exception->getMessage() );
		}

		$span->end();
	}

	/**
	 * Create a span for a slow HTTP operation.
	 *
	 * @param string          $operation Operation name.
	 * @param string          $url URL or host:port.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param int|null        $http_code HTTP status code.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_http_span( $operation, $url, $duration, $backtrace, $http_code, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( SpanKind::KIND_CLIENT )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		$attributes = array(
			$prefix . 'http.operation'    => $operation,
			$prefix . 'http.url'          => $url,
			$prefix . 'http.duration_ms'  => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		if ( $http_code ) {
			$attributes[ $prefix . 'http.status_code' ] = $http_code;
		}

		if ( $backtrace ) {
			$attributes[ $prefix . 'code.backtrace' ] = $backtrace;
		}

		$span->setAttributes( $attributes );

		if ( $exception ) {
			$span->recordException( $exception );
			$span->setStatus( StatusCode::STATUS_ERROR, $exception->getMessage() );
		} elseif ( $http_code && $http_code >= 500 ) {
			$span->setStatus( StatusCode::STATUS_ERROR, "HTTP $http_code" );
		} else {
			$span->setStatus( StatusCode::STATUS_OK );
		}

		$span->end();
	}

	/**
	 * Create a span for a slow directory operation.
	 *
	 * @param string          $operation Operation name.
	 * @param array           $params Operation parameters.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_directory_span( $operation, $params, $duration, $backtrace, $retval, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( SpanKind::KIND_INTERNAL )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		$attributes = array(
			$prefix . 'dir.operation'     => $operation,
			$prefix . 'dir.duration_ms'   => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		if ( $backtrace ) {
			$attributes[ $prefix . 'code.backtrace' ] = $backtrace;
		}

		// Add operation-specific attributes.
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
	 * Create a span for a slow serialization operation.
	 *
	 * @param string          $operation Operation name.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param mixed           $retval Return value.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_serialization_span( $operation, $duration, $backtrace, $retval, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( SpanKind::KIND_INTERNAL )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		$attributes = array(
			$prefix . 'serialization.operation'   => $operation,
			$prefix . 'serialization.duration_ms' => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms'         => $threshold,
		);

		if ( is_string( $retval ) ) {
			$attributes[ $prefix . 'serialization.result_bytes' ] = strlen( $retval );
		}

		if ( $backtrace ) {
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
	 * Create a span for a slow exec operation.
	 *
	 * @param string          $operation Operation name.
	 * @param string          $command Command string.
	 * @param float           $duration Duration in milliseconds.
	 * @param string|null     $backtrace Backtrace string.
	 * @param \Throwable|null $exception Exception if thrown.
	 * @param float           $threshold Threshold in milliseconds.
	 * @return void
	 */
	private static function create_exec_span( $operation, $command, $duration, $backtrace, $exception, $threshold ) {
		$tracer = Globals::tracerProvider()->getTracer( 'signoz-wordpress' );
		$prefix = self::$config->get_attribute_prefix();

		$span = $tracer->spanBuilder( $operation )
			->setSpanKind( SpanKind::KIND_INTERNAL )
			->setStartTimestamp( (int) ( ( microtime( true ) - ( $duration / 1000 ) ) * 1e9 ) )
			->startSpan();

		// Sanitize command.
		$sanitized_command = strlen( $command ) > 200 ? substr( $command, 0, 200 ) . '...' : $command;

		$attributes = array(
			$prefix . 'exec.operation'    => $operation,
			$prefix . 'exec.command'      => $sanitized_command,
			$prefix . 'exec.duration_ms'  => round( $duration, 2 ),
			$prefix . 'slow_threshold_ms' => $threshold,
		);

		if ( $backtrace ) {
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
		// Replace quoted strings (single and double quotes) with ?
		$query = preg_replace( "/'(?:[^'\\\\]|\\\\.)*'/", '?', $query );
		$query = preg_replace( '/"(?:[^"\\\\]|\\\\.)*"/', '?', $query );

		// Replace numeric values (integers and floats) with ?
		// Match numbers not part of identifiers (preceded/followed by word boundary or specific chars)
		$query = preg_replace( '/\b\d+\.?\d*\b/', '?', $query );

		// Replace NULL with ?
		$query = preg_replace( '/\bNULL\b/i', '?', $query );

		// Clean up multiple consecutive ? with single ?
		// This handles cases like IN (?, ?, ?) which could become IN (?)
		$query = preg_replace( '/\(\s*\?\s*(?:,\s*\?\s*)+\)/', '(?)', $query );

		return trim( $query );
	}

	/**
	 * Track statistics for an operation.
	 *
	 * @param string $category Operation category.
	 * @param float           $duration Duration in milliseconds.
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

		self::$stats[ $category ]['total_count']++;
		self::$stats[ $category ]['total_time'] += $duration;

		if ( $is_slow ) {
			self::$stats[ $category ]['slow_count']++;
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
				$stats[ $prefix . $category . '.total_count' ]  = $data['total_count'];
				$stats[ $prefix . $category . '.slow_count' ]   = $data['slow_count'];
				$stats[ $prefix . $category . '.avg_time_ms' ]  = round( $avg_time, 2 );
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

				$stats[ $prefix . $category . '.total_count' ]  = $data['total_count'];
				$stats[ $prefix . $category . '.slow_count' ]   = $data['slow_count'];
				$stats[ $prefix . $category . '.avg_time_ms' ]  = round( $avg_time, 2 );
				$stats[ $prefix . $category . '.total_time_ms' ] = round( $data['total_time'], 2 );
			}
		}

		return $stats;
	}
}
