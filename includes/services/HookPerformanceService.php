<?php
/**
 * Hook Performance Service
 *
 * Tracks WordPress hook performance with child spans for slow hooks.
 * Creates child spans only when hook execution exceeds the configured threshold.
 *
 * @package OPA\Services
 */

namespace OPA\Services;

use OPA\Config;
use OPA\VendorPrefixed\OpenTelemetry\API\Globals;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanKind;

/**
 * Hook_Performance_Service Class
 *
 * Monitors WordPress hook execution and creates child spans for slow operations.
 * Supports both explicit hook tracing and dynamic "trace all slow hooks" mode.
 */
class HookPerformanceService {

	/**
	 * Hook fired by the "Slow Hook Execution" test of the built-in test suite.
	 *
	 * @var string
	 */
	const TEST_HOOK = 'opa_test_slow_hook';

	/**
	 * Span manager instance.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Configuration instance.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Active hook spans being tracked.
	 *
	 * @var array
	 */
	private $active_hook_spans = array();

	/**
	 * Hook execution counts for current request.
	 *
	 * @var array
	 */
	private $hook_counts = array();

	/**
	 * Hooks to trace (major WordPress hooks).
	 *
	 * @var array
	 */
	private $traced_hooks = array();

	/**
	 * Whether to trace all slow hooks.
	 *
	 * @var bool
	 */
	private $trace_all_slow_hooks = false;

	/**
	 * Maximum number of hook spans per request.
	 *
	 * @var int
	 */
	private $max_hook_spans = 50;

	/**
	 * Current hook span count.
	 *
	 * @var int
	 */
	private $hook_span_count = 0;

	/**
	 * Slow hook threshold in nanoseconds (cached for performance).
	 *
	 * @var float
	 */
	private $slow_hook_threshold_ns;

	/**
	 * Whether detailed statistics tracking is enabled (cached for performance).
	 *
	 * @var bool
	 */
	private $detailed_stats_enabled = false;

	/**
	 * Flag to disable wrapping once max spans is reached (performance optimization).
	 *
	 * @var bool
	 */
	private $wrapping_disabled = false;

	/**
	 * Wrapped callbacks created by this service, each pointing to the callback it wraps.
	 *
	 * Kept here, and not as a marker in the WP_Hook object, because WordPress replaces that
	 * object when a hook is left without callbacks, which happens while its only one is being wrapped.
	 *
	 * @var \WeakMap
	 */
	private $wrapped_callbacks;

	/**
	 * Constructor.
	 *
	 * @param SpanManager $span_manager Span manager instance.
	 * @param Config      $config Configuration instance.
	 */
	public function __construct( SpanManager $span_manager, Config $config ) {
		$this->span_manager      = $span_manager;
		$this->config            = $config;
		$this->wrapped_callbacks = new \WeakMap();

		// Cache configuration values for performance (avoid repeated lookups in hot path).
		$threshold_ms                 = $this->config->get( 'slow_hook_threshold', 100 );
		$this->slow_hook_threshold_ns = $threshold_ms * 1e6; // Convert ms to nanoseconds.
		$this->detailed_stats_enabled = $this->config->is_enabled( 'detailed_stats' );
		$this->trace_all_slow_hooks   = $this->config->get( 'trace_all_slow_hooks', false );
		$this->max_hook_spans         = $this->config->get( 'max_hook_spans', 50 );

		// Suppress deprecation errors when tracing all slow hooks.
		// This prevents E_USER_DEPRECATED errors from cluttering logs during hook tracing.
		if ( $this->trace_all_slow_hooks ) {
			add_filter( 'deprecated_function_trigger_error', '__return_false' );
			add_filter( 'deprecated_hook_trigger_error', '__return_false' );
			add_filter( 'deprecated_argument_trigger_error', '__return_false' );
			add_filter( 'deprecated_file_trigger_error', '__return_false' );
		}

		// Get list of major hooks to monitor.
		$this->traced_hooks = $this->get_traced_hooks();

		// The built-in test suite fires this hook to show what a slow hook looks like. It has to be
		// timed whatever the list above is; nothing else uses it, so it adds no work to other requests.
		$this->traced_hooks[] = self::TEST_HOOK;

		// Register timing monitors.
		$this->register_timing_monitors();
	}

