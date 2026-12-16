<?php
/**
 * Admin Bar Trace Indicator Service
 *
 * Adds a trace indicator to the WordPress admin bar showing current
 * trace information with clickable trace URL when configured.
 *
 * @package OPA\Services
 */

namespace OPA\Services;

use OPA\Bootstrap;
use OPA\Config;

/**
 * AdminBarService Class
 *
 * Manages admin bar trace indicator display.
 */
class AdminBarService {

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

		// Show admin notice when debug mode is active.
		add_action( 'admin_notices', array( $this, 'show_debug_mode_notice' ) );

		// Only hook if feature is enabled.
		if ( ! $this->config->get_admin_bar_indicator_enabled() ) {
			return;
		}

		// Hook into admin bar.
		add_action( 'admin_bar_menu', array( $this, 'add_trace_indicator' ), 999 );

		// Enqueue styles for the indicator.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );

		// Enqueue JavaScript for debug mode toggle.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// AJAX handlers for debug mode toggle.
		add_action( 'wp_ajax_opa_toggle_debug_mode', array( $this, 'ajax_toggle_debug_mode' ) );
	}

	/**
	 * Add trace indicator to admin bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	public function add_trace_indicator( $wp_admin_bar ) {
		// Only show to users who can manage options (admins).
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Get trace information.
		$trace_info = $this->get_trace_info();

		if ( empty( $trace_info ) ) {
			return;
		}

		// Check if debug mode is active and if there are slow operations.
		$debug_active = $this->config->is_debug_cookie_active();
		$has_slow_ops = $this->has_slow_operations();

		// Icon class priority: slow operations (red) > debug mode (yellow) > normal (blue).
		$icon_class = '';
		if ( $has_slow_ops ) {
			$icon_class = 'opa-has-slow-operations';
		} elseif ( $debug_active ) {
			$icon_class = 'opa-debug-active';
		}

		// Add parent node with icon.
		$wp_admin_bar->add_node(
			array(
				'id'    => 'opa-trace-indicator',
				'title' => '<span class="ab-icon dashicons dashicons-performance ' . $icon_class . '"></span><span class="ab-label">Otel</span>',
				'href'  => $trace_info['trace_url'] ?? false,
				'meta'  => array(
					'title'  => __( 'OpenTelemetry Trace Information', 'otelpress-agent' ),
					'target' => $trace_info['trace_url'] ? '_blank' : '',
				),
			)
		);

		// Add child nodes for trace details.
		$wp_admin_bar->add_node(
			array(
				'parent' => 'opa-trace-indicator',
				'id'     => 'opa-trace-id',
				'title'  => esc_html__( 'Trace ID:', 'otelpress-agent' ) . ' ' . esc_html( $trace_info['trace_id'] ),
				'href'   => $trace_info['trace_url'] ?? false,
				'meta'   => array(
					'target' => $trace_info['trace_url'] ? '_blank' : '',
					'title'  => __( 'Click to view trace in collector', 'otelpress-agent' ),
				),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'parent' => 'opa-trace-indicator',
				'id'     => 'opa-span-id',
				'title'  => esc_html__( 'Span ID:', 'otelpress-agent' ) . ' ' . esc_html( $trace_info['span_id'] ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'parent' => 'opa-trace-indicator',
				'id'     => 'opa-service-name',
				'title'  => esc_html__( 'Service:', 'otelpress-agent' ) . ' ' . esc_html( $trace_info['service_name'] ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'parent' => 'opa-trace-indicator',
				'id'     => 'opa-environment',
				'title'  => esc_html__( 'Environment:', 'otelpress-agent' ) . ' ' . esc_html( $trace_info['environment'] ),
			)
		);

		// Add link to settings if trace URL not configured.
		if ( empty( $trace_info['trace_url'] ) ) {
			$wp_admin_bar->add_node(
				array(
					'parent' => 'opa-trace-indicator',
					'id'     => 'opa-configure-url',
					'title'  => esc_html__( 'Configure Trace URL Pattern', 'otelpress-agent' ),
					'href'   => admin_url( 'options-general.php?page=otelpress-agent&tab=config' ),
				)
			);
		}

		// Add debug mode toggle.
		if ( $debug_active ) {
			$wp_admin_bar->add_node(
				array(
					'parent' => 'opa-trace-indicator',
					'id'     => 'opa-debug-toggle-disable',
					'title'  => '<span style="color: #ff8c00;">⚠</span> ' . esc_html__( 'Disable Debug Mode', 'otelpress-agent' ),
					'href'   => '#',
					'meta'   => array(
						'class'   => 'opa-debug-toggle',
						'onclick' => 'return false;',
					),
				)
			);
		} else {
			$wp_admin_bar->add_node(
				array(
					'parent' => 'opa-trace-indicator',
					'id'     => 'opa-debug-toggle-enable',
					'title'  => esc_html__( 'Enable Debug Mode', 'otelpress-agent' ),
					'href'   => '#',
					'meta'   => array(
						'class'   => 'opa-debug-toggle',
						'onclick' => 'return false;',
					),
				)
			);
		}

		// Add performance statistics submenu.
		$perf_stats = $this->get_performance_stats();

		if ( ! empty( $perf_stats ) ) {
			// Add section header.
			$wp_admin_bar->add_node(
				array(
					'parent' => 'opa-trace-indicator',
					'id'     => 'opa-stats-header',
					'title'  => esc_html__( 'Preliminary Stats', 'otelpress-agent' ),
				)
			);

			// Category labels for display.
			$category_labels = array(
				'db'            => __( 'DB Queries', 'otelpress-agent' ),
				'hooks'         => __( 'Hooks', 'otelpress-agent' ),
				'http'          => __( 'HTTP Requests', 'otelpress-agent' ),
				'io'            => __( 'File I/O', 'otelpress-agent' ),
				'dir'           => __( 'Directory Ops', 'otelpress-agent' ),
				'serialization' => __( 'Serialization', 'otelpress-agent' ),
				'exec'          => __( 'Process Exec', 'otelpress-agent' ),
			);

			// Add stats for each category.
			foreach ( $perf_stats as $category => $data ) {
				$label          = $category_labels[ $category ] ?? ucfirst( $category );
				$slow_indicator = $data['slow'] > 0 ? ' <span style="color: #dc3545;">⚠</span>' : '';
				$title          = sprintf(
					'%s: %d total (%d slow)%s',
					$label,
					$data['total'],
					$data['slow'],
					$slow_indicator
				);

				$wp_admin_bar->add_node(
					array(
						'parent' => 'opa-trace-indicator',
						'id'     => 'opa-stat-' . $category,
						'title'  => $title,
					)
				);
			}
		}
	}

	/**
	 * Get trace information from current span.
	 *
	 * @return array|null Trace info array or null if not available.
	 */
	private function get_trace_info() {
		$bootstrap = Bootstrap::get_instance();

		if ( ! $bootstrap->is_active() ) {
			return null;
		}

		$root_span = $bootstrap->get_root_span();

		if ( ! $root_span ) {
			return null;
		}

		try {
			$span_context = $root_span->getContext();
			$trace_id     = $span_context->getTraceId();
			$span_id      = $span_context->getSpanId();

			// Get trace URL if pattern is configured.
			$trace_url = $this->config->get_trace_url( $trace_id );

			return array(
				'trace_id'     => $trace_id,
				'span_id'      => $span_id,
				'service_name' => $this->config->get_service_name(),
				'environment'  => $this->config->get_environment(),
				'trace_url'    => $trace_url,
			);

		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Get performance statistics from all tracking sources.
	 *
	 * @return array Performance statistics with total and slow counts.
	 */
	private function get_performance_stats() {
		$stats  = array();
		$prefix = $this->config->get_attribute_prefix();

		// Get low-level instrumentation stats.
		$ll_stats = \OPA\LowLevelInstrumentation::get_stats();

		// Extract stats by category.
		$categories = array( 'db', 'http', 'io', 'dir', 'serialization', 'exec' );
		foreach ( $categories as $category ) {
			$total_key = $prefix . $category . '.total_count';
			$slow_key  = $prefix . $category . '.slow_count';

			if ( isset( $ll_stats[ $total_key ] ) && $ll_stats[ $total_key ] > 0 ) {
				$stats[ $category ] = array(
					'total' => $ll_stats[ $total_key ] ?? 0,
					'slow'  => $ll_stats[ $slow_key ] ?? 0,
				);
			}
		}

		// Get hook stats from globals.
		$hook_stats = $GLOBALS['_otel_stats'] ?? array();
		$hook_total = 0;
		$hook_slow  = 0;

		foreach ( $hook_stats as $category => $data ) {
			if ( strpos( $category, 'hook.' ) === 0 ) {
				$hook_total += $data['total_count'] ?? 0;
				$hook_slow  += $data['slow_count'] ?? 0;
			}
		}

		if ( $hook_total > 0 ) {
			$stats['hooks'] = array(
				'total' => $hook_total,
				'slow'  => $hook_slow,
			);
		}

		return $stats;
	}

	/**
	 * Check if there are any slow operations.
	 *
	 * @return bool True if any slow operations detected.
	 */
	private function has_slow_operations() {
		$stats = $this->get_performance_stats();

		foreach ( $stats as $category => $data ) {
			if ( isset( $data['slow'] ) && $data['slow'] > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue styles for admin bar indicator.
	 *
	 * @return void
	 */
	public function enqueue_styles() {
		// Only enqueue if admin bar is showing.
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		// Only show to users who can manage options.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Inline CSS for the trace indicator - minimal overrides to core styles.
		$css = '
			#wp-admin-bar-opa-trace-indicator .ab-icon {
				color: #72aee6;
				font-size: 20px;
			}
			#wp-admin-bar-opa-trace-indicator .ab-icon.opa-debug-active,
			#wp-admin-bar-opa-trace-indicator .ab-icon.opa-debug-active:before {
				color: #ffc107 !important;
			}
			#wp-admin-bar-opa-trace-indicator .ab-icon.opa-has-slow-operations,
			#wp-admin-bar-opa-trace-indicator .ab-icon.opa-has-slow-operations:before {
				color: #dc3545 !important;
			}
			#wp-admin-bar-opa-trace-indicator .ab-submenu {
				min-width: 200px;
			}
			#wp-admin-bar-opa-separator {
				pointer-events: none;
			}
			#wp-admin-bar-opa-separator hr {
				margin: 5px 0;
				border: 0;
				border-top: 1px solid #464b50;
			}
			#wp-admin-bar-opa-stats-header {
				border-top: 1px solid #464b50;
				padding-top: 5px;
				margin-top: 5px;
			}
		';

		wp_add_inline_style( 'admin-bar', $css );
	}

	/**
	 * Enqueue scripts for admin bar indicator.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		// Only enqueue if admin bar is showing.
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		// Only show to users who can manage options.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Ensure jQuery is enqueued (required for frontend, always available in admin).
		wp_enqueue_script( 'jquery' );

		// Inline JavaScript for debug mode toggle.
		// Note: ajaxurl is defined by WordPress in admin, but not on frontend.
		$js = "
			var ajaxurl = '" . esc_js( admin_url( 'admin-ajax.php' ) ) . "';

			jQuery(document).ready(function($) {
				// Handle debug mode toggle click (both enable and disable)
				$('#wp-admin-bar-opa-debug-toggle-enable a, #wp-admin-bar-opa-debug-toggle-disable a').on('click', function(e) {
					e.preventDefault();
					e.stopPropagation();

					// Determine action from parent ID
					var parentId = $(this).closest('li').attr('id');
					var mode = parentId.includes('enable') ? 'enable' : 'disable';
					var link = $(this);
					var originalHtml = link.html();

					// Show loading state
					link.html('" . esc_js( __( 'Processing...', 'otelpress-agent' ) ) . "');

					if (mode === 'enable') {
						// Enable debug mode
						$.ajax({
							url: ajaxurl,
							type: 'POST',
							data: {
								action: 'opa_toggle_debug_mode',
								mode: 'enable',
								nonce: '" . wp_create_nonce( 'opa_toggle_debug_mode' ) . "'
							},
							success: function(response) {
								if (response.success) {
									// Set cookie
									var expires = new Date();
									expires.setTime(expires.getTime() + (24 * 60 * 60 * 1000));
									document.cookie = 'otel_debug_cookie=' + response.data.cookie_value + '; expires=' + expires.toUTCString() + '; path=/; SameSite=Lax';

									// Reload page
									location.reload();
								} else {
									alert(response.data.message || '" . esc_js( __( 'Failed to enable debug mode', 'otelpress-agent' ) ) . "');
									link.html(originalHtml);
								}
							},
							error: function() {
								alert('" . esc_js( __( 'Request failed', 'otelpress-agent' ) ) . "');
								link.html(originalHtml);
							}
						});
					} else {
						// Disable debug mode
						$.ajax({
							url: ajaxurl,
							type: 'POST',
							data: {
								action: 'opa_toggle_debug_mode',
								mode: 'disable',
								nonce: '" . wp_create_nonce( 'opa_toggle_debug_mode' ) . "'
							},
							success: function(response) {
								if (response.success) {
									// Delete cookie
									document.cookie = 'otel_debug_cookie=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/; SameSite=Lax';

									// Reload page
									location.reload();
								} else {
									alert(response.data.message || '" . esc_js( __( 'Failed to disable debug mode', 'otelpress-agent' ) ) . "');
									link.html(originalHtml);
								}
							},
							error: function() {
								alert('" . esc_js( __( 'Request failed', 'otelpress-agent' ) ) . "');
								link.html(originalHtml);
							}
						});
					}
				});
			});
		";

		wp_add_inline_script( 'jquery', $js );
	}

	/**
	 * AJAX handler for toggling debug mode.
	 *
	 * @return void
	 */
	public function ajax_toggle_debug_mode() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_toggle_debug_mode' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed', 'otelpress-agent' ) ] );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ] );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : '';

		if ( 'enable' === $mode ) {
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
		} elseif ( 'disable' === $mode ) {
			wp_send_json_success(
				[
					'message' => __( 'Debug mode disabled successfully', 'otelpress-agent' ),
				]
			);
		} else {
			wp_send_json_error( [ 'message' => __( 'Invalid mode', 'otelpress-agent' ) ] );
		}
	}

	/**
	 * Show admin notice when debug mode is active.
	 *
	 * @return void
	 */
	public function show_debug_mode_notice() {
		// Only show to administrators.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only show on OtelPress Agent admin pages.
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		if ( 'otelpress-agent' !== $page ) {
			return;
		}

		// Only show if debug mode is active.
		if ( ! $this->config->is_debug_cookie_active() ) {
			return;
		}

		?>
		<div class="notice notice-warning is-dismissible">
			<p>
				<strong><?php esc_html_e( 'OtelPress Agent Debug Mode Active', 'otelpress-agent' ); ?></strong>
				<?php esc_html_e( 'Enhanced tracing is enabled for your browser session. Configuration is being overridden by debug-cookie settings.', 'otelpress-agent' ); ?>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=otelpress-agent&tab=status' ) ); ?>"><?php esc_html_e( 'Manage debug mode', 'otelpress-agent' ); ?></a>
			</p>
		</div>
		<?php
	}
}
