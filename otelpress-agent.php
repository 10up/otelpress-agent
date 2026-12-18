<?php
/**
 * Plugin Name:       OtelPress Agent
 * Plugin URI:        https://github.com/10up/otelpress-agent
 * Description:       OpenTelemetry instrumentation agent for WordPress. Works with any OTLP-compatible collector (SigNoz, Jaeger, Tempo, etc.). Tracks requests, templates, errors, and performance metrics.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Tested up to:      7.2
 * Author:            10up
 * Author URI:        https://10up.com
 * License:           GPL-2.0-or-later
 * License URI:       https://spdx.org/licenses/GPL-2.0-or-later.html
 * Text Domain:       otelpress-agent
 *
 * @package OPA
 */

namespace OPA;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
if ( ! defined( 'OPA_VERSION' ) ) {
	define( 'OPA_VERSION', '1.0.2' );
}
define( 'OPA_PLUGIN_DIR', __DIR__ );
define( 'OPA_PLUGIN_FILE', __FILE__ );

// Load Composer autoloader.
if ( file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';

	// Load global helper functions.
	require_once __DIR__ . '/includes/global-functions.php';
} else {
	// Show admin notice if composer dependencies are missing.
	add_action(
		'admin_notices',
		function () {
			?>
			<div class="notice notice-error">
				<p>
					<strong>OtelPress Agent:</strong> Composer dependencies are missing.
					Please run <code>composer install</code> in the plugin directory:
					<code><?php echo esc_html( __DIR__ ); ?></code>
				</p>
			</div>
			<?php
		}
	);
	return;
}

/**
 * Main Plugin Class
 *
 * Singleton pattern for managing the plugin lifecycle and service initialization.
 */
