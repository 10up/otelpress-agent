<?php
/**
 * Test Suite Admin Page
 *
 * Provides an admin interface for running OtelPress Agent test scenarios
 * to verify error tracking and performance instrumentation.
 *
 * @package OPA\Admin
 * @since 1.0.0
 */

namespace OPA\Admin;

use OPA\Bootstrap;
use OPA\Config;
use OPA\Services\HookPerformanceService;

/**
 * TestSuite Class
 *
 * Manages the test suite admin page.
 */
class TestSuite {

	/**
	 * Config instance.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Constructor.
	 *
	 * @param Config $config Configuration instance.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Initialize test suite.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
		add_action( 'wp_ajax_opa_run_test', [ $this, 'ajax_run_test' ] );

		// Callback of the slow hook test. Hook callbacks are wrapped for timing once plugins have
		// loaded, so it has to be registered here, not when the test runs.
		add_action( HookPerformanceService::TEST_HOOK, [ $this, 'run_slow_hook_callback' ] );
	}

	/**
	 * Callback of the slow hook test: waits for longer than the slow hook threshold.
	 *
	 * @return void
	 */
	public function run_slow_hook_callback() {
		usleep( (int) ( $this->get_slow_hook_delay_ms() * 1000 ) );
	}

	/**
	 * How long the slow hook test waits, in milliseconds: one and a half times the threshold.
	 *
	 * @return float
	 */
	private function get_slow_hook_delay_ms() {
		return $this->config->get( 'slow_hook_threshold', 100 ) * 1.5;
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'settings_page_otelpress-agent' !== $hook ) {
			return;
		}

