<?php
/**
 * Settings Page
 *
 * Admin interface for viewing OtelPress Agent configuration and installation status.
 * Displays current settings, status checks, and installation instructions.
 *
 * @package OPA\Admin
 * @since 1.0.0
 */

namespace OPA\Admin;

use OPA\Bootstrap;
use OPA\Config;
use OPA\Plugin;

/**
 * Settings Class
 *
 * Manages the plugin settings page in wp-admin.
 */
class Settings {

	/**
	 * Config instance.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * TestSuite instance.
	 *
	 * @var TestSuite
	 */
	private $test_suite;

	/**
	 * Configurator instance.
	 *
	 * @var Configurator
	 */
	private $configurator;

	/**
	 * Constructor.
	 *
	 * @param Config       $config       Configuration instance.
	 * @param TestSuite    $test_suite   Test suite instance.
	 * @param Configurator $configurator Configurator instance.
	 */
	public function __construct( Config $config, TestSuite $test_suite, Configurator $configurator ) {
		$this->config       = $config;
		$this->test_suite   = $test_suite;
		$this->configurator = $configurator;
	}

	/**
	 * Initialize settings page.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', [ $this, 'add_settings_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_styles' ] );
		add_action( 'wp_ajax_opa_retest_status', [ $this, 'ajax_retest_status' ] );
		add_action( 'wp_ajax_opa_enable_debug_mode', [ $this, 'ajax_enable_debug_mode' ] );
		add_action( 'wp_ajax_opa_disable_debug_mode', [ $this, 'ajax_disable_debug_mode' ] );
	}

	/**
	 * Add settings page to admin menu.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'OtelPress Agent', 'otelpress-agent' ),
			__( 'OtelPress Agent', 'otelpress-agent' ),
			'manage_options',
			'otelpress-agent',
			[ $this, 'render_settings_page' ]
		);
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		// Register the trace URL pattern setting.
		register_setting(
			'opa_settings',           // Option group
			'opa_trace_url_pattern',  // Option name
			[
				'type'              => 'string',
				'description'       => __( 'Pattern for generating trace viewer URLs', 'otelpress-agent' ),
				'sanitize_callback' => [ $this, 'sanitize_trace_url_pattern' ],
				'default'           => '',
			]
		);

		// Add settings section to Current Configuration tab.
		add_settings_section(
			'opa_trace_settings',              // ID
			__( 'Trace Viewer Integration', 'otelpress-agent' ), // Title
			[ $this, 'render_trace_section_description' ], // Callback
			'opa_config'                       // Page slug
		);

		// Add settings field for trace URL pattern.
		add_settings_field(
			'opa_trace_url_pattern',           // ID
			__( 'Trace URL Pattern', 'otelpress-agent' ), // Title
			[ $this, 'render_trace_url_field' ], // Callback
			'opa_config',                      // Page slug
			'opa_trace_settings'               // Section ID
		);

		// Register the admin bar indicator setting.
		register_setting(
			'opa_settings',              // Option group
			'opa_admin_bar_indicator',   // Option name
			[
				'type'              => 'boolean',
				'description'       => __( 'Show trace indicator in WordPress admin bar', 'otelpress-agent' ),
				'sanitize_callback' => [ $this, 'sanitize_admin_bar_indicator' ],
				'default'           => false,
			]
		);

		// Add settings field for admin bar indicator.
		add_settings_field(
			'opa_admin_bar_indicator',         // ID
			__( 'Admin Bar Indicator', 'otelpress-agent' ), // Title
			[ $this, 'render_admin_bar_indicator_field' ], // Callback
			'opa_config',                      // Page slug
			'opa_trace_settings'               // Section ID
		);
	}

	/**
	 * Sanitize trace URL pattern input.
	 *
	 * @param string $pattern Input pattern.
	 * @return string Sanitized pattern.
	 */
	public function sanitize_trace_url_pattern( $pattern ) {
		// Allow empty patterns.
		if ( empty( $pattern ) ) {
			return '';
		}

		// Basic sanitization: trim whitespace.
		$pattern = trim( $pattern );

		// Validate URL structure (must contain http/https).
		if ( ! preg_match( '#^https?://#i', $pattern ) ) {
			add_settings_error(
				'opa_trace_url_pattern',
				'invalid_url',
				__( 'Trace URL pattern must start with http:// or https://', 'otelpress-agent' ),
				'error'
			);
			return '';
		}

		// Ensure pattern contains {trace_id} placeholder (case insensitive).
		if ( false === stripos( $pattern, '{trace_id}' ) && false === stripos( $pattern, '{traceid}' ) ) {
			add_settings_error(
				'opa_trace_url_pattern',
				'missing_placeholder',
				__( 'Trace URL pattern must contain {trace_id} placeholder', 'otelpress-agent' ),
				'error'
			);
			return '';
		}

		return $pattern;
	}

	/**
	 * Render trace settings section description.
	 *
	 * @return void
	 */
	public function render_trace_section_description() {
		?>
		<p><?php esc_html_e( 'Configure how trace viewer URLs are generated for linking to your OpenTelemetry backend.', 'otelpress-agent' ); ?></p>
		<?php
	}