class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private static $instance = null;

	/**
	 * Configuration manager.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Bootstrap instance for OpenTelemetry initialization.
	 *
	 * @var Bootstrap
	 */
	private $bootstrap;

	/**
	 * Span manager instance.
	 *
	 * @var Services\SpanManager
	 */
	private $span_manager;

	/**
	 * Logging service instance.
	 *
	 * @var Services\LoggingService|null
	 */
	private $logging_service = null;

	/**
	 * Whether the plugin has been initialized.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * Private to enforce singleton pattern.
	 */
	private function __construct() {
		// Initialize configuration.
		$this->config = new Config();

		// Get the existing Bootstrap instance (initialized from wp-config.php).
		$this->bootstrap = Bootstrap::get_instance( $this->config );

		// Hook into WordPress lifecycle.
		add_action( 'plugins_loaded', array( $this, 'initialize' ), 1 );

		// Early flush - run AFTER Action Scheduler (priority 100) but before final PHP shutdown.
		// Priority 999 ensures async requests are dispatched before span export.
		add_action( 'shutdown', array( $this, 'early_flush' ), 999 );

		// Note: Final shutdown is handled by register_shutdown_function() in Bootstrap
		// for more reliable execution at the PHP level.
	}

	/**
	 * Initialize plugin services.
	 *
	 * This runs after WordPress core is loaded but before most plugins.
	 *
	 * @return void
	 */
	public function initialize() {
		if ( $this->initialized ) {
			return;
		}

		// Check if OpenTelemetry is active.
		if ( ! $this->bootstrap->is_active() ) {
			return;
		}

		// Initialize span manager.
		$this->span_manager = new Services\SpanManager();

		// Initialize logging service if enabled.
		if ( $this->config->is_log_export_enabled() ) {
			$this->logging_service = new Services\LoggingService( $this->span_manager, $this->config );
		}

		// Initialize public API.
		PublicAPI::init( $this->span_manager, $this->logging_service );

		// Initialize admin settings page.
		if ( is_admin() ) {
			// Initialize test suite first.
			$test_suite = new Admin\TestSuite( $this->config );
			$test_suite->init();

			// Initialize configurator.
			$configurator = new Admin\Configurator( $this->config );
			$configurator->init();

			// Initialize settings page with test suite and configurator.
			$settings = new Admin\Settings( $this->config, $test_suite, $configurator );
			$settings->init();
		}

		// Initialize admin bar service (shows on both frontend and admin).
		new Services\AdminBarService( $this->config );

		// Initialize services based on configuration.
		$this->initialize_services();

		// Register trace context exposure to JavaScript if enabled.
		if ( $this->config->is_enabled( 'expose_trace_context_js' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this->bootstrap, 'expose_trace_context_to_js' ) );
			add_action( 'admin_enqueue_scripts', array( $this->bootstrap, 'expose_trace_context_to_js' ) );
		}

		// Register HTTP trace context propagation for distributed tracing.
		// This must be registered after WordPress is loaded (add_filter is available).
		if ( $this->config->is_enabled( 'propagate_trace_context' ) ) {
			add_filter( 'http_request_args', array( $this->bootstrap, 'inject_trace_context' ), 10, 2 );
		}

		$this->initialized = true;

		/**
		 * Fires after plugin initialization is complete.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'otelpress_agent_initialized', $this );
	}

	/**
	 * Initialize instrumentation services.
	 *
	 * Services are initialized based on configuration settings.
	 *
	 * @return void
	 */
	private function initialize_services() {
		// Core services (always enabled).
		new Services\RequestClassificationService( $this->span_manager, $this->config );

		// Transaction naming (enabled by default).
		if ( $this->config->is_enabled( 'transaction_naming' ) ) {
			new Services\TransactionNamingService( $this->span_manager, $this->config );
		}

		// Template tracking (enabled by default).
		if ( $this->config->is_enabled( 'template_tracking' ) ) {
			new Services\TemplateContextService( $this->span_manager, $this->config );
		}

		// Content context (enabled by default).
		if ( $this->config->is_enabled( 'content_context' ) ) {
			new Services\ContentContextService( $this->span_manager, $this->config );
		}

		// User context tracking (enabled by default).
		if ( $this->config->is_enabled( 'user_context' ) ) {
			new Services\UserContextService( $this->span_manager, $this->config );
		}

		// Error recording (enabled by default).
		if ( $this->config->is_enabled( 'error_tracking' ) ) {
			new Services\ErrorRecordingService( $this->span_manager, $this->config );
		}

		// Hook performance tracking via direct callback wrapping.
		// Note: LowLevelInstrumentation's call_user_func_array hooks don't work
		// because the OpenTelemetry extension cannot intercept that function.
		// This HookPerformanceService approach is the only working method for WordPress hooks.
		if ( $this->config->is_enabled( 'hook_tracing' ) ) {
			new Services\HookPerformanceService( $this->span_manager, $this->config );
		}

		// Cron performance tracking - track slow cron tasks.
		if ( $this->config->is_enabled( 'cron_tracking' ) ) {
			new Services\CronPerformanceService( $this->span_manager, $this->config );
		}

		// Low-level instrumentation (enabled by default, but backtrace disabled).
		// Only register if early instrumentation wasn't already registered from wp-config.php.
		if ( $this->config->is_enabled( 'low_level_instrumentation' ) ) {
			// Skip when early instrumentation was already registered from wp-config.php.
			if ( ! $this->bootstrap->has_early_instrumentation() ) {
				// Fallback: register late instrumentation (for users not using bootstrap in wp-config.php).
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'OPA: Registering late low-level instrumentation hooks (fallback mode)' );
				}
				\OPA\LowLevelInstrumentation::register_hooks( $this->config );
			}
		} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'OPA: Low-level instrumentation is DISABLED' );
		}
	}

	/**
	 * Early flush handler.
	 *
	 * Forces immediate export of all spans before WordPress completes response.
	 * This ensures root spans are exported even for short-lived requests.
	 *
	 * Note: Final shutdown is handled by register_shutdown_function() in Bootstrap,
	 * which is more reliable than WordPress hooks.
	 *
	 * @return void
	 */
	public function early_flush() {
		if ( $this->bootstrap ) {
			$this->bootstrap->early_flush();
		}
	}

	/**
	 * Get configuration instance.
	 *
	 * @return Config
	 */
	public function get_config() {
		return $this->config;
	}

	/**
	 * Get span manager instance.
	 *
	 * @return Services\SpanManager|null
	 */
	public function get_span_manager() {
		return $this->span_manager;
	}

	/**
	 * Check if plugin is initialized.
	 *
	 * @return bool
	 */
	public function is_initialized() {
		return $this->initialized;
	}
}

// Initialize the plugin.
Plugin::get_instance();