		// Inline styles for test page.
		$css = '
			.opa-test-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin: 20px 0; }
			.opa-test-card { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 20px; cursor: pointer; transition: all 0.2s; }
			.opa-test-card:hover { border-color: #2271b1; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
			.opa-test-card.danger { border-left: 4px solid #dc3545; }
			.opa-test-card h3 { margin: 0 0 10px; color: #1d2327; font-size: 16px; }
			.opa-test-card p { margin: 0; color: #646970; font-size: 13px; }
			.opa-test-results { margin-top: 30px; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 20px; display: none; }
			.opa-test-results.active { display: block; }
			.opa-test-results h3 { margin-top: 0; }
			.opa-test-output { background: #f0f0f1; padding: 15px; border-left: 4px solid #2271b1; margin: 15px 0; }
			.opa-config-section { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 20px; margin: 20px 0; }
			.opa-config-table { width: 100%; }
			.opa-config-table td { padding: 8px 0; }
			.opa-config-table td:first-child { font-weight: 600; width: 30%; }
			.opa-spinner { border: 3px solid #f3f3f3; border-top: 3px solid #2271b1; border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; margin: 20px auto; display: none; }
			.opa-spinner.active { display: block; }
			@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
			.opa-trace-id { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 12px; border-radius: 4px; margin: 15px 0; }
			.opa-trace-id strong { display: block; margin-bottom: 5px; }
			.opa-trace-id code { background: #fff; padding: 4px 8px; border-radius: 3px; font-family: monospace; font-size: 13px; }
			.opa-trace-link { display: inline-block; background: #2271b1; color: #fff; padding: 8px 12px; border-radius: 3px; text-decoration: none; margin-top: 8px; font-weight: 600; transition: background 0.2s; }
			.opa-trace-link:hover { background: #135e96; color: #fff; }
			.opa-trace-link:focus { box-shadow: 0 0 0 2px #2271b1; outline: 2px solid transparent; }
		';
		wp_add_inline_style( 'common', $css );

		// Inline JavaScript for test execution.
		$js = '
			jQuery(document).ready(function($) {
				$(".opa-test-card").on("click", function() {
					var test = $(this).data("test");
					var $results = $(".opa-test-results");
					var $spinner = $(".opa-spinner");
					var $output = $(".opa-test-output-content");

					$results.addClass("active");
					$spinner.addClass("active");
					$output.html("");

					$.ajax({
						url: ajaxurl,
						type: "POST",
						data: {
							action: "opa_run_test",
							test: test,
							nonce: "' . wp_create_nonce( 'opa_run_test' ) . '"
						},
						headers: window.WP_OTEL_TRACE_CONTEXT ? {
							"traceparent": window.WP_OTEL_TRACE_CONTEXT
						} : {},
						xhrFields: {
							withCredentials: true
						},
						success: function(response) {
							$spinner.removeClass("active");
							if (response.success) {
								var html = response.data.output;

								// Add trace ID if available
								if (response.data.trace_id) {
									var traceHtml = "<div class=\"opa-trace-id\"><strong>Trace ID:</strong> <code>" + response.data.trace_id + "</code>";

									// Add clickable link if trace URL is available
									if (response.data.trace_url) {
										traceHtml += "<br><a href=\"" + response.data.trace_url + "\" target=\"_blank\" class=\"opa-trace-link\">View Trace in Collector &rarr;</a>";
									} else {
										traceHtml += "<br><small>Use this ID to find the trace in your collector (SigNoz, Jaeger, etc.)</small>";
									}

									traceHtml += "</div>";
									html = traceHtml + html;
								}

								$output.html(html);
							} else {
								$output.html("<p style=\"color: #dc3545;\">Error: " + response.data.message + "</p>");
							}
						},
						error: function() {
							$spinner.removeClass("active");
							$output.html("<p style=\"color: #dc3545;\">Request failed</p>");
						}
					});
				});
			});
		';
		wp_add_inline_script( 'jquery', $js );
	}

	/**
	 * AJAX handler for running tests.
	 *
	 * @return void
	 */
	public function ajax_run_test() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_run_test' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed', 'otelpress-agent' ) ] );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ] );
		}

		$test = isset( $_POST['test'] ) ? sanitize_key( $_POST['test'] ) : '';

		if ( empty( $test ) ) {
			wp_send_json_error( [ 'message' => __( 'No test specified', 'otelpress-agent' ) ] );
		}

		// Run test and capture output.
		ob_start();
		$this->run_test( $test );
		$output = ob_get_clean();

		// Capture trace ID from root span.
		$trace_id  = null;
		$trace_url = null;
		$bootstrap = Bootstrap::get_instance();
		$root_span = $bootstrap->get_root_span();
		if ( $root_span ) {
			$trace_id  = $root_span->getContext()->getTraceId();
			$trace_url = $this->config->get_trace_url( $trace_id );
		}

		wp_send_json_success(
			[
				'output'    => $output,
				'trace_id'  => $trace_id,
				'trace_url' => $trace_url,
			]
		);
	}

	/**
	 * Run a specific test.
	 *
	 * @param string $test Test name.
	 * @return void
	 */
	private function run_test( $test ) {
		switch ( $test ) {
			case 'warning':
				$this->test_warning();
				break;

			case 'notice':
				$this->test_notice();
				break;

			case 'slow_query':
				$this->test_slow_query();
				break;

			case 'slow_hook':
				$this->test_slow_hook();
				break;

			case 'slow_external':
				$this->test_slow_external();
				break;

			case 'multiple_errors':
				$this->test_multiple_errors();
				break;

			case 'comprehensive':
				$this->test_comprehensive();
				break;

			default:
				echo '<p style="color: #dc3545;">Unknown test: ' . esc_html( $test ) . '</p>';
				break;
		}
	}

	/**
	 * Check if a required feature is enabled and show notice if not.
	 *
	 * @param string $feature_key    Feature key (e.g., 'error_tracking').
	 * @param string $feature_label  Human-readable feature name (e.g., 'Error Tracking').
	 * @param string $constant_name  WordPress constant name (e.g., 'WP_OTEL_ENABLE_ERROR_TRACKING').
	 * @return bool True if feature is enabled, false otherwise.
	 */
	private function check_feature_enabled( $feature_key, $feature_label, $constant_name ) {
		if ( $this->config->is_enabled( $feature_key ) ) {
			return true;
		}

		// Feature is disabled - show helpful message.
		echo '<div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; margin: 15px 0; border-radius: 3px;">';
		echo '<h4 style="margin-top: 0; color: #856404;">⚠️ ' . esc_html__( 'Feature Not Enabled', 'otelpress-agent' ) . '</h4>';
		echo '<p style="margin: 10px 0;">';
		printf(
			/* translators: 1: feature name in bold */
			esc_html__( 'This test requires the %s feature, which is currently disabled.', 'otelpress-agent' ),
			'<strong>' . esc_html( $feature_label ) . '</strong>'
		);
		echo '</p>';

		echo '<p style="margin: 10px 0;"><strong>' . esc_html__( 'To enable this feature:', 'otelpress-agent' ) . '</strong></p>';
		echo '<ol style="margin: 10px 0 10px 20px; line-height: 1.6;">';

		// Option 1: Via Configurator UI.
		$configurator_url = admin_url( 'options-general.php?page=otelpress-agent&tab=configurator' );
		echo '<li>';
		printf(
			/* translators: 1: opening link tag, 2: closing link tag */
			esc_html__( 'Use the %1$sConfigurator%2$s to enable it and save as a debug-cookie configuration', 'otelpress-agent' ),
			'<a href="' . esc_url( $configurator_url ) . '" style="font-weight: 600; color: #2271b1; text-decoration: none;">',
			'</a>'
		);
		echo '</li>';

		// Option 2: Via wp-config.php constant.
		echo '<li>';
		printf(
			/* translators: 1: constant name in code tag */
			esc_html__( 'Add this constant to your wp-config.php: %s', 'otelpress-agent' ),
			'<code style="background: #f7f7f7; padding: 2px 6px; border-radius: 3px; font-family: monospace; font-size: 13px;">' .
			esc_html( "define( '{$constant_name}', true );" ) .
			'</code>'
		);
		echo '</li>';

		echo '</ol>';

		// Additional info based on feature type.
		if ( 'low_level_instrumentation' === $feature_key ) {
			echo '<p style="margin: 10px 0; padding: 10px; background: #e7f3ff; border-left: 3px solid #2196F3; border-radius: 3px; font-size: 13px;">';
			echo '<strong>ℹ️ ' . esc_html__( 'Note:', 'otelpress-agent' ) . '</strong> ';
			esc_html_e( 'Low-Level Instrumentation also requires the OpenTelemetry PHP extension to be installed.', 'otelpress-agent' );
			echo '</p>';
		}

		echo '</div>';

		return false;
	}

	/**
	 * Test: PHP Warning.
	 *
	 * @return void
	 */
	private function test_warning() {
		// Check if error tracking is enabled.
		if ( ! $this->check_feature_enabled(
			'error_tracking',
			'Error Tracking',
			'WP_OTEL_ENABLE_ERROR_TRACKING'
		) ) {
			return;
		}

		echo '<h4>PHP Warning Test</h4>';
		echo '<p>Triggering a PHP warning by accessing undefined array key...</p>';

		// Trigger a warning.
		$undefined_array = array();
		$value           = $undefined_array['nonexistent_key'];

		echo '<div class="opa-test-output">';
		echo '<strong>What to look for:</strong><br>';
		echo '• Error event on the root span<br>';
		echo '• Error type: Warning<br>';
		echo '• Error message about undefined array key<br>';
		echo '• File and line number information';
		echo '</div>';
	}

	/**
	 * Test: PHP Notice.
	 *
	 * @return void
	 */
	private function test_notice() {
		// Check if error tracking is enabled.
		if ( ! $this->check_feature_enabled(
			'error_tracking',
			'Error Tracking',
			'WP_OTEL_ENABLE_ERROR_TRACKING'
		) ) {
			return;
		}

		echo '<h4>PHP Notice Test</h4>';
		echo '<p>Triggering a PHP notice by accessing undefined variable...</p>';

		// Trigger a notice.
		echo $undefined_variable; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Deliberately undefined, to trigger a PHP warning.

		echo '<div class="opa-test-output">';
		echo '<strong>What to look for:</strong><br>';
		echo '• Error event on the root span<br>';
		echo '• Error type: Notice<br>';
		echo '• Error message about undefined variable<br>';
		echo '• Stack trace information';
		echo '</div>';
	}

	/**
	 * Test: Slow Database Query.
	 *
	 * @return void
	 */
	private function test_slow_query() {
		// Check if low-level instrumentation is enabled.
		if ( ! $this->check_feature_enabled(
			'low_level_instrumentation',
			'Low-Level Instrumentation',
			'WP_OTEL_ENABLE_LOW_LEVEL_INSTRUMENTATION'
		) ) {
			return;
		}

		global $wpdb;

		// Read configured threshold and calculate delay that exceeds it.
		$threshold_ms  = $this->config->get( 'slow_query_threshold', 200 );
		$delay_seconds = ( $threshold_ms * 1.5 ) / 1000;

		echo '<h4>Slow Database Query Test</h4>';
		printf(
			'<p>Executing a slow database query (SLEEP %.3f seconds, threshold: %dms)...</p>',
			(float) $delay_seconds,
			(int) $threshold_ms
		);

		$start = microtime( true );
		$wpdb->query( $wpdb->prepare( 'SELECT SLEEP(%f)', $delay_seconds ) );
		$duration = microtime( true ) - $start;

		echo '<p style="color: #28a745;">✓ Query completed in ' . number_format( $duration, 3 ) . ' seconds</p>';
		echo '<div class="opa-test-output">';
		echo '<strong>What to look for:</strong><br>';
		printf( '• Child span for database query (threshold: %dms = %.3fs)<br>', (int) $threshold_ms, (float) ( $threshold_ms / 1000 ) );
		printf( '• Query text: SELECT SLEEP(%.3f)<br>', (float) $delay_seconds );
		printf( '• Duration: ~%.3f seconds<br>', (float) $delay_seconds );
		echo '• Span name should indicate it\'s a database operation';
		echo '</div>';
	}

	/**
	 * Test: Slow Hook Execution.
	 *
	 * @return void
	 */
	private function test_slow_hook() {
		// Check if hook tracing is enabled.
		if ( ! $this->check_feature_enabled(
			'hook_tracing',
			'Hook Tracing',
			'WP_OTEL_ENABLE_HOOK_TRACING'
		) ) {
			return;
		}

		// Read configured threshold and the delay that exceeds it.
		$threshold_ms  = $this->config->get( 'slow_hook_threshold', 100 );
		$delay_seconds = $this->get_slow_hook_delay_ms() / 1000;

		echo '<h4>Slow Hook Execution Test</h4>';
		printf(
			'<p>Executing a slow WordPress hook (%.3f seconds, threshold: %dms)...</p>',
			(float) $delay_seconds,
			(int) $threshold_ms
		);

		$start = microtime( true );
		do_action( HookPerformanceService::TEST_HOOK );
		$duration = microtime( true ) - $start;

		echo '<p style="color: #28a745;">✓ Hook executed in ' . number_format( $duration, 3 ) . ' seconds</p>';
		echo '<div class="opa-test-output">';
		echo '<strong>What to look for:</strong><br>';
		printf( '• Child span for hook execution (threshold: %dms = %.3fs)<br>', (int) $threshold_ms, (float) ( $threshold_ms / 1000 ) );
		echo '• Hook name: opa_test_slow_hook<br>';
		printf( '• Duration: ~%.3f seconds<br>', (float) $delay_seconds );
		echo '• Callback information if available';
		echo '</div>';
	}

	/**
	 * Test: Slow External Request.
	 *
	 * @return void
	 */
	private function test_slow_external() {
		// Check if low-level instrumentation is enabled.
		if ( ! $this->check_feature_enabled(
			'low_level_instrumentation',
			'Low-Level Instrumentation',
			'WP_OTEL_ENABLE_LOW_LEVEL_INSTRUMENTATION'
		) ) {
			return;
		}

		// Read configured threshold and calculate delay that exceeds it.
		$threshold_ms  = $this->config->get( 'slow_http_threshold', 1000 );
		$delay_seconds = (int) ceil( ( $threshold_ms * 1.5 ) / 1000 );

		echo '<h4>Slow External Request Test</h4>';
		printf(
			'<p>Making a slow external HTTP request (%d seconds, threshold: %dms)...</p>',
			(int) $delay_seconds,
			(int) $threshold_ms
		);

		// Use httpbin.org delay endpoint to simulate slow request.
		$url     = sprintf( 'https://httpbin.org/delay/%d', $delay_seconds );
		$timeout = max( 10, $delay_seconds + 5 );

		$start    = microtime( true );
		$response = wp_remote_get( $url, array( 'timeout' => $timeout ) );
		$duration = microtime( true ) - $start;

		if ( is_wp_error( $response ) ) {
			echo '<p style="color: #dc3545;">✗ Request failed: ' . esc_html( $response->get_error_message() ) . '</p>';
		} else {
			echo '<p style="color: #28a745;">✓ Request completed in ' . number_format( $duration, 3 ) . ' seconds</p>';
			echo '<div class="opa-test-output">';
			echo '<strong>What to look for:</strong><br>';
			printf( '• Child span for HTTP request (threshold: %dms = %.3fs)<br>', (int) $threshold_ms, (float) ( $threshold_ms / 1000 ) );
			printf( '• URL: %s<br>', esc_html( $url ) );
			printf( '• Duration: ~%d seconds<br>', (int) $delay_seconds );
			echo '• HTTP status code: 200';
			echo '</div>';
		}
	}

	/**
	 * Test: Multiple Errors.
	 *
	 * @return void
	 */
	private function test_multiple_errors() {
		// Check if error tracking is enabled.
		if ( ! $this->check_feature_enabled(
			'error_tracking',
			'Error Tracking',
			'WP_OTEL_ENABLE_ERROR_TRACKING'
		) ) {
			return;
		}

		echo '<h4>Multiple Errors Test</h4>';
		echo '<p>Triggering multiple errors in sequence...</p>';

		// Error 1: Notice.
		echo '<p>1. Triggering notice...</p>';
		echo $undefined_var_1; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Deliberately undefined, to trigger a PHP warning.

		// Error 2: Warning.
		echo '<p>2. Triggering warning...</p>';
		$arr = array();
		$val = $arr['missing'];

		// Error 3: Another notice.
		echo '<p>3. Triggering another notice...</p>';
		echo $undefined_var_2; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Deliberately undefined, to trigger a PHP warning.

		echo '<div class="opa-test-output">';
		echo '<strong>What to look for:</strong><br>';
		echo '• Multiple error events on the root span<br>';
		echo '• Each error should have its own event<br>';
		echo '• Different error messages for each<br>';
		echo '• Timestamps showing sequence';
		echo '</div>';
	}

	/**
	 * Test: Comprehensive Instrumentation.
	 *
	 * @return void
	 */
	private function test_comprehensive() {
		// Check if low-level instrumentation is enabled.
		if ( ! $this->check_feature_enabled(
			'low_level_instrumentation',
			'Low-Level Instrumentation',
			'WP_OTEL_ENABLE_LOW_LEVEL_INSTRUMENTATION'
		) ) {
			return;
		}

		// Read configured threshold for database query.
		$query_threshold_ms  = $this->config->get( 'slow_query_threshold', 200 );
		$query_delay_seconds = ( $query_threshold_ms * 1.5 ) / 1000;

		echo '<h4>Comprehensive Instrumentation Test</h4>';
		echo '<p>Running full suite of low-level instrumentation tests...</p>';

		$test_dir = WP_CONTENT_DIR . '/uploads/otel-test';

		// 1. File I/O Operations.
		echo '<h5>1. File I/O Operations</h5>';
		if ( ! is_dir( $test_dir ) ) {
			wp_mkdir_p( $test_dir );
		}
		$test_file = $test_dir . '/test.txt';
		file_put_contents( $test_file, str_repeat( 'test data ', 10000 ) );
		$content = file_get_contents( $test_file );
		echo '<p style="color: #28a745;">✓ File operations completed</p>';

		// 2. Directory Operations.
		echo '<h5>2. Directory Operations</h5>';
		$files   = scandir( $test_dir );
		$matches = glob( $test_dir . '/*' );
		echo '<p style="color: #28a745;">✓ Directory operations completed</p>';

		// 3. Serialization Operations.
		echo '<h5>3. Serialization Operations</h5>';
		$large_array  = array_fill( 0, 10000, 'test data' );
		$serialized   = serialize( $large_array );
		$unserialized = unserialize( $serialized );
		$json         = json_encode( $large_array );
		$decoded      = json_decode( $json );
		echo '<p style="color: #28a745;">✓ Serialization operations completed</p>';

		// 4. Database Operations.
		echo '<h5>4. Database Operations</h5>';
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT SLEEP(%f)', $query_delay_seconds ) );
		echo '<p style="color: #28a745;">✓ Database operations completed</p>';

		// Cleanup.
		if ( file_exists( $test_file ) ) {
			unlink( $test_file );
		}
		if ( is_dir( $test_dir ) ) {
			rmdir( $test_dir );
		}

		echo '<div class="opa-test-output">';
		echo '<strong>What to look for:</strong><br>';
		echo '• Child spans for slow operations only (based on thresholds)<br>';
		printf( '• Database query span (~%.3fs > %dms threshold)<br>', (float) $query_delay_seconds, (int) $query_threshold_ms );
		echo '• File I/O, serialization spans only if they exceed thresholds<br>';
		echo '• Clean transaction name and timing';
		echo '</div>';
	}

	/**
	 * Render test suite tab content.
	 *
	 * @return void
	 */
	public function render_test_tab() {
		// Disable test suite when debug cookie is active.
		if ( $this->config->is_debug_cookie_active() ) {
			?>
			<div class="notice notice-warning inline">
				<p>
					<strong><?php esc_html_e( 'Test Suite Disabled', 'otelpress-agent' ); ?></strong><br>
					<?php
					printf(
						/* translators: 1: opening link tag, 2: closing link tag */
						esc_html__( 'The test suite is disabled while debug-cookie mode is active. AJAX requests cannot include the cookie, which would cause test results to differ from your actual configuration. %1$sDisable debug mode%2$s in the admin bar to use the test suite.', 'otelpress-agent' ),
						'<a href="#" onclick="document.querySelector(\'.opa-debug-toggle a\').click(); return false;">',
						'</a>'
					);
					?>
				</p>
			</div>
			<?php
			return;
		}
		?>
		<?php if ( empty( $this->config->get_trace_url_pattern() ) ) : ?>
			<div class="notice notice-info inline">
				<p>
					<strong><?php esc_html_e( 'Tip:', 'otelpress-agent' ); ?></strong>
					<?php
					printf(
						/* translators: 1: opening link tag, 2: closing link tag */
						esc_html__( 'Configure %1$sTrace URL Pattern%2$s in Current Configuration to make trace IDs clickable.', 'otelpress-agent' ),
						'<a href="' . esc_url( admin_url( 'options-general.php?page=otelpress-agent&tab=config' ) ) . '">',
						'</a>'
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<div class="opa-config-section">
			<h3><?php esc_html_e( 'How to Use the Test Suite', 'otelpress-agent' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Click any test below to run it', 'otelpress-agent' ); ?></li>
				<li>
					<?php
					if ( ! empty( $this->config->get_trace_url_pattern() ) ) {
						esc_html_e( 'Click the "View Trace in Collector" link to jump directly to the trace', 'otelpress-agent' );
					} else {
						esc_html_e( 'Copy the Trace ID and search for it in your OpenTelemetry collector (SigNoz, Jaeger, etc.)', 'otelpress-agent' );
					}
					?>
				</li>
				<li><?php esc_html_e( 'Verify error events and child spans are present', 'otelpress-agent' ); ?></li>
			</ol>
		</div>

		<h2><?php esc_html_e( 'Error Tracking Tests', 'otelpress-agent' ); ?></h2>
		<p><?php esc_html_e( 'These tests verify that errors are being captured in traces:', 'otelpress-agent' ); ?></p>

		<div class="opa-test-grid">
			<div class="opa-test-card" data-test="warning">
				<h3><?php esc_html_e( 'PHP Warning', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Triggers a PHP warning by accessing an undefined array key.', 'otelpress-agent' ); ?></p>
			</div>

			<div class="opa-test-card" data-test="notice">
				<h3><?php esc_html_e( 'PHP Notice', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Triggers a PHP notice by accessing an undefined variable.', 'otelpress-agent' ); ?></p>
			</div>

			<div class="opa-test-card" data-test="multiple_errors">
				<h3><?php esc_html_e( 'Multiple Errors', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Triggers multiple errors in sequence to test error event collection.', 'otelpress-agent' ); ?></p>
			</div>
		</div>

		<h2><?php esc_html_e( 'Performance Tests', 'otelpress-agent' ); ?></h2>
		<p><?php esc_html_e( 'These tests trigger slow operations to verify span creation:', 'otelpress-agent' ); ?></p>

		<div class="opa-test-grid">
			<div class="opa-test-card" data-test="slow_query">
				<h3><?php esc_html_e( 'Slow Database Query', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Executes a slow database query (0.3 seconds) to test query instrumentation.', 'otelpress-agent' ); ?></p>
			</div>

			<div class="opa-test-card" data-test="slow_hook">
				<h3><?php esc_html_e( 'Slow Hook Execution', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Executes a slow WordPress hook (0.15 seconds) to test hook tracing.', 'otelpress-agent' ); ?></p>
			</div>

			<div class="opa-test-card" data-test="slow_external">
				<h3><?php esc_html_e( 'Slow HTTP Request', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Makes a slow external HTTP request (1.5 seconds) to test HTTP request tracing.', 'otelpress-agent' ); ?></p>
			</div>

			<div class="opa-test-card" data-test="comprehensive">
				<h3><?php esc_html_e( 'Comprehensive Test Suite', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Runs all low-level instrumentation tests: file I/O, database, serialization.', 'otelpress-agent' ); ?></p>
			</div>
		</div>

		<div class="opa-test-results">
			<h3><?php esc_html_e( 'Test Results', 'otelpress-agent' ); ?></h3>
			<div class="opa-spinner"></div>
			<div class="opa-test-output-content"></div>
		</div>
		<?php
	}
}
