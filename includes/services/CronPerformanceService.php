<?php
/**
 * Cron Performance Service
 *
 * Tracks WordPress cron job performance with child spans for slow tasks.
 * Creates child spans only when cron execution exceeds the configured threshold.
 * Supports both wp-cron.php and WP-CLI execution contexts.
 *
 * @package OPA\Services
 */

namespace OPA\Services;

use OPA\Config;
use OPA\VendorPrefixed\OpenTelemetry\API\Globals;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanKind;

/**
 * Cron_Performance_Service Class
 *
 * Monitors WordPress cron task execution and creates child spans for slow operations.
 */
class CronPerformanceService {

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
	 * Cron hooks that have been wrapped.
	 *
	 * @var array
	 */
	private $wrapped_cron_hooks = array();

	/**
	 * Current cron span count.
	 *
	 * @var int
	 */
	private $cron_span_count = 0;

	/**
	 * Maximum number of cron spans per request.
	 *
	 * @var int
	 */
	private $max_cron_spans = 50;

	/**
	 * Constructor.
	 *
	 * @param SpanManager $span_manager Span manager instance.
	 * @param Config      $config Configuration instance.
	 */
	public function __construct( SpanManager $span_manager, Config $config ) {
		$this->span_manager   = $span_manager;
		$this->config         = $config;
		$this->max_cron_spans = $this->config->get( 'max_cron_spans', 50 );

		// Only initialize if we're in cron context.
		if ( $this->is_cron_context() ) {
			add_action( 'plugins_loaded', array( $this, 'wrap_cron_callbacks' ), PHP_INT_MAX );
		}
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
		if ( defined( 'WP_CLI' ) && WP_CLI && $this->is_cli_cron_command() ) {
			return true;
		}

		return false;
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
	 * Wrap registered callbacks for cron hooks.
	 *
	 * @return void
	 */
	public function wrap_cron_callbacks() {
		global $wp_filter;

		// Get all scheduled cron events.
		$cron_events = $this->get_all_cron_hooks();

		foreach ( $cron_events as $hook_name => $event_data ) {
			if ( ! isset( $wp_filter[ $hook_name ] ) || ! ( $wp_filter[ $hook_name ] instanceof \WP_Hook ) ) {
				continue;
			}

			$hook_obj = $wp_filter[ $hook_name ];

			// Collect callbacks to wrap.
			$to_wrap = array();

			foreach ( $hook_obj->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $idx => $callback_data ) {
					// Skip if already wrapped.
					if ( isset( $callback_data['_otelpress_cron_wrapped'] ) ) {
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

			// Wrap the callbacks.
			foreach ( $to_wrap as $item ) {
				$wrapped_callback = $this->create_wrapped_cron_callback(
					$hook_name,
					$item['callback'],
					$event_data
				);

				// Remove original.
				remove_filter( $hook_name, $item['callback'], $item['priority'] );

				// Add wrapped version.
				add_filter(
					$hook_name,
					$wrapped_callback,
					$item['priority'],
					$item['accepted_args']
				);

				// Mark as wrapped.
				if ( isset( $hook_obj->callbacks[ $item['priority'] ] ) ) {
					foreach ( $hook_obj->callbacks[ $item['priority'] ] as $idx => $cb ) {
						if ( $cb['function'] === $wrapped_callback ) {
							$hook_obj->callbacks[ $item['priority'] ][ $idx ]['_otelpress_cron_wrapped']  = true;
							$hook_obj->callbacks[ $item['priority'] ][ $idx ]['_otelpress_cron_original'] = $item['callback'];
							break;
						}
					}
				}
			}
		}
	}

	/**
	 * Create a wrapped callback that measures cron task execution time.
	 *
	 * @param string   $hook_name  Cron hook name.
	 * @param callable $callback   Original callback.
	 * @param array    $event_data Event scheduling data.
	 * @return callable Wrapped callback.
	 */
	private function create_wrapped_cron_callback( $hook_name, $callback, $event_data ) {
		return function ( ...$args ) use ( $hook_name, $callback, $event_data ) {
			// Check if we've exceeded max spans.
			if ( $this->cron_span_count >= $this->max_cron_spans ) {
				return is_callable( $callback ) ? call_user_func_array( $callback, $args ) : null;
			}

			$start_time = hrtime( true );

			// Execute original callback.
			$result = is_callable( $callback ) ? call_user_func_array( $callback, $args ) : null;

			// Calculate duration in milliseconds.
			$duration_ms = ( hrtime( true ) - $start_time ) / 1e6;

			// Config stores threshold in milliseconds.
			$threshold_ms = $this->config->get( 'slow_cron_threshold', 1000 );

			// Create span if slow.
			if ( $duration_ms >= $threshold_ms ) {
				$this->create_cron_span( $hook_name, $duration_ms / 1000, $event_data );
			}

			return $result;
		};
	}

	/**
	 * Create a child span for a cron task execution.
	 *
	 * @param string $hook_name  Cron hook name.
	 * @param float  $duration   Duration in seconds.
	 * @param array  $event_data Event scheduling data.
	 * @return void
	 */
	private function create_cron_span( $hook_name, $duration, $event_data ) {
		try {
			$tracer = Globals::tracerProvider()->getTracer( 'wordpress-cron' );

			if ( ! $tracer ) {
				return;
			}

			$prefix = $this->config->get_attribute_prefix();

			// Calculate start timestamp in nanoseconds (Unix epoch).
			$start_timestamp = (int) ( ( microtime( true ) - $duration ) * 1e9 );

			// Get current context to ensure span is a child of root span.
			$current_context = \OPA\VendorPrefixed\OpenTelemetry\Context\Context::getCurrent();

			// Create span with past start timestamp.
			$span = $tracer->spanBuilder( 'cron.task.' . $hook_name )
				->setParent( $current_context )
				->setSpanKind( SpanKind::KIND_INTERNAL )
				->setStartTimestamp( $start_timestamp )
				->startSpan();

			// Add cron-specific attributes.
			$span->setAttribute( $prefix . 'cron.hook', $hook_name );
			$span->setAttribute( $prefix . 'cron.duration_ms', round( $duration * 1000, 2 ) );

			// Add schedule info if available.
			if ( ! empty( $event_data['schedule'] ) ) {
				$span->setAttribute( $prefix . 'cron.schedule', $event_data['schedule'] );
				if ( ! empty( $event_data['interval'] ) ) {
					$span->setAttribute( $prefix . 'cron.recurrence', $event_data['interval'] );
				}
			} else {
				$span->setAttribute( $prefix . 'cron.schedule', 'single' );
			}

			if ( ! empty( $event_data['next_run'] ) ) {
				$span->setAttribute( $prefix . 'cron.next_run', $event_data['next_run'] );
			}

			// Mark as slow task.
			$span->setAttribute( $prefix . 'cron.slow', true );

			// End span.
			$span->end();

			++$this->cron_span_count;

		} catch ( \Throwable $e ) {
			// Silently fail to avoid breaking WordPress.
		}
	}

	/**
	 * Get all scheduled cron hooks with their event data.
	 *
	 * @return array Associative array of hook names and their event data.
	 */
	private function get_all_cron_hooks() {
		$crons = _get_cron_array();
		$hooks = array();

		if ( empty( $crons ) ) {
			return $hooks;
		}

		foreach ( $crons as $timestamp => $cronhooks ) {
			foreach ( $cronhooks as $hook => $events ) {
				if ( ! isset( $hooks[ $hook ] ) ) {
					foreach ( $events as $event ) {
						$hooks[ $hook ] = array(
							'schedule' => $event['schedule'] ?? false,
							'interval' => $event['interval'] ?? null,
							'next_run' => $timestamp,
						);
						break; // Only need one event's data per hook.
					}
				}
			}
		}

		return $hooks;
	}
}