	/**
	 * Render trace URL pattern field.
	 *
	 * @return void
	 */
	public function render_trace_url_field() {
		$is_constant   = $this->config->is_trace_url_pattern_constant();
		$current_value = $this->config->get_trace_url_pattern();
		$disabled      = $is_constant ? 'disabled' : '';

		?>
		<input
			type="text"
			name="opa_trace_url_pattern"
			id="opa_trace_url_pattern"
			value="<?php echo esc_attr( $current_value ); ?>"
			class="regular-text code"
			<?php echo esc_attr( $disabled ); ?>
			placeholder="https://your-collector.com/trace/{trace_id}"
		/>

		<?php if ( $is_constant ) : ?>
			<p class="description">
				<span style="color: #d63638;">⚠</span>
				<?php esc_html_e( 'This value is defined in wp-config.php as WP_OTEL_TRACE_URL_PATTERN and cannot be changed here.', 'otelpress-agent' ); ?>
			</p>
		<?php else : ?>
			<p class="description">
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: placeholder examples */
						__( 'Pattern for trace viewer URLs. Use %s as a placeholder for the trace ID.', 'otelpress-agent' ),
						'<code>{trace_id}</code>'
					)
				);
				?>
			</p>
			<p class="description">
				<strong><?php esc_html_e( 'Examples:', 'otelpress-agent' ); ?></strong><br>
				<?php esc_html_e( 'SigNoz:', 'otelpress-agent' ); ?> <code>https://signoz.example.com/trace/{trace_id}</code><br>
				<?php esc_html_e( 'Jaeger:', 'otelpress-agent' ); ?> <code>http://localhost:16686/trace/{trace_id}</code>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Sanitize admin bar indicator input.
	 *
	 * @param mixed $value Input value.
	 * @return bool Sanitized boolean value.
	 */
	public function sanitize_admin_bar_indicator( $value ) {
		return (bool) $value;
	}

	/**
	 * Render admin bar indicator field.
	 *
	 * @return void
	 */
	public function render_admin_bar_indicator_field() {
		$is_constant   = $this->config->is_admin_bar_indicator_constant();
		$current_value = $this->config->get_admin_bar_indicator_enabled();
		$disabled      = $is_constant ? 'disabled' : '';

		?>
		<label>
			<input
				type="checkbox"
				name="opa_admin_bar_indicator"
				id="opa_admin_bar_indicator"
				value="1"
				<?php checked( $current_value, true ); ?>
				<?php echo esc_attr( $disabled ); ?>
			/>
			<?php esc_html_e( 'Show trace information in the WordPress admin bar', 'otelpress-agent' ); ?>
		</label>

		<?php if ( $is_constant ) : ?>
			<p class="description">
				<span style="color: #d63638;">⚠</span>
				<?php esc_html_e( 'This value is defined in wp-config.php as WP_OTEL_SHOW_ADMIN_BAR_INDICATOR and cannot be changed here.', 'otelpress-agent' ); ?>
			</p>
		<?php else : ?>
			<p class="description">
				<?php esc_html_e( 'When enabled, administrators will see a trace indicator in the admin bar with current trace information (Trace ID, Span ID, etc.).', 'otelpress-agent' ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Enqueue admin styles.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_styles( $hook ) {
		if ( 'settings_page_otelpress-agent' !== $hook ) {
			return;
		}

		// Inline styles for settings page.
		$css = '
			.nav-tab-wrapper { border-bottom: none; margin-bottom: 0; }
			.nav-tab { background: #f0f0f1; border: 1px solid #c3c4c7; border-bottom: 1px solid #c3c4c7; }
			.nav-tab-active { background: #fff; border: 1px solid #c3c4c7; border-bottom-color: #fff; }
			.opa-tab-content { background: #fff; padding: 20px; border: 1px solid #c3c4c7; margin-top: -1px; }
			.opa-status-badge { display: inline-block; padding: 4px 10px; border-radius: 3px; font-weight: 600; font-size: 12px; }
			.opa-status-active { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
			.opa-status-partial { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
			.opa-status-inactive { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
			.opa-check-item { padding: 8px 0; border-bottom: 1px solid #ddd; }
			.opa-check-item:last-child { border-bottom: none; }
			.opa-check-icon { margin-right: 8px; font-weight: bold; }
			.opa-check-success { color: #28a745; }
			.opa-check-warning { color: #ffc107; }
			.opa-check-error { color: #dc3545; }
			.opa-check-info { color: #17a2b8; }
			.opa-config-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
			.opa-config-table th { text-align: left; padding: 10px; background: #f7f7f7; font-weight: 600; }
			.opa-config-table td { padding: 10px; border-bottom: 1px solid #ddd; }
			.opa-config-table tr:last-child td { border-bottom: none; }
			.opa-config-key { font-family: monospace; color: #0073aa; }
			.opa-config-value { font-family: monospace; }
			.opa-config-source { font-size: 11px; color: #666; font-style: italic; }
			.opa-code-block { background: #f7f7f7; padding: 15px; border-left: 4px solid #0073aa; margin: 15px 0; overflow-x: auto; }
			.opa-code-block code { font-family: monospace; font-size: 13px; }
			.opa-feature-enabled { color: #28a745; }
			.opa-feature-disabled { color: #999; }
			.opa-hooks-list { max-height: 200px; overflow-y: auto; background: #f9f9f9; padding: 10px; border: 1px solid #ddd; }
			.opa-retest-status { float: right; vertical-align: middle !important; }
			.opa-troubleshooting { background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px 15px; margin-top: 10px; border-radius: 3px; }
			.opa-troubleshooting-info { background: #d1ecf1; border-left: 4px solid #17a2b8; padding: 12px 15px; margin-top: 10px; border-radius: 3px; }
			.opa-troubleshooting-title { display: block; color: #856404; font-size: 13px; margin-bottom: 8px; }
			.opa-troubleshooting-info .opa-troubleshooting-title { color: #0c5460; }
			.opa-troubleshooting-steps { margin: 0; padding-left: 20px; color: #333; font-size: 13px; line-height: 1.6; }
			.opa-troubleshooting-steps li { margin-bottom: 5px; }
			.opa-troubleshooting-steps li:last-child { margin-bottom: 0; }
			.opa-troubleshooting-steps code { background: #f7f7f7; padding: 2px 6px; border-radius: 3px; font-size: 12px; color: #c7254e; }
			.opa-troubleshooting-steps a { color: #0073aa; text-decoration: none; }
			.opa-troubleshooting-steps a:hover { text-decoration: underline; }
			@keyframes opa-spin {
				from { transform: rotate(0deg); }
				to { transform: rotate(360deg); }
			}
			.opa-spin { animation: opa-spin 1s linear infinite; display: inline-block; }
			.opa-settings-form { background: #f9f9f9; padding: 20px; border: 1px solid #ddd; border-radius: 3px; margin-bottom: 30px; }
			.opa-settings-form .form-table th { padding-left: 0; }
			.opa-settings-form input[type="text"].code { font-family: monospace; font-size: 13px; }
			.opa-settings-form input[disabled] { background: #f0f0f0; cursor: not-allowed; }
		';
		wp_add_inline_style( 'common', $css );

		// Inline JavaScript for status retry.
		$js = '
			jQuery(document).ready(function($) {
				$(".opa-retest-status").on("click", function(e) {
					e.preventDefault();
					var $button = $(this);
					var $statusChecks = $(".opa-status-checks");

					// Disable button and show loading
					$button.prop("disabled", true);
					$button.find(".dashicons").addClass("opa-spin");

					// Make AJAX request
					$.ajax({
						url: ajaxurl,
						type: "POST",
						data: {
							action: "opa_retest_status",
							nonce: "' . wp_create_nonce( 'opa_retest_status' ) . '"
						},
						headers: window.WP_OTEL_TRACE_CONTEXT ? {
							"traceparent": window.WP_OTEL_TRACE_CONTEXT
						} : {},
						success: function(response) {
							$button.prop("disabled", false);
							$button.find(".dashicons").removeClass("opa-spin");

							if (response.success) {
								// Reload the page to show updated status
								location.reload();
							}
						},
						error: function() {
							$button.prop("disabled", false);
							$button.find(".dashicons").removeClass("opa-spin");
							alert("' . esc_js( __( 'Failed to retest status', 'otelpress-agent' ) ) . '");
						}
					});
				});

			// Handle Enable Debug Mode button
			$("#opa-enable-debug-mode").on("click", function(e) {
				e.preventDefault();
				var button = $(this);
				var originalText = button.text();
				button.text("' . esc_js( __( 'Enabling...', 'otelpress-agent' ) ) . '").prop("disabled", true);

				$.ajax({
					url: ajaxurl,
					type: "POST",
					data: {
						action: "opa_enable_debug_mode",
						nonce: "' . wp_create_nonce( 'opa_enable_debug_mode' ) . '"
					},
					success: function(response) {
						button.text(originalText).prop("disabled", false);
						if (response.success) {
							// Set cookie in browser (24 hour expiry)
							var expires = new Date();
							expires.setTime(expires.getTime() + (24 * 60 * 60 * 1000));
							document.cookie = "otel_debug_cookie=" + response.data.cookie_value + "; expires=" + expires.toUTCString() + "; path=/; SameSite=Lax";

							// Reload page to show debug mode active
							location.reload();
						} else {
							alert(response.data.message || "' . esc_js( __( 'Failed to enable debug mode', 'otelpress-agent' ) ) . '");
						}
					},
					error: function() {
						button.text(originalText).prop("disabled", false);
						alert("' . esc_js( __( 'Request failed', 'otelpress-agent' ) ) . '");
					}
				});
			});

			// Handle Disable Debug Mode button
			$("#opa-disable-debug-mode").on("click", function(e) {
				e.preventDefault();
				var button = $(this);
				var originalText = button.text();
				button.text("' . esc_js( __( 'Disabling...', 'otelpress-agent' ) ) . '").prop("disabled", true);

				$.ajax({
					url: ajaxurl,
					type: "POST",
					data: {
						action: "opa_disable_debug_mode",
						nonce: "' . wp_create_nonce( 'opa_disable_debug_mode' ) . '"
					},
					success: function(response) {
						button.text(originalText).prop("disabled", false);
						if (response.success) {
							// Delete cookie from browser
							document.cookie = "otel_debug_cookie=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/; SameSite=Lax";

							// Reload page to show debug mode inactive
							location.reload();
						} else {
							alert(response.data.message || "' . esc_js( __( 'Failed to disable debug mode', 'otelpress-agent' ) ) . '");
						}
					},
					error: function() {
						button.text(originalText).prop("disabled", false);
						alert("' . esc_js( __( 'Request failed', 'otelpress-agent' ) ) . '");
					}
				});
			});
		});
		';
		wp_add_inline_script( 'jquery', $js );
	}

	/**
	 * Get installation status.
	 *
	 * @return array Status checks.
	 */
	private function get_installation_status() {
		$bootstrap = Bootstrap::get_instance();
		$endpoint  = $this->config->get_endpoint();

		// Test OTLP endpoint connection.
		$endpoint_status = $this->test_otlp_connection();

		return [
			'bootstrap_loaded'   => [
				'label'   => __( 'Bootstrap Loaded Early', 'otelpress-agent' ),
				'status'  => defined( 'OPA_BOOTSTRAP_LOADED' ),
				'message' => defined( 'OPA_BOOTSTRAP_LOADED' )
					? __( 'Bootstrap loaded from wp-config.php', 'otelpress-agent' )
					: __( 'Bootstrap not loaded early - add to wp-config.php for full functionality', 'otelpress-agent' ),
			],
			'otel_initialized'   => [
				'label'   => __( 'OpenTelemetry Initialized', 'otelpress-agent' ),
				'status'  => $bootstrap->is_active(),
				'message' => $bootstrap->is_active()
					? __( 'OpenTelemetry SDK is active', 'otelpress-agent' )
					: __( 'OpenTelemetry not initialized - check configuration', 'otelpress-agent' ),
			],
			'otlp_endpoint'      => [
				'label'   => __( 'OTLP Endpoint Connection', 'otelpress-agent' ),
				'status'  => $endpoint_status['success'],
				'message' => $endpoint_status['message'],
			],
			'extension_loaded'   => [
				'label'   => __( 'PHP Extension Loaded', 'otelpress-agent' ),
				'status'  => $this->config->is_extension_loaded(),
				'message' => $this->config->is_extension_loaded()
					? __( 'OpenTelemetry PHP extension is loaded', 'otelpress-agent' )
					: __( 'Extension not loaded (optional) - install for low-level instrumentation', 'otelpress-agent' ),
				'warning' => ! $this->config->is_extension_loaded(),
			],
			'composer_installed' => [
				'label'   => __( 'Composer Dependencies', 'otelpress-agent' ),
				'status'  => file_exists( OPA_PLUGIN_DIR . '/vendor-prefixed/autoload.php' ),
				'message' => file_exists( OPA_PLUGIN_DIR . '/vendor-prefixed/autoload.php' )
					? __( 'Composer dependencies are installed', 'otelpress-agent' )
					: __( 'Run composer install in plugin directory', 'otelpress-agent' ),
			],
			'traceparent'        => [
				'label'   => __( 'Distributed Tracing', 'otelpress-agent' ),
				'status'  => ! empty( $_SERVER['HTTP_TRACEPARENT'] ),
				'message' => ! empty( $_SERVER['HTTP_TRACEPARENT'] )
					? sprintf( __( 'Trace context detected: %s', 'otelpress-agent' ), substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_TRACEPARENT'] ) ), 0, 50 ) . '...' )
					: __( 'No incoming trace context detected - distributed tracing not configured', 'otelpress-agent' ),
				'info'    => true, // Informational only, doesn't affect overall status
			],
		];
	}

	/**
	 * Get the active tab.
	 *
	 * @return string Active tab slug.
	 */
	private function get_active_tab() {
		$allowed_tabs = [ 'status', 'config', 'configurator', 'tests', 'docs' ];
		$tab          = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'status';

		return in_array( $tab, $allowed_tabs, true ) ? $tab : 'status';
	}

	/**
	 * Get troubleshooting guidance for a failed check.
	 *
	 * @param string $check_key The key of the failed check.
	 * @return array Array with 'title' and 'steps' keys, or empty array if no guidance available.
	 */
	private function get_troubleshooting_guide( $check_key ) {
		$guides = [
			'otlp_endpoint'      => [
				'title' => __( 'How to fix OTLP Endpoint Connection', 'otelpress-agent' ),
				'steps' => [
					__( 'Verify the OpenTelemetry collector is running (check with <code>docker ps</code> or service status)', 'otelpress-agent' ),
					__( 'Check that the endpoint URL in <code>WP_OTEL_ENDPOINT</code> matches your collector\'s address', 'otelpress-agent' ),
					__( 'Ensure firewall rules allow connection to port 4318 (HTTP) or 4317 (gRPC)', 'otelpress-agent' ),
					__( 'Verify the protocol (http vs https) matches your collector configuration', 'otelpress-agent' ),
					__( 'Test connection manually: <code>curl http://localhost:4318/v1/traces</code>', 'otelpress-agent' ),
				],
			],
			'bootstrap_loaded'   => [
				'title' => __( 'How to enable early bootstrap', 'otelpress-agent' ),
				'steps' => [
					sprintf(
						/* translators: %s: code example */
						__( 'Add the bootstrap code to wp-config.php BEFORE %s', 'otelpress-agent' ),
						'<code>require_once ABSPATH . \'wp-settings.php\';</code>'
					),
					__( 'Verify the file path is correct for your installation', 'otelpress-agent' ),
					__( 'Check file permissions allow PHP to read the bootstrap.php file', 'otelpress-agent' ),
					__( 'See the Installation Instructions below for the exact code to add', 'otelpress-agent' ),
				],
			],
			'otel_initialized'   => [
				'title' => __( 'How to fix OpenTelemetry initialization', 'otelpress-agent' ),
				'steps' => [
					__( 'Check WordPress error logs for initialization errors', 'otelpress-agent' ),
					__( 'Verify Composer dependencies are installed (see Composer Dependencies check)', 'otelpress-agent' ),
					__( 'Ensure <code>WP_OTEL_ENDPOINT</code> is properly configured in wp-config.php', 'otelpress-agent' ),
					__( 'Verify the bootstrap is loaded early (see Bootstrap Loaded Early check)', 'otelpress-agent' ),
					sprintf(
						/* translators: %s: file path */
						__( 'Check that %s exists and is readable', 'otelpress-agent' ),
						'<code>vendor/autoload.php</code>'
					),
				],
			],
			'composer_installed' => [
				'title' => __( 'How to install Composer dependencies', 'otelpress-agent' ),
				'steps' => [
					sprintf(
						/* translators: %s: command */
						__( 'Run %s in the plugin directory', 'otelpress-agent' ),
						'<code>composer install</code>'
					),
					__( 'If Composer is not installed, install it from <a href="https://getcomposer.org/" target="_blank">getcomposer.org</a>', 'otelpress-agent' ),
					sprintf(
						/* translators: %s: directory path */
						__( 'Verify write permissions for the %s directory', 'otelpress-agent' ),
						'<code>vendor/</code>'
					),
					__( 'Check your PHP version meets minimum requirements (PHP 7.4+)', 'otelpress-agent' ),
				],
			],
			'traceparent'        => [
				'title' => __( 'How to enable Distributed Tracing', 'otelpress-agent' ),
				'steps' => [
					__( '<strong>What is Distributed Tracing?</strong> It correlates traces across your infrastructure by propagating trace context via the <code>traceparent</code> HTTP header (W3C standard).', 'otelpress-agent' ),
					__( '<strong>Use Case 1: Reverse Proxy Injection</strong><br>Configure Nginx/Apache to inject trace headers to correlate the full request path:<br><code>proxy_set_header traceparent "00-$trace_id-$span_id-01";</code><br>This links load balancer → web server → PHP → database traces.', 'otelpress-agent' ),
					__( '<strong>Use Case 2: AJAX Call Correlation</strong><br>Enable "Expose Trace Context to JavaScript" feature, then inject trace headers into WordPress AJAX requests:<br><code>jQuery.ajaxSetup({ headers: { "traceparent": window.WP_OTEL_TRACE_CONTEXT } });</code><br>This links page load → AJAX request → backend processing traces.', 'otelpress-agent' ),
					__( '<strong>Test manually:</strong> Send a request with the traceparent header:<br><code>curl -H "traceparent: 00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01" https://yoursite.com/</code>', 'otelpress-agent' ),
					__( 'If you only have WordPress without a reverse proxy or AJAX correlation needs, you can ignore this advisory.', 'otelpress-agent' ),
					__( 'Learn more: <a href="https://www.w3.org/TR/trace-context/" target="_blank">W3C Trace Context Specification</a>', 'otelpress-agent' ),
				],
			],
		];

		return $guides[ $check_key ] ?? [];
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$active_tab = $this->get_active_tab();
		$status     = $this->get_installation_status();

		// For full "ACTIVE" status, require all critical components including OTLP endpoint connection.
		$all_active = $status['bootstrap_loaded']['status']
			&& $status['otel_initialized']['status']
			&& $status['composer_installed']['status']
			&& $status['otlp_endpoint']['status'];

		// Partially active: dependencies installed but other checks failing.
		$partially_active = ! $all_active && $status['composer_installed']['status'];

		// Tab definitions.
		$tabs = [
			'status'       => __( 'Status & Setup', 'otelpress-agent' ),
			'config'       => __( 'Current Configuration', 'otelpress-agent' ),
			'configurator' => __( 'Configurator', 'otelpress-agent' ),
			'tests'        => __( 'Test Suite', 'otelpress-agent' ),
			'docs'         => __( 'Documentation', 'otelpress-agent' ),
		];

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<!-- Tabs Navigation -->
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=otelpress-agent&tab=' . $tab_key ) ); ?>"
						class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<!-- Tab Content -->
			<div class="opa-tab-content">
				<?php if ( 'status' === $active_tab ) : ?>
					<h2>
						<?php esc_html_e( 'Installation Status', 'otelpress-agent' ); ?>
						<button type="button" class="button button-secondary opa-retest-status" title="<?php esc_attr_e( 'Re-run status checks', 'otelpress-agent' ); ?>">
							<span class="dashicons dashicons-update" style="margin-top: 3px;"></span>
							<?php esc_html_e( 'Retest', 'otelpress-agent' ); ?>
						</button>
					</h2>

					<div style="margin-bottom: 20px;">
						<?php if ( $all_active ) : ?>
							<span class="opa-status-badge opa-status-active">
								✓ <?php esc_html_e( 'ACTIVE', 'otelpress-agent' ); ?>
							</span>
							<p><?php esc_html_e( 'OtelPress Agent is fully configured and operational.', 'otelpress-agent' ); ?></p>
						<?php elseif ( $partially_active ) : ?>
							<span class="opa-status-badge opa-status-partial">
								⚠ <?php esc_html_e( 'PARTIALLY ACTIVE', 'otelpress-agent' ); ?>
							</span>
							<p><?php esc_html_e( 'OtelPress Agent is installed but not fully configured. Complete the setup below.', 'otelpress-agent' ); ?></p>
						<?php else : ?>
							<span class="opa-status-badge opa-status-inactive">
								✗ <?php esc_html_e( 'INACTIVE', 'otelpress-agent' ); ?>
							</span>
							<p><?php esc_html_e( 'OtelPress Agent is not active. Follow the installation instructions below.', 'otelpress-agent' ); ?></p>
						<?php endif; ?>
					</div>

					<div class="opa-status-checks">
						<?php foreach ( $status as $check_key => $check ) : ?>
							<div class="opa-check-item">
								<?php
								// Determine check type: info, warning, error, or success
								$is_info    = isset( $check['info'] ) && $check['info'];
								$is_warning = isset( $check['warning'] ) && $check['warning'];
								// Info checks: show blue icon only when NOT detected (status=false), otherwise show green checkmark
								$icon_class  = ( $is_info && ! $check['status'] ) ? 'opa-check-info' : ( $check['status'] ? 'opa-check-success' : ( $is_warning ? 'opa-check-warning' : 'opa-check-error' ) );
								$icon_symbol = ( $is_info && ! $check['status'] ) ? 'ℹ' : ( $check['status'] ? '✓' : ( $is_warning ? '⚠' : '✗' ) );
								?>
								<span class="opa-check-icon <?php echo esc_attr( $icon_class ); ?>">
									<?php echo esc_html( $icon_symbol ); ?>
								</span>
								<strong><?php echo esc_html( $check['label'] ); ?>:</strong>
								<?php echo esc_html( $check['message'] ); ?>

								<?php
								// Show troubleshooting guidance only for failed checks (not warnings)
								$show_guide = ! $check['status'] && ! $is_warning;
								if ( $show_guide ) :
									$guide = $this->get_troubleshooting_guide( $check_key );
									if ( ! empty( $guide ) ) :
										$guide_class = $is_info ? 'opa-troubleshooting-info' : 'opa-troubleshooting';
										?>
										<div class="<?php echo esc_attr( $guide_class ); ?>">
											<strong class="opa-troubleshooting-title">
												<?php echo esc_html( $guide['title'] ); ?>
											</strong>
											<ol class="opa-troubleshooting-steps">
												<?php foreach ( $guide['steps'] as $step ) : ?>
													<li><?php echo wp_kses_post( $step ); ?></li>
												<?php endforeach; ?>
											</ol>
										</div>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<!-- Debug Mode Section -->
					<h2 style="margin-top: 30px;"><?php esc_html_e( 'Debug Mode', 'otelpress-agent' ); ?></h2>

					<?php
					$debug_active = $this->config->is_debug_cookie_active();
					?>

					<div style="background: <?php echo $debug_active ? '#fff3cd' : '#fff'; ?>; border: 1px solid <?php echo $debug_active ? '#ffc107' : '#c3c4c7'; ?>; border-radius: 4px; padding: 20px; margin-bottom: 20px;">
						<?php if ( $debug_active ) : ?>
							<p style="margin: 0 0 15px 0;">
								<span style="color: #ff8c00; font-weight: 600; font-size: 14px;">
									⚠ <?php esc_html_e( 'DEBUG MODE ACTIVE', 'otelpress-agent' ); ?>
								</span>
							</p>
							<p style="margin: 0 0 15px 0;">
								<?php esc_html_e( 'Enhanced tracing is currently enabled on this browser. Configuration is being overridden by debug-cookie settings.', 'otelpress-agent' ); ?>
							</p>
							<p style="margin: 0;">
								<button type="button" id="opa-disable-debug-mode" class="button button-secondary">
									<?php esc_html_e( 'Disable Debug Mode', 'otelpress-agent' ); ?>
								</button>
							</p>
						<?php else : ?>
							<p style="margin: 0 0 15px 0;">
								<?php esc_html_e( 'Debug mode allows you to temporarily enable enhanced tracing on your browser without affecting production configuration. Use this to:', 'otelpress-agent' ); ?>
							</p>
							<ul style="margin: 0 0 15px 20px;">
								<li><?php esc_html_e( 'Test different tracing configurations without modifying wp-config.php', 'otelpress-agent' ); ?></li>
								<li><?php esc_html_e( 'Enable deeper instrumentation for specific debugging sessions', 'otelpress-agent' ); ?></li>
								<li><?php esc_html_e( 'Debug production issues without performance impact on other users', 'otelpress-agent' ); ?></li>
							</ul>
							<p style="margin: 0 0 15px 0; padding: 10px; background: #e7f3ff; border-left: 3px solid #2196F3; border-radius: 3px; font-size: 12px;">
								<strong><?php esc_html_e( 'ℹ️ How it works:', 'otelpress-agent' ); ?></strong>
								<?php esc_html_e( 'Clicking "Enable Debug Mode" will save the current configuration from the Configurator tab as a secure cookie on your browser. This cookie lasts 24 hours and only works with your site\'s unique security key.', 'otelpress-agent' ); ?>
							</p>
							<p style="margin: 0;">
								<button type="button" id="opa-enable-debug-mode" class="button button-primary">
									<?php esc_html_e( 'Enable Debug Mode', 'otelpress-agent' ); ?>
								</button>
							</p>
						<?php endif; ?>
					</div>

					<?php if ( ! $all_active ) : ?>
						<h2 style="margin-top: 30px;"><?php esc_html_e( 'Installation Instructions', 'otelpress-agent' ); ?></h2>

						<h3><?php esc_html_e( 'Step 1: Install Composer Dependencies', 'otelpress-agent' ); ?></h3>
						<div class="opa-code-block">
							<code>cd <?php echo esc_html( OPA_PLUGIN_DIR ); ?><br>
composer install</code>
						</div>

						<h3><?php esc_html_e( 'Step 2: Install OpenTelemetry PHP Extension (Optional)', 'otelpress-agent' ); ?></h3>
						<p><?php esc_html_e( 'The PHP extension is optional but recommended for low-level instrumentation (file I/O, database queries).', 'otelpress-agent' ); ?></p>
						<div class="opa-code-block">
							<code>pecl install opentelemetry<br>
# Add to php.ini: extension=opentelemetry.so<br>
# Then restart PHP-FPM/Apache</code>
						</div>

						<h3><?php esc_html_e( 'Step 3: Add Bootstrap to wp-config.php', 'otelpress-agent' ); ?></h3>
						<p><?php esc_html_e( 'Add this code BEFORE the line "require_once ABSPATH . \'wp-settings.php\';"', 'otelpress-agent' ); ?></p>
						<div class="opa-code-block">
							<code>&lt;?php<br>
// Load OtelPress Agent<br>
if ( file_exists( __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php' ) ) {<br>
&nbsp;&nbsp;&nbsp;&nbsp;require_once __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php';<br>
}</code>
						</div>

						<h3><?php esc_html_e( 'Step 4: Configure Settings', 'otelpress-agent' ); ?></h3>
						<p><?php esc_html_e( 'Add configuration constants to wp-config.php (before the bootstrap code):', 'otelpress-agent' ); ?></p>
						<div class="opa-code-block">
							<code>define( 'WP_OTEL_SERVICE_NAME', 'my-wordpress-site' );<br>
define( 'WP_OTEL_ENDPOINT', 'http://localhost:4318' );<br>
// Optional: Set environment (defaults to WP_ENVIRONMENT_TYPE or 'unknown')<br>
// define( 'WP_OTEL_ENVIRONMENT', 'production' );</code>
						</div>
					<?php endif; ?>

				<?php elseif ( 'config' === $active_tab ) : ?>
					<h2><?php esc_html_e( 'Current Configuration', 'otelpress-agent' ); ?></h2>
					<p><?php esc_html_e( 'Below is the active configuration for OpenTelemetry instrumentation on this WordPress site. These settings are configured via wp-config.php constants.', 'otelpress-agent' ); ?></p>
					<?php $this->render_current_config(); ?>

				<?php elseif ( 'configurator' === $active_tab ) : ?>
					<h2><?php esc_html_e( 'Configuration Generator', 'otelpress-agent' ); ?></h2>
					<p><?php esc_html_e( 'Due to the potential impact these settings can have on your website and the variety of WordPress setups, we do not allow direct configuration changes through this interface. Instead, you can generate wp-config.php snippets to apply settings permanently, or save a debug-cookie configuration for temporary testing.', 'otelpress-agent' ); ?></p>
					<p><?php esc_html_e( 'The saved debug-cookie configuration will be activated when you set the otel-debug cookie through the "Status & Setup" tab or the admin bar menu. This allows you to navigate pages with alternative tracing capabilities enabled on a per-session basis without affecting other users.', 'otelpress-agent' ); ?></p>
					<?php $this->configurator->render_configurator_tab(); ?>

			<?php elseif ( 'tests' === $active_tab ) : ?>
					<h2><?php esc_html_e( 'Test Suite', 'otelpress-agent' ); ?></h2>
					<p><?php esc_html_e( 'Run tests to verify that OpenTelemetry instrumentation is working correctly. Each test will generate a trace with a unique Trace ID that you can use to find the trace in your collector.', 'otelpress-agent' ); ?></p>
					<?php $this->test_suite->render_test_tab(); ?>

			<?php elseif ( 'docs' === $active_tab ) : ?>
					<h2><?php esc_html_e( 'Documentation', 'otelpress-agent' ); ?></h2>
					<ul>
						<li><a href="https://github.com/10up/otelpress-agent" target="_blank"><?php esc_html_e( 'GitHub Repository', 'otelpress-agent' ); ?></a></li>
						<li><a href="https://opentelemetry.io/docs/" target="_blank"><?php esc_html_e( 'OpenTelemetry Documentation', 'otelpress-agent' ); ?></a></li>
						<li><a href="https://signoz.io/docs/" target="_blank"><?php esc_html_e( 'SigNoz Documentation', 'otelpress-agent' ); ?></a></li>
					</ul>

				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render unified current configuration view.
	 *
	 * Combines Core Configuration, Feature Flags, Performance Thresholds, and Hook Tracing
	 * into a single comprehensive configuration view.
	 *
	 * @return void
	 */
	private function render_current_config() {
		// Render Core Configuration section.
		$this->render_core_config();

		// Render Feature Flags section.
		?>
		<h3 style="margin-top: 30px;"><?php esc_html_e( 'Feature Flags', 'otelpress-agent' ); ?></h3>
		<p><?php esc_html_e( 'Control which OpenTelemetry features are active:', 'otelpress-agent' ); ?></p>
		<?php
		$this->render_feature_flags();

		// Render Performance Thresholds section.
		?>
		<h3 style="margin-top: 30px;"><?php esc_html_e( 'Performance Thresholds', 'otelpress-agent' ); ?></h3>
		<p><?php esc_html_e( 'Operations slower than these thresholds will create child spans:', 'otelpress-agent' ); ?></p>
		<?php
		$this->render_thresholds();

		// Render Hook Tracing section.
		?>
		<h3 style="margin-top: 30px;"><?php esc_html_e( 'Hook Tracing Configuration', 'otelpress-agent' ); ?></h3>
		<p><?php esc_html_e( 'Configure how WordPress hooks are traced:', 'otelpress-agent' ); ?></p>
		<?php
		$this->render_hook_config();

		// Render Cron Tracing section.
		?>
		<h3 style="margin-top: 30px;"><?php esc_html_e( 'Cron Tracking Configuration', 'otelpress-agent' ); ?></h3>
		<p><?php esc_html_e( 'Configure how WordPress cron jobs are tracked:', 'otelpress-agent' ); ?></p>
		<?php
		$this->render_cron_config();
	}

	/**
	 * Render core configuration table.
	 *
	 * @return void
	 */
	private function render_core_config() {
		$endpoint     = $this->config->get_endpoint();
		$has_endpoint = ! empty( $endpoint );

		$core_config = [
			[
				'label'         => __( 'Service Name', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SERVICE_NAME',
				'value'         => $this->config->get_service_name(),
				'description'   => __( 'Name of your WordPress service in traces', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SERVICE_NAME' ),
				'default_value' => $this->config->get_default( 'service_name' ),
			],
			[
				'label'         => __( 'Cron Service Name', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_CRON_SERVICE_NAME',
				'value'         => $this->config->get_cron_service_name(),
				'description'   => __( 'Separate service name for cron jobs in traces', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_CRON_SERVICE_NAME' ),
				'default_value' => $this->config->get_default( 'cron_service_name' ),
			],
			[
				'label'         => __( 'OTLP Endpoint', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_ENDPOINT',
				'value'         => $endpoint,
				'description'   => __( 'OpenTelemetry collector endpoint URL (test in Status & Setup tab)', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_ENDPOINT' ),
				'default_value' => $this->config->get_default( 'endpoint' ),
			],
			[
				'label'         => __( 'Environment', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_ENVIRONMENT',
				'value'         => $this->config->get_environment(),
				'description'   => __( 'Deployment environment (falls back to WP_ENVIRONMENT_TYPE)', 'otelpress-agent' ),
				'testable'      => false,
				'is_default'    => ! defined( 'WP_OTEL_ENVIRONMENT' ),
				'default_value' => null, // Environment has no fixed default
			],
			[
				'label'         => __( 'Attribute Prefix', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_ATTRIBUTE_PREFIX',
				'value'         => $this->config->get_attribute_prefix(),
				'description'   => __( 'Prefix for custom span attributes', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_ATTRIBUTE_PREFIX' ),
				'default_value' => $this->config->get_default( 'attribute_prefix' ),
			],
		];

		// Check if settings form should be displayed.
		// Show form if either trace URL pattern or admin bar indicator can be edited.
		$has_editable_settings = ! $this->config->is_trace_url_pattern_constant()
			|| ! $this->config->is_admin_bar_indicator_constant();

		?>
		<?php if ( $has_editable_settings ) : ?>
			<div class="opa-settings-form">
				<form method="post" action="options.php">
					<?php
					settings_fields( 'opa_settings' );
					do_settings_sections( 'opa_config' );
					submit_button( __( 'Save Changes', 'otelpress-agent' ) );
					?>
				</form>
			</div>
		<?php else : ?>
			<?php
			// Still render the settings sections (read-only) even if defined as constant.
			do_settings_sections( 'opa_config' );
			?>
			<hr style="margin: 30px 0;">
		<?php endif; ?>

		<h3><?php esc_html_e( 'Core OpenTelemetry Configuration', 'otelpress-agent' ); ?></h3>
		<p><?php esc_html_e( 'These settings are configured via wp-config.php constants:', 'otelpress-agent' ); ?></p>

		<table class="opa-config-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Setting', 'otelpress-agent' ); ?></th>
					<th><?php esc_html_e( 'Current Value', 'otelpress-agent' ); ?></th>
					<th><?php esc_html_e( 'Configuration Key', 'otelpress-agent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $core_config as $item ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $item['label'] ); ?></strong><br>
							<span class="opa-config-source"><?php echo esc_html( $item['description'] ); ?></span>
						</td>
						<td>
							<span class="opa-config-value">
								<?php echo esc_html( $item['value'] ); ?>
								<?php if ( ! empty( $item['is_default'] ) ) : ?>
									<span class="opa-config-source"> (default)</span>
								<?php elseif ( isset( $item['default_value'] ) && $item['value'] !== $item['default_value'] ) : ?>
									<span class="opa-config-source"> (default: <?php echo esc_html( $item['default_value'] ); ?>)</span>
								<?php endif; ?>
							</span>
						</td>
						<td><code class="opa-config-key"><?php echo esc_html( $item['key'] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render feature flags table.
	 *
	 * @return void
	 */
	private function render_feature_flags() {
		$features = [
			'transaction_naming'        => [
				'label'       => __( 'Transaction Naming', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_TRANSACTION_NAMING',
				'description' => __( 'Rich transaction names for frontend, admin, and REST API requests', 'otelpress-agent' ),
			],
			'template_tracking'         => [
				'label'       => __( 'Template Tracking', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_TEMPLATE_TRACKING',
				'description' => __( 'Track theme and template loading with child spans', 'otelpress-agent' ),
			],
			'content_context'           => [
				'label'       => __( 'Content Context', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_CONTENT_CONTEXT',
				'description' => __( 'Track post types, taxonomies, and search queries', 'otelpress-agent' ),
			],
			'user_context'              => [
				'label'       => __( 'User Context', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_USER_CONTEXT',
				'description' => __( 'Track user authentication and roles', 'otelpress-agent' ),
			],
			'error_tracking'            => [
				'label'       => __( 'Error Tracking', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_ERROR_TRACKING',
				'description' => __( 'Record PHP errors and exceptions in spans', 'otelpress-agent' ),
			],
			'hook_tracing'              => [
				'label'       => __( 'Hook Tracing', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_HOOK_TRACING',
				'description' => __( 'Create spans for slow WordPress hooks', 'otelpress-agent' ),
			],
			'cron_tracking'             => [
				'label'       => __( 'Cron Tracking', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_CRON_TRACKING',
				'description' => __( 'Track cron jobs with separate service name and create spans for slow tasks', 'otelpress-agent' ),
			],
			'low_level_instrumentation' => [
				'label'       => __( 'Low-Level Instrumentation', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_LOW_LEVEL_INSTRUMENTATION',
				'description' => __( 'Trace file I/O, database, remote requests, and serialization (requires PHP extension)', 'otelpress-agent' ),
			],
			'propagate_trace_context'   => [
				'label'       => __( 'Propagate Trace Context', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_PROPAGATE_TRACE_CONTEXT',
				'description' => __( 'Inject W3C traceparent headers into same-site HTTP requests for distributed tracing', 'otelpress-agent' ),
			],
			'log_export'                => [
				'label'       => __( 'Log Export', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_ENABLE_LOG_EXPORT',
				'description' => __( 'Export logs to OTLP collector', 'otelpress-agent' ),
			],
			'capture_backtraces'        => [
				'label'       => __( 'Capture Backtraces', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_CAPTURE_BACKTRACES',
				'description' => __( 'Include backtraces in low-level instrumentation and hook tracing spans', 'otelpress-agent' ),
			],
			'expose_trace_context_js'   => [
				'label'       => __( 'Expose Trace Context to JavaScript', 'otelpress-agent' ),
				'key'         => 'WP_OTEL_EXPOSE_TRACE_CONTEXT_JS',
				'description' => __( 'Expose window.WP_OTEL_TRACE_CONTEXT for AJAX request correlation', 'otelpress-agent' ),
			],
		];

		?>
		<table class="opa-config-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Feature', 'otelpress-agent' ); ?></th>
					<th><?php esc_html_e( 'Status', 'otelpress-agent' ); ?></th>
					<th><?php esc_html_e( 'Configuration Key', 'otelpress-agent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $features as $feature_key => $feature ) : ?>
					<?php
					$enabled       = $this->config->is_enabled( $feature_key );
					$is_default    = ! defined( $feature['key'] );
					$default_value = $this->config->get_feature_default( $feature_key );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $feature['label'] ); ?></strong><br>
							<span class="opa-config-source"><?php echo esc_html( $feature['description'] ); ?></span>
						</td>
						<td>
							<span class="<?php echo $enabled ? 'opa-feature-enabled' : 'opa-feature-disabled'; ?>">
								<?php echo $enabled ? '✓ ' . esc_html__( 'Enabled', 'otelpress-agent' ) : '○ ' . esc_html__( 'Disabled', 'otelpress-agent' ); ?>
								<?php if ( $is_default ) : ?>
									<span class="opa-config-source"> (default)</span>
								<?php elseif ( $enabled !== $default_value ) : ?>
									<span class="opa-config-source"> (default: <?php echo $default_value ? esc_html__( 'Enabled', 'otelpress-agent' ) : esc_html__( 'Disabled', 'otelpress-agent' ); ?>)</span>
								<?php endif; ?>
							</span>
						</td>
						<td><code class="opa-config-key"><?php echo esc_html( $feature['key'] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render thresholds table.
	 *
	 * @return void
	 */
	private function render_thresholds() {
		$thresholds = [
			[
				'label'         => __( 'Slow Query', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_QUERY_THRESHOLD',
				'value'         => $this->config->get( 'slow_query_threshold' ),
				'description'   => __( 'Database queries', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_QUERY_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_query_threshold' ),
			],
			[
				'label'         => __( 'Slow I/O', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_IO_THRESHOLD',
				'value'         => $this->config->get( 'slow_io_threshold' ),
				'description'   => __( 'File read/write operations', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_IO_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_io_threshold' ),
			],
			[
				'label'         => __( 'Slow Remote requests', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_HTTP_THRESHOLD',
				'value'         => $this->config->get( 'slow_http_threshold' ),
				'description'   => __( 'Remote requests (curl, wp_remote_get)', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_HTTP_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_http_threshold' ),
			],
			[
				'label'         => __( 'Slow Directory', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_DIR_THRESHOLD',
				'value'         => $this->config->get( 'slow_dir_threshold' ),
				'description'   => __( 'Directory operations (scandir, glob)', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_DIR_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_dir_threshold' ),
			],
			[
				'label'         => __( 'Slow Serialization', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_SERIALIZATION_THRESHOLD',
				'value'         => $this->config->get( 'slow_serialization_threshold' ),
				'description'   => __( 'Serialize/unserialize, JSON encode/decode', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_SERIALIZATION_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_serialization_threshold' ),
			],
			[
				'label'         => __( 'Slow Hook', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_HOOK_THRESHOLD',
				'value'         => $this->config->get( 'slow_hook_threshold' ),
				'description'   => __( 'WordPress hook execution', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_HOOK_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_hook_threshold' ),
			],
			[
				'label'         => __( 'Slow Cron Task', 'otelpress-agent' ),
				'key'           => 'WP_OTEL_SLOW_CRON_THRESHOLD',
				'value'         => $this->config->get( 'slow_cron_threshold' ),
				'description'   => __( 'Cron job execution', 'otelpress-agent' ),
				'is_default'    => ! defined( 'WP_OTEL_SLOW_CRON_THRESHOLD' ),
				'default_value' => $this->config->get_default( 'slow_cron_threshold' ),
			],
		];

		?>
		<table class="opa-config-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Threshold', 'otelpress-agent' ); ?></th>
					<th><?php esc_html_e( 'Value (milliseconds)', 'otelpress-agent' ); ?></th>
					<th><?php esc_html_e( 'Configuration Key', 'otelpress-agent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $thresholds as $item ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $item['label'] ); ?></strong><br>
							<span class="opa-config-source"><?php echo esc_html( $item['description'] ); ?></span>
						</td>
						<td>
							<span class="opa-config-value">
								<?php echo esc_html( $item['value'] ); ?>ms
								<?php if ( ! empty( $item['is_default'] ) ) : ?>
									<span class="opa-config-source"> (default)</span>
								<?php elseif ( isset( $item['default_value'] ) && $item['value'] != $item['default_value'] ) : ?>
									<span class="opa-config-source"> (default: <?php echo esc_html( $item['default_value'] ); ?>ms)</span>
								<?php endif; ?>
							</span>
						</td>
						<td><code class="opa-config-key"><?php echo esc_html( $item['key'] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Test OTLP endpoint connection.
	 *
	 * @return array Array with 'success' and 'message' keys.
	 */
	private function test_otlp_connection() {
		$endpoint = $this->config->get_endpoint();

		if ( empty( $endpoint ) ) {
			return [
				'success' => false,
				'message' => __( 'Endpoint not configured', 'otelpress-agent' ),
			];
		}

		// Test the connection by making a request to the traces endpoint.
		$test_url = trailingslashit( $endpoint ) . 'v1/traces';
		$headers  = [
			'Content-Type' => 'application/json',
		];

		$response = wp_remote_get(
			$test_url,
			[
				'headers'   => $headers,
				'timeout'   => 3,
				'sslverify' => false, // Allow self-signed certificates for local testing.
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Connection failed: %s', 'otelpress-agent' ),
					$response->get_error_message()
				),
			];
		}

		$response_code = wp_remote_retrieve_response_code( $response );

		// Accept 200, 404, 405 as valid responses (endpoint exists).
		// 405 Method Not Allowed is expected for GET on traces endpoint.
		if ( in_array( $response_code, [ 200, 404, 405 ], true ) ) {
			return [
				'success' => true,
				'message' => sprintf(
					/* translators: %s: endpoint URL */
					__( 'Connected to %s', 'otelpress-agent' ),
					$endpoint
				),
			];
		}

		// Check for authentication errors.
		if ( 401 === $response_code || 403 === $response_code ) {
			return [
				'success' => false,
				'message' => __( 'Authentication failed', 'otelpress-agent' ),
			];
		}

		return [
			'success' => false,
			'message' => sprintf(
				/* translators: %d: HTTP response code */
				__( 'Unexpected response: HTTP %d', 'otelpress-agent' ),
				$response_code
			),
		];
	}

	/**
	 * AJAX handler for retesting status checks.
	 *
	 * @return void
	 */
	public function ajax_retest_status() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_retest_status' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed', 'otelpress-agent' ) ] );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ] );
		}

		// Get fresh status checks.
		$status = $this->get_installation_status();

		wp_send_json_success( [ 'status' => $status ] );
	}

	/**
	 * Render hook tracing configuration.
	 *
	 * @return void
	 */
	private function render_hook_config() {
		$trace_all = $this->config->get( 'trace_all_slow_hooks', false );
		$max_spans = $this->config->get( 'max_hook_spans', 50 );

		$trace_all_default = $this->config->get_default( 'trace_all_slow_hooks' );
		$max_spans_default = $this->config->get_default( 'max_hook_spans' );

		?>
		<table class="opa-config-table">
			<tr>
				<td width="30%"><strong><?php esc_html_e( 'Trace All Slow Hooks', 'otelpress-agent' ); ?></strong><br>
					<span class="opa-config-source"><?php esc_html_e( 'Automatically trace any hook exceeding threshold (suppresses all deprecation errors)', 'otelpress-agent' ); ?></span>
				</td>
				<td>
					<span class="<?php echo $trace_all ? 'opa-feature-enabled' : 'opa-feature-disabled'; ?>">
						<?php echo $trace_all ? '✓ ' . esc_html__( 'Enabled', 'otelpress-agent' ) : '○ ' . esc_html__( 'Disabled', 'otelpress-agent' ); ?>
						<?php if ( ! defined( 'WP_OTEL_TRACE_ALL_SLOW_HOOKS' ) ) : ?>
							<span class="opa-config-source"> (default)</span>
						<?php elseif ( $trace_all !== $trace_all_default ) : ?>
							<span class="opa-config-source"> (default: <?php echo $trace_all_default ? esc_html__( 'Enabled', 'otelpress-agent' ) : esc_html__( 'Disabled', 'otelpress-agent' ); ?>)</span>
						<?php endif; ?>
					</span>
				</td>
				<td><code class="opa-config-key">WP_OTEL_TRACE_ALL_SLOW_HOOKS</code></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Max Hook Spans', 'otelpress-agent' ); ?></strong><br>
					<span class="opa-config-source"><?php esc_html_e( 'Maximum number of hook spans per request', 'otelpress-agent' ); ?></span>
				</td>
				<td>
					<span class="opa-config-value">
						<?php echo esc_html( $max_spans ); ?>
						<?php if ( ! defined( 'WP_OTEL_MAX_HOOK_SPANS' ) ) : ?>
							<span class="opa-config-source"> (default)</span>
						<?php elseif ( $max_spans != $max_spans_default ) : ?>
							<span class="opa-config-source"> (default: <?php echo esc_html( $max_spans_default ); ?>)</span>
						<?php endif; ?>
					</span>
				</td>
				<td><code class="opa-config-key">WP_OTEL_MAX_HOOK_SPANS</code></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render cron tracking configuration table.
	 *
	 * @return void
	 */
	private function render_cron_config() {
		$max_cron_spans         = $this->config->get( 'max_cron_spans', 50 );
		$max_cron_spans_default = $this->config->get_default( 'max_cron_spans' );

		?>
		<table class="opa-config-table">
			<tr>
				<td width="30%"><strong><?php esc_html_e( 'Max Cron Spans', 'otelpress-agent' ); ?></strong><br>
					<span class="opa-config-source"><?php esc_html_e( 'Maximum number of cron task spans per execution', 'otelpress-agent' ); ?></span>
				</td>
				<td>
					<span class="opa-config-value">
						<?php echo esc_html( $max_cron_spans ); ?>
						<?php if ( ! defined( 'WP_OTEL_MAX_CRON_SPANS' ) ) : ?>
							<span class="opa-config-source"> (default)</span>
						<?php elseif ( $max_cron_spans != $max_cron_spans_default ) : ?>
							<span class="opa-config-source"> (default: <?php echo esc_html( $max_cron_spans_default ); ?>)</span>
						<?php endif; ?>
					</span>
				</td>
				<td><code class="opa-config-key">WP_OTEL_MAX_CRON_SPANS</code></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Tracked Execution Methods', 'otelpress-agent' ); ?></strong><br>
					<span class="opa-config-source"><?php esc_html_e( 'Cron jobs are tracked regardless of execution method', 'otelpress-agent' ); ?></span>
				</td>
				<td>
					<span class="opa-config-value">
						<?php esc_html_e( 'wp-cron.php, WP-CLI', 'otelpress-agent' ); ?>
					</span>
				</td>
				<td><span class="opa-config-source"><?php esc_html_e( 'N/A', 'otelpress-agent' ); ?></span></td>
			</tr>
		</table>
		<p class="opa-config-note">
			<strong><?php esc_html_e( 'Note:', 'otelpress-agent' ); ?></strong>
			<?php esc_html_e( 'Cron jobs are traced with a separate service name for better trace isolation. Individual cron tasks that exceed the slow cron threshold will create child spans.', 'otelpress-agent' ); ?>
		</p>
		<?php
	}

	/**
	 * AJAX handler for enabling debug mode.
	 *
	 * Generates cookie data from saved configurator settings.
	 *
	 * @return void
	 */
	public function ajax_enable_debug_mode() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_enable_debug_mode' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed', 'otelpress-agent' ) ] );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ] );
		}

		// Get saved configurator settings.
		$saved = get_option( 'opa_configurator_settings', '' );

		if ( empty( $saved ) ) {
			wp_send_json_error( [ 'message' => __( 'No saved debug-cookie configuration found. Please save a configuration in the Configurator tab first.', 'otelpress-agent' ) ] );
		}

		$config = json_decode( $saved, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $config ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to parse saved configuration', 'otelpress-agent' ) ] );
		}

		// Create cookie data.
		$cookie_data = [
			'version'   => 1,
			'app_key'   => $this->config->get_debug_app_key(),
			'timestamp' => time(),
			'config'    => $config,
		];

		// Encode as base64 JSON.
		$cookie_value = base64_encode( wp_json_encode( $cookie_data ) );

		wp_send_json_success(
			[
				'cookie_value' => $cookie_value,
				'message'      => __( 'Debug mode enabled successfully', 'otelpress-agent' ),
			]
		);
	}

	/**
	 * AJAX handler for disabling debug mode.
	 *
	 * @return void
	 */
	public function ajax_disable_debug_mode() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_disable_debug_mode' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed', 'otelpress-agent' ) ] );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ] );
		}

		// Return success - JavaScript will delete the cookie.
		wp_send_json_success(
			[
				'message' => __( 'Debug mode disabled successfully', 'otelpress-agent' ),
			]
		);
	}
}