	/**
	 * Get list of major WordPress hooks to trace.
	 *
	 * Focuses on hooks commonly used by plugins/themes that can cause performance issues.
	 *
	 * @return array List of hook names.
	 */
	private function get_traced_hooks() {
		$hooks = array(
			// Critical initialization hooks - commonly used by plugins.
			'muplugins_loaded',
			'plugins_loaded',
			'init',
			'wp_loaded',

			// Request/routing - frequent performance bottlenecks.
			'parse_request',
			'template_redirect',
			'pre_get_posts',
			'wp',

			// Template hooks - theme developers commonly hook here.
			'wp_head',
			'wp_footer',
			'wp_body_open',
			'get_header',
			'get_footer',
			'get_sidebar',

			// Content filters - heavy processing common here.
			'the_content',
			'the_excerpt',
			'the_title',
			'the_post',
			'comment_text',

			// Widget/sidebar hooks - can be slow with many widgets.
			'dynamic_sidebar_before',
			'dynamic_sidebar_after',
			'widget_display_callback',

			// Asset loading - common plugin bottleneck.
			'wp_enqueue_scripts',
			'admin_enqueue_scripts',
			'login_enqueue_scripts',
			'enqueue_block_editor_assets',

			// Admin hooks - dashboard slowness.
			'admin_init',
			'admin_menu',
			'admin_bar_menu',
			'current_screen',
			'admin_notices',
			'dashboard_glance_items',

			// Post/page save operations - data processing bottleneck.
			'save_post',
			'wp_insert_post_data',
			'post_updated',
			'transition_post_status',

			// Comment operations.
			'comment_post',
			'wp_insert_comment',
			'preprocess_comment',

			// User authentication - security plugins hook here.
			'wp_authenticate_user',
			'wp_login',
			'user_register',
			'profile_update',

			// Query modifications - database performance impact.
			'posts_clauses',
			'posts_where',
			'posts_join',
			'posts_request',
			'posts_results',
			'the_posts',

			// REST API - common in headless/app scenarios.
			'rest_api_init',
			'rest_pre_dispatch',
			'rest_post_dispatch',

			// WooCommerce hooks (if installed) - major performance impact.
			'woocommerce_init',
			'woocommerce_before_template_part',
			'woocommerce_after_template_part',
			'woocommerce_before_single_product',
			'woocommerce_after_single_product',
			'woocommerce_before_shop_loop',
			'woocommerce_after_shop_loop',

			// Cron operations.
			'wp_cron',

			// Email sending - can be slow.
			'wp_mail',
			'phpmailer_init',

			// Multisite-specific hooks.
			'network_admin_menu',
			'network_admin_notices',
			'switch_blog',
			'wpmu_new_blog',
			'delete_blog',
			'add_user_to_blog',
			'remove_user_from_blog',
			'wp_initialize_site',
			'wp_update_site',

			// Shutdown - cleanup operations.
			'shutdown',
		);

		/**
		 * Filter the list of hooks to trace.
		 *
		 * @param array $hooks List of hook names to trace.
		 */
		return apply_filters( 'otelpress_traced_hooks', $hooks );
	}

	/**
	 * Register timing monitors for hooks.
	 *
	 * Wraps each registered callback to measure individual execution time.
	 *
	 * @return void
	 */
	private function register_timing_monitors() {
		// Hook early to wrap existing callbacks.
		add_action(
			'plugins_loaded',
			array( $this, 'wrap_hook_callbacks' ),
			PHP_INT_MAX
		);

		// Also hook on 'wp_loaded' to catch any callbacks added late.
		add_action(
			'wp_loaded',
			array( $this, 'wrap_hook_callbacks' ),
			-1000
		);
	}

	/**
	 * Wrap registered callbacks for monitored hooks.
	 *
	 * @return void
	 */
	public function wrap_hook_callbacks() {
		global $wp_filter;

		foreach ( $this->traced_hooks as $hook ) {
			if ( ! isset( $wp_filter[ $hook ] ) || ! ( $wp_filter[ $hook ] instanceof \WP_Hook ) ) {
				continue;
			}

			$hook_obj = $wp_filter[ $hook ];

			// Collect callbacks to wrap (avoid modifying while iterating).
			$to_wrap = array();

			foreach ( $hook_obj->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $idx => $callback_data ) {
					// Skip if already wrapped.
					if ( $callback_data['function'] instanceof \Closure && isset( $this->wrapped_callbacks[ $callback_data['function'] ] ) ) {
						continue;
					}

					$to_wrap[] = array(
						'priority'      => $priority,
						'callback'      => $callback_data['function'],
						'accepted_args' => $callback_data['accepted_args'],
						'idx'           => $idx,
					);
				}
			}

			// Now wrap them by removing and re-adding.
			foreach ( $to_wrap as $item ) {
				// Capture backtrace BEFORE wrapping so we get the original callback location.
				$backtrace = $this->capture_backtrace( $hook, $item['callback'] );

				$wrapped_callback = $this->create_wrapped_callback( $hook, $item['callback'], $backtrace );

				// Remove original.
				remove_filter( $hook, $item['callback'], $item['priority'] );

				// Add wrapped version.
				add_filter(
					$hook,
					$wrapped_callback,
					$item['priority'],
					$item['accepted_args']
				);

				// Remember the wrapped version, so the next pass does not wrap it again.
				$this->wrapped_callbacks[ $wrapped_callback ] = $item['callback'];
			}
		}
	}

	/**
	 * Create a wrapped callback that measures execution time.
	 *
	 * @param string   $hook              Hook name.
	 * @param callable $callback          Original callback.
	 * @param string   $captured_backtrace Pre-captured backtrace of original callback.
	 * @return callable Wrapped callback.
	 */
	private function create_wrapped_callback( $hook, $callback, $captured_backtrace = '' ) {
		return function ( ...$args ) use ( $hook, $callback, $captured_backtrace ) {
			// Early exit: skip timing if wrapping is disabled (performance optimization).
			if ( $this->wrapping_disabled ) {
				return is_callable( $callback ) ? call_user_func_array( $callback, $args ) : $args[0] ?? null;
			}

			// Measure execution time in nanoseconds for precision and performance.
			$start_time = hrtime( true );
			$backtrace  = $captured_backtrace;

			// Execute original callback.
			$result = is_callable( $callback ) ? call_user_func_array( $callback, $args ) : $args[0] ?? null;

			// Calculate duration in nanoseconds first.
			$duration_ns = hrtime( true ) - $start_time;

			// Fast path: exit early if below threshold (avoids division and span creation overhead).
			// Using cached threshold in nanoseconds for faster integer comparison.
			if ( $duration_ns < $this->slow_hook_threshold_ns ) {
				return $result;
			}

			// Slow path: hook exceeded threshold - create span.
			$duration_seconds = $duration_ns / 1e9;
			$this->create_hook_span( $hook, $duration_seconds, $backtrace );

			// Only track detailed statistics if explicitly enabled (lazy stats optimization).
			if ( $this->detailed_stats_enabled ) {
				$this->track_hook_stat( $hook, $duration_seconds, true );
			}

			return $result;
		};
	}


	/**
	 * Create a child span for a hook execution.
	 *
	 * @param string      $hook Hook name.
	 * @param float       $duration Duration in seconds.
	 * @param string|null $backtrace Backtrace string.
	 * @return void
	 */
	private function create_hook_span( $hook, $duration, $backtrace = null ) {
		try {
			$tracer = Globals::tracerProvider()->getTracer( 'wordpress-hooks' );

			if ( ! $tracer ) {
				return;
			}

			$prefix = $this->config->get_attribute_prefix();

			// Calculate start timestamp in nanoseconds (Unix epoch).
			// Use microtime(true) for Unix timestamp, not hrtime(true).
			$start_timestamp = (int) ( ( microtime( true ) - $duration ) * 1e9 );

			// Get current context to ensure span is a child of root span.
			$current_context = \OPA\VendorPrefixed\OpenTelemetry\Context\Context::getCurrent();

			// Create span with past start timestamp, explicitly setting parent context.
			$span = $tracer->spanBuilder( 'hook.' . $hook )
				->setParent( $current_context )
				->setSpanKind( SpanKind::KIND_INTERNAL )
				->setStartTimestamp( $start_timestamp )
				->startSpan();

			// Add attributes.
			$span->setAttribute( $prefix . 'hook.name', $hook );
			$span->setAttribute( $prefix . 'hook.duration_ms', round( $duration * 1000, 2 ) );

			// Add backtrace if available.
			if ( $backtrace ) {
				$span->setAttribute( $prefix . 'code.backtrace', $backtrace );
			}

			// Increment count.
			if ( ! isset( $this->hook_counts[ $hook ] ) ) {
				$this->hook_counts[ $hook ] = 0;
			}
			++$this->hook_counts[ $hook ];
			$span->setAttribute( $prefix . 'hook.execution_count', $this->hook_counts[ $hook ] );

			// End span (it already happened).
			$span->end();

			++$this->hook_span_count;

			// Performance optimization: disable wrapping once max spans is reached.
			// This prevents unnecessary timing overhead for remaining hooks in the request.
			if ( $this->hook_span_count >= $this->max_hook_spans ) {
				$this->wrapping_disabled = true;
			}
		} catch ( \Throwable $e ) {
			// Silently fail to avoid breaking WordPress.
		}
	}

	/**
	 * Track statistics for a hook execution.
	 *
	 * @param string $hook     Hook name.
	 * @param float  $duration Duration in seconds.
	 * @param bool   $is_slow  Whether this execution exceeded the threshold.
	 * @return void
	 */
	private function track_hook_stat( $hook, $duration, $is_slow ) {
		if ( ! isset( $GLOBALS['_otel_stats'] ) ) {
			$GLOBALS['_otel_stats'] = array();
		}

		$category = 'hook.' . $hook;

		if ( ! isset( $GLOBALS['_otel_stats'][ $category ] ) ) {
			$GLOBALS['_otel_stats'][ $category ] = array(
				'total_count' => 0,
				'slow_count'  => 0,
				'total_time'  => 0.0,
			);
		}

		++$GLOBALS['_otel_stats'][ $category ]['total_count'];
		$GLOBALS['_otel_stats'][ $category ]['total_time'] += $duration;

		if ( $is_slow ) {
			++$GLOBALS['_otel_stats'][ $category ]['slow_count'];
		}
	}

	/**
	 * Capture callback information showing where the slow code is.
	 * Extracts file/line/function from the callback itself.
	 *
	 * @param string   $hook_name Hook name.
	 * @param callable $callback  The callback being executed.
	 * @return string Concise info showing callback origin.
	 */
	private function capture_backtrace( $hook_name, $callback ) {
		// Check if backtraces are disabled.
		if ( ! $this->config->is_enabled( 'capture_backtraces' ) ) {
			return '';
		}

		$plugin_dir = dirname( dirname( __DIR__ ) ); // Get otelpress-agent directory.

		// Extract callback info using reflection.
		try {
			$reflection    = null;
			$callback_type = 'unknown';

			if ( is_string( $callback ) ) {
				// Function name as string.
				$callback_type = 'string';
				$reflection    = new \ReflectionFunction( $callback );
			} elseif ( is_array( $callback ) && count( $callback ) === 2 ) {
				// [object/class, method].
				$callback_type = 'array';
				$reflection    = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( $callback instanceof \Closure ) {
				// Closure - use ReflectionFunction, not ReflectionMethod.
				$callback_type = 'closure';
				$reflection    = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				// Invokable object (not a closure).
				$callback_type = 'invokable';
				$reflection    = new \ReflectionMethod( $callback, '__invoke' );
			} elseif ( is_callable( $callback ) ) {
				// Try to reflect as function.
				$callback_type = 'callable';
				$reflection    = new \ReflectionFunction( $callback );
			}

			if ( $reflection ) {
				$file = $reflection->getFileName();
				$line = $reflection->getStartLine();

				// Only include if it's in wp-content and not our own code.
				$in_wp_content = false !== strpos( $file, '/wp-content/' );
				$is_plugin_dir = strpos( $file, $plugin_dir );

				if ( $file && $in_wp_content && 0 !== $is_plugin_dir ) {
					if ( preg_match( '#/wp-content/(plugins|themes|mu-plugins)/(.+)$#', $file, $matches ) ) {
						$location = $matches[1] . '/' . $matches[2];

						// Get function name.
						$function = '';
						if ( $reflection instanceof \ReflectionMethod ) {
							$function = $reflection->getDeclaringClass()->getName() . '::' . $reflection->getName();
						} else {
							$function = $reflection->getName();
							// Show {closure} instead of {closure:/full/path...}.
							if ( false !== strpos( $function, '{closure' ) ) {
								$function = '{closure}';
							}
						}

						$result = $location . ':' . $line . ( $function ? ' (' . $function . ')' : '' );
						return $result;
					}
				}
			}
		} catch ( \ReflectionException $e ) {
			// Fall through to backtrace approach.
		}

		// Fallback: use debug_backtrace if reflection didn't work.
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 15 );
		$frames    = array();

		foreach ( $backtrace as $frame ) {
			$file = $frame['file'] ?? '';

			// Skip if not in wp-content.
			if ( false === strpos( $file, '/wp-content/' ) ) {
				continue;
			}

			// Skip our own instrumentation.
			if ( strpos( $file, $plugin_dir ) === 0 ) {
				continue;
			}

			// Extract relative path from wp-content.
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

				// Only show first 3 relevant frames.
				if ( count( $frames ) >= 3 ) {
					break;
				}
			}
		}

		$result = ! empty( $frames ) ? implode( ' → ', $frames ) : '';
		return $result;
	}
}
