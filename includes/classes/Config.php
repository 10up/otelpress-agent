<?php
/**
 * Configuration Management
 *
 * Centralizes all configuration options with safe defaults and
 * support for both constants and environment variables.
 *
 * @package OPA
 */

namespace OPA;

/**
 * Config Class
 *
 * Manages plugin configuration with support for WordPress constants,
 * environment variables, and safe defaults.
 */
class Config {

	/**
	 * Format version of the debug cookie.
	 *
	 * @var int
	 */
	const DEBUG_COOKIE_VERSION = 2;

	/**
	 * How long a debug cookie is accepted, in seconds.
	 *
	 * @var int
	 */
	const DEBUG_COOKIE_LIFETIME = 86400;


	/**
	 * Feature flags cache.
	 *
	 * @var array
	 */
	private $features = array();

	/**
	 * Configuration values cache.
	 *
	 * @var array
	 */
	private $config = array();

	/**
	 * Default configuration values.
	 * Single source of truth for all defaults.
	 *
	 * @var array
	 */
	private static $defaults = array(
		// Core OpenTelemetry settings.
		'service_name'                 => 'wordpress-site',
		'cron_service_name'            => 'wordpress-cron',
		'endpoint'                     => 'http://localhost:4318',
		'attribute_prefix'             => 'opa.',
		// Thresholds (in milliseconds).
		'slow_query_threshold'         => 200,
		'slow_io_threshold'            => 100,
		'slow_http_threshold'          => 1000,
		'slow_dir_threshold'           => 200,
		'slow_serialization_threshold' => 200,
		'slow_exec_threshold'          => 500,
		'slow_hook_threshold'          => 100,
		'slow_cron_threshold'          => 1000,
		// Hook tracing configuration.
		// Note: When trace_all_slow_hooks is enabled, all deprecation error triggers are suppressed
		// (functions, hooks, arguments, files) to prevent E_USER_DEPRECATED errors from cluttering logs.
		'trace_all_slow_hooks'         => true,
		'max_hook_spans'               => 10,
		// Cron tracing configuration.
		'max_cron_spans'               => 50,
	);

	/**
	 * Default feature flag values.
	 * Single source of truth for all feature defaults.
	 *
	 * @var array
	 */
	private static $feature_defaults = array(
		// Enabled by default - essential for performance observability.
		'transaction_naming'        => true,
		'error_tracking'            => true,
		'hook_tracing'              => false,
		'cron_tracking'             => true,
		'low_level_instrumentation' => true,
		'obfuscate_queries'         => true,
		'propagate_trace_context'   => true,
		// Disabled by default - not critical for performance tracking.
		'template_tracking'         => false,
		'content_context'           => false,
		'user_context'              => false,
		'log_export'                => false,
		'capture_backtraces'        => false,
		'detailed_stats'            => false,
		'expose_trace_context_js'   => false,
		'show_admin_bar_indicator'  => false,
		// PII tracking (disabled by default).
		'track_username'            => false,
		'track_post_title'          => false,
		'track_author_name'         => false,
	);

	/**
	 * Constructor.
	 *
	 * Initializes configuration with defaults.
	 */
	public function __construct() {
		$this->initialize_defaults();
	}

	/**
	 * Initialize default configuration.
	 *
	 * Sets safe, performance-friendly defaults.
	 *
	 * @return void
	 */
	private function initialize_defaults() {
		// Core OpenTelemetry settings.
		$this->config['service_name']      = $this->get_constant( 'WP_OTEL_SERVICE_NAME', self::$defaults['service_name'] );
		$this->config['cron_service_name'] = $this->get_constant( 'WP_OTEL_CRON_SERVICE_NAME', self::$defaults['cron_service_name'] );
		$this->config['endpoint']          = $this->get_constant( 'WP_OTEL_ENDPOINT', self::$defaults['endpoint'] );
		$this->config['environment']       = $this->extract_environment();
		$this->config['attribute_prefix']  = $this->get_constant( 'WP_OTEL_ATTRIBUTE_PREFIX', self::$defaults['attribute_prefix'] );

		// Feature flags - minimal overhead for performance observability.
		// Essential features for identifying slow pages/queries/functions.
		$this->features['transaction_naming']        = $this->get_constant( 'WP_OTEL_ENABLE_TRANSACTION_NAMING', self::$feature_defaults['transaction_naming'] );
		$this->features['error_tracking']            = $this->get_constant( 'WP_OTEL_ENABLE_ERROR_TRACKING', self::$feature_defaults['error_tracking'] );
		$this->features['hook_tracing']              = $this->get_constant( 'WP_OTEL_ENABLE_HOOK_TRACING', self::$feature_defaults['hook_tracing'] );
		$this->features['cron_tracking']             = $this->get_constant( 'WP_OTEL_ENABLE_CRON_TRACKING', self::$feature_defaults['cron_tracking'] );
		$this->features['low_level_instrumentation'] = $this->get_constant( 'WP_OTEL_ENABLE_LOW_LEVEL_INSTRUMENTATION', self::$feature_defaults['low_level_instrumentation'] );
		$this->features['obfuscate_queries']         = $this->get_constant( 'WP_OTEL_OBFUSCATE_QUERIES', self::$feature_defaults['obfuscate_queries'] );
		$this->features['propagate_trace_context']   = $this->get_constant( 'WP_OTEL_PROPAGATE_TRACE_CONTEXT', self::$feature_defaults['propagate_trace_context'] );

		// Disabled by default - not critical for performance tracking.
		$this->features['template_tracking']        = $this->get_constant( 'WP_OTEL_ENABLE_TEMPLATE_TRACKING', self::$feature_defaults['template_tracking'] );
		$this->features['content_context']          = $this->get_constant( 'WP_OTEL_ENABLE_CONTENT_CONTEXT', self::$feature_defaults['content_context'] );
		$this->features['user_context']             = $this->get_constant( 'WP_OTEL_ENABLE_USER_CONTEXT', self::$feature_defaults['user_context'] );
		$this->features['log_export']               = $this->get_constant( 'WP_OTEL_ENABLE_LOG_EXPORT', self::$feature_defaults['log_export'] );
		$this->features['capture_backtraces']       = $this->get_constant( 'WP_OTEL_CAPTURE_BACKTRACES', self::$feature_defaults['capture_backtraces'] );
		$this->features['detailed_stats']           = $this->get_constant( 'WP_OTEL_DETAILED_STATS', self::$feature_defaults['detailed_stats'] );
		$this->features['expose_trace_context_js']  = $this->get_constant( 'WP_OTEL_EXPOSE_TRACE_CONTEXT_JS', self::$feature_defaults['expose_trace_context_js'] );
		$this->features['show_admin_bar_indicator'] = $this->get_constant( 'WP_OTEL_SHOW_ADMIN_BAR_INDICATOR', self::$feature_defaults['show_admin_bar_indicator'] );

		// PII tracking (disabled by default).
		$this->features['track_username']    = $this->get_constant( 'WP_OTEL_TRACK_USERNAME', self::$feature_defaults['track_username'] );
		$this->features['track_post_title']  = $this->get_constant( 'WP_OTEL_TRACK_POST_TITLE', self::$feature_defaults['track_post_title'] );
		$this->features['track_author_name'] = $this->get_constant( 'WP_OTEL_TRACK_AUTHOR_NAME', self::$feature_defaults['track_author_name'] );

		// Thresholds (in seconds) - higher values to reduce overhead.
		// Only create spans for operations that are meaningfully slow.
		$this->config['slow_query_threshold']         = $this->get_constant( 'WP_OTEL_SLOW_QUERY_THRESHOLD', self::$defaults['slow_query_threshold'] );
		$this->config['slow_io_threshold']            = $this->get_constant( 'WP_OTEL_SLOW_IO_THRESHOLD', self::$defaults['slow_io_threshold'] );
		$this->config['slow_http_threshold']          = $this->get_constant( 'WP_OTEL_SLOW_HTTP_THRESHOLD', self::$defaults['slow_http_threshold'] );
		$this->config['slow_dir_threshold']           = $this->get_constant( 'WP_OTEL_SLOW_DIR_THRESHOLD', self::$defaults['slow_dir_threshold'] );
		$this->config['slow_serialization_threshold'] = $this->get_constant( 'WP_OTEL_SLOW_SERIALIZATION_THRESHOLD', self::$defaults['slow_serialization_threshold'] );
		$this->config['slow_exec_threshold']          = $this->get_constant( 'WP_OTEL_SLOW_EXEC_THRESHOLD', self::$defaults['slow_exec_threshold'] );
		$this->config['slow_hook_threshold']          = $this->get_constant( 'WP_OTEL_SLOW_HOOK_THRESHOLD', self::$defaults['slow_hook_threshold'] );
		$this->config['slow_cron_threshold']          = $this->get_constant( 'WP_OTEL_SLOW_CRON_THRESHOLD', self::$defaults['slow_cron_threshold'] );

		// Hook tracing configuration - auto-trace slow hooks, limit spans per request.
		$this->config['trace_all_slow_hooks'] = $this->get_constant( 'WP_OTEL_TRACE_ALL_SLOW_HOOKS', self::$defaults['trace_all_slow_hooks'] );
		$this->config['max_hook_spans']       = $this->get_constant( 'WP_OTEL_MAX_HOOK_SPANS', self::$defaults['max_hook_spans'] );
		$this->config['traced_hooks']         = $this->get_traced_hooks();

		// Cron tracing configuration - auto-trace slow cron tasks, limit spans per request.
		$this->config['max_cron_spans'] = $this->get_constant( 'WP_OTEL_MAX_CRON_SPANS', self::$defaults['max_cron_spans'] );

		// Apply debug cookie overrides if present.
		// This allows admins to temporarily override configuration for debugging.
		$this->apply_debug_cookie_overrides();
	}

	/**
	 * Get environment value from env var or constant.
	 *
	 * @param string $env_var Environment variable name.
	 * @param string $constant Constant name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function get_env( $env_var, $constant, $default ) {
		$value = getenv( $env_var );
		if ( false !== $value && '' !== $value ) {
			return $value;
		}

		return $this->get_constant( $constant, $default );
	}

	/**
	 * Get constant value with default.
	 *
	 * @param string $constant Constant name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function get_constant( $constant, $default ) {
		return defined( $constant ) ? constant( $constant ) : $default;
	}

	/**
	 * Extract environment from WP_OTEL_ENVIRONMENT, WP_ENVIRONMENT_TYPE, or default to 'unknown'.
	 *
	 * @return string
	 */
	private function extract_environment() {
		// Check WP_OTEL_ENVIRONMENT first.
		if ( defined( 'WP_OTEL_ENVIRONMENT' ) ) {
			return constant( 'WP_OTEL_ENVIRONMENT' );
		}

		// Fall back to WP_ENVIRONMENT_TYPE if set.
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) ) {
			return constant( 'WP_ENVIRONMENT_TYPE' );
		}

		return 'unknown';
	}

	/**
	 * Get list of hooks to trace.
	 *
	 * @return array
	 */
	private function get_traced_hooks() {
		if ( defined( 'WP_OTEL_TRACED_HOOKS' ) && is_array( WP_OTEL_TRACED_HOOKS ) ) {
			return WP_OTEL_TRACED_HOOKS;
		}

		// Default hooks to trace.
		return array(
			// Core hooks.
			'wp_loaded',
			'template_redirect',
			'wp',
			'wp_head',
			'wp_footer',
			// Query hooks.
			'pre_get_posts',
			'posts_selection',
			'the_posts',
			// Admin hooks.
			'admin_init',
			'admin_menu',
			'admin_enqueue_scripts',
			// Frontend hooks.
			'wp_enqueue_scripts',
			'loop_start',
			'loop_end',
		);
	}

	/**
	 * Get configuration value.
	 *
	 * @param string $key Configuration key.
	 * @param mixed  $default Default value if not found.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		return $this->config[ $key ] ?? $default;
	}

	/**
	 * Check if a feature is enabled.
	 *
	 * @param string $feature Feature name.
	 * @return bool
	 */
	public function is_enabled( $feature ) {
		return ! empty( $this->features[ $feature ] );
	}

	/**
	 * Get all configuration values.
	 *
	 * @return array
	 */
	public function get_all() {
		return $this->config;
	}

	/**
	 * Get all feature flags.
	 *
	 * @return array
	 */
	public function get_features() {
		return $this->features;
	}

	/**
	 * Get OpenTelemetry service name.
	 *
	 * @return string
	 */
	public function get_service_name() {
		return $this->config['service_name'];
	}

	/**
	 * Get OpenTelemetry cron service name.
	 *
	 * @return string
	 */
	public function get_cron_service_name() {
		return $this->config['cron_service_name'];
	}

	/**
	 * Get OTLP endpoint.
	 *
	 * @return string
	 */
	public function get_endpoint() {
		return $this->config['endpoint'];
	}

	/**
	 * Get environment name.
	 *
	 * @return string
	 */
	public function get_environment() {
		return $this->config['environment'];
	}

	/**
	 * Get attribute prefix.
	 *
	 * @return string
	 */
	public function get_attribute_prefix() {
		return $this->config['attribute_prefix'];
	}

	/**
	 * Check if OpenTelemetry extension is loaded.
	 *
	 * @return bool
	 */
	public function is_extension_loaded() {
		return extension_loaded( 'opentelemetry' );
	}

	/**
	 * Check if low-level instrumentation should be registered.
	 *
	 * Requires both the feature flag and the extension to be loaded.
	 *
	 * @return bool
	 */
	public function should_register_low_level_hooks() {
		return $this->is_enabled( 'low_level_instrumentation' ) && $this->is_extension_loaded();
	}

	/**
	 * Check if log export to OTEL collector is enabled.
	 *
	 * @return bool
	 */
	public function is_log_export_enabled() {
		return $this->is_enabled( 'log_export' );
	}

	/**
	 * Get default value for a configuration key.
	 *
	 * @param string $key Configuration key.
	 * @return mixed Default value or null if not found.
	 */
	public function get_default( $key ) {
		return self::$defaults[ $key ] ?? null;
	}

	/**
	 * Get default value for a feature flag.
	 *
	 * @param string $feature Feature name.
	 * @return bool Default enabled state.
	 */
	public function get_feature_default( $feature ) {
		return self::$feature_defaults[ $feature ] ?? false;
	}

	/**
	 * Get trace URL pattern with priority: constant → option → default.
	 *
	 * Priority order:
	 * 1. WP_OTEL_TRACE_URL_PATTERN constant (from wp-config.php)
	 * 2. WordPress option (from database)
	 * 3. Empty string (no default pattern)
	 *
	 * @return string Trace URL pattern.
	 */
	public function get_trace_url_pattern() {
		// Check if constant is defined (wp-config.php takes precedence).
		if ( defined( 'WP_OTEL_TRACE_URL_PATTERN' ) ) {
			return (string) constant( 'WP_OTEL_TRACE_URL_PATTERN' );
		}

		// Fall back to WordPress option if not defined in constant.
		// Note: Must check if WP is fully loaded before using get_option().
		if ( function_exists( 'get_option' ) ) {
			$pattern = get_option( 'opa_trace_url_pattern', '' );
			return (string) $pattern;
		}

		// Default: empty (no pattern configured).
		return '';
	}

	/**
	 * Check if trace URL pattern is defined as a constant.
	 *
	 * Used by admin UI to determine if field should be read-only.
	 *
	 * @return bool True if defined in wp-config.php, false if using option.
	 */
	public function is_trace_url_pattern_constant() {
		return defined( 'WP_OTEL_TRACE_URL_PATTERN' );
	}

	/**
	 * Generate trace URL from trace ID.
	 *
	 * Replaces {trace_id} placeholder in the configured pattern.
	 * Supports multiple placeholder formats for flexibility.
	 *
	 * @param string $trace_id The trace ID.
	 * @return string|null The trace URL or null if no pattern configured.
	 */
	public function get_trace_url( $trace_id ) {
		$pattern = $this->get_trace_url_pattern();

		if ( empty( $pattern ) || empty( $trace_id ) ) {
			return null;
		}

		// Support multiple placeholder formats: {trace_id}, {TRACE_ID}, {traceid}, {TRACEID}
		$url = str_replace(
			array( '{trace_id}', '{TRACE_ID}', '{traceid}', '{TRACEID}' ),
			$trace_id,
			$pattern
		);

		return $url;
	}

	/**
	 * Get admin bar indicator setting with priority: constant → option → default.
	 *
	 * Priority order:
	 * 1. WP_OTEL_SHOW_ADMIN_BAR_INDICATOR constant (from wp-config.php)
	 * 2. WordPress option (from database)
	 * 3. Default false
	 *
	 * @return bool Whether to show admin bar indicator.
	 */
	public function get_admin_bar_indicator_enabled() {
		// Check if constant is defined (wp-config.php takes precedence).
		if ( defined( 'WP_OTEL_SHOW_ADMIN_BAR_INDICATOR' ) ) {
			return (bool) constant( 'WP_OTEL_SHOW_ADMIN_BAR_INDICATOR' );
		}

		// Fall back to WordPress option if not defined in constant.
		if ( function_exists( 'get_option' ) ) {
			return (bool) get_option( 'opa_admin_bar_indicator', false );
		}

		// Default: disabled.
		return false;
	}

	/**
	 * Check if admin bar indicator is defined as a constant.
	 *
	 * Used by admin UI to determine if field should be read-only.
	 *
	 * @return bool True if defined in wp-config.php, false if using option.
	 */
	public function is_admin_bar_indicator_constant() {
		return defined( 'WP_OTEL_SHOW_ADMIN_BAR_INDICATOR' );
	}

	/**
	 * Get the key used to sign debug cookies.
	 *
	 * Derived from the site's authentication key and salt, which wp-config.php defines
	 * before the agent is loaded.
	 *
	 * @return string Signing key, or an empty string when the site has no key and salt.
	 */
	private function get_debug_cookie_signing_key() {
		if ( ! defined( 'AUTH_KEY' ) || ! defined( 'AUTH_SALT' ) ) {
			return '';
		}

		$auth_key  = (string) constant( 'AUTH_KEY' );
		$auth_salt = (string) constant( 'AUTH_SALT' );

		if ( '' === $auth_key || '' === $auth_salt ) {
			return '';
		}

		return hash_hmac( 'sha256', 'otelpress-agent-debug-cookie', $auth_key . $auth_salt );
	}

	/**
	 * Create the value of a debug cookie for a configuration.
	 *
	 * The value is the encoded payload (configuration and creation time) followed by a
	 * signature, separated by a dot.
	 *
	 * @param array $config Configuration overrides to store in the cookie.
	 * @return string Cookie value, or an empty string when debug cookies are not available.
	 */
	public function create_debug_cookie_value( array $config ) {
		$key = $this->get_debug_cookie_signing_key();

		if ( '' === $key ) {
			return '';
		}

		$json = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This class is also loaded before WordPress.
			array(
				'version'   => self::DEBUG_COOKIE_VERSION,
				'timestamp' => time(),
				'config'    => $config,
			)
		);

		if ( false === $json ) {
			return '';
		}

		// URL-safe base64, so the value survives being stored in and read back from a cookie.
		$payload = rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding for transport.

		return $payload . '.' . hash_hmac( 'sha256', $payload, $key );
	}

	/**
	 * Get debug cookie configuration if valid.
	 *
	 * Validates the cookie signature, structure, and age.
	 * NO capability check - cookie works for any user once set by admin.
	 *
	 * @return array|null Configuration array or null if invalid/not present.
	 */
	public function get_debug_cookie_config() {
		if ( empty( $_COOKIE['otel_debug_cookie'] ) || ! is_string( $_COOKIE['otel_debug_cookie'] ) ) {
			return null;
		}

		$key = $this->get_debug_cookie_signing_key();

		if ( '' === $key ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Verified against its signature below; this runs before WordPress loads.
		$parts = explode( '.', $_COOKIE['otel_debug_cookie'] );

		if ( 2 !== count( $parts ) ) {
			return null;
		}

		list( $payload, $signature ) = $parts;

		if ( ! hash_equals( hash_hmac( 'sha256', $payload, $key ), $signature ) ) {
			return null;
		}

		$decoded = base64_decode( strtr( $payload, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the signed payload.
		if ( false === $decoded ) {
			return null;
		}

		$data = json_decode( $decoded, true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		// Validate structure.
		if ( ! isset( $data['version'], $data['timestamp'], $data['config'] ) || self::DEBUG_COOKIE_VERSION !== $data['version'] || ! is_int( $data['timestamp'] ) || ! is_array( $data['config'] ) || empty( $data['config'] ) ) {
			return null;
		}

		// Validate age.
		$age = time() - $data['timestamp'];
		if ( $age < 0 || $age > self::DEBUG_COOKIE_LIFETIME ) {
			return null;
		}

		return $data['config'];
	}

	/**
	 * Check if debug cookie is currently active.
	 *
	 * @return bool True if valid debug cookie is present.
	 */
	public function is_debug_cookie_active() {
		return null !== $this->get_debug_cookie_config();
	}

	/**
	 * Apply debug cookie configuration overrides.
	 *
	 * Overrides wp-config constants with cookie values when debug mode is active.
	 *
	 * @return void
	 */
	private function apply_debug_cookie_overrides() {
		$debug_config = $this->get_debug_cookie_config();

		if ( null === $debug_config ) {
			return;
		}

		// Override core settings.
		if ( isset( $debug_config['core'] ) && is_array( $debug_config['core'] ) ) {
			if ( ! empty( $debug_config['core']['service_name'] ) ) {
				$this->config['service_name'] = $debug_config['core']['service_name'];
			}
			if ( ! empty( $debug_config['core']['endpoint'] ) ) {
				$this->config['endpoint'] = $debug_config['core']['endpoint'];
			}
			if ( ! empty( $debug_config['core']['environment'] ) ) {
				$this->config['environment'] = $debug_config['core']['environment'];
			}
			if ( ! empty( $debug_config['core']['attribute_prefix'] ) ) {
				$this->config['attribute_prefix'] = $debug_config['core']['attribute_prefix'];
			}
		}

		// Override feature flags.
		if ( isset( $debug_config['features'] ) && is_array( $debug_config['features'] ) ) {
			foreach ( $debug_config['features'] as $key => $value ) {
				$this->features[ $key ] = (bool) $value;
			}
		}

		// Override thresholds.
		if ( isset( $debug_config['thresholds'] ) && is_array( $debug_config['thresholds'] ) ) {
			foreach ( $debug_config['thresholds'] as $key => $value ) {
				$this->config[ $key ] = (float) $value;
			}
		}

		// Override hooks.
		if ( isset( $debug_config['hooks'] ) && is_array( $debug_config['hooks'] ) ) {
			if ( isset( $debug_config['hooks']['trace_all_slow_hooks'] ) ) {
				$this->config['trace_all_slow_hooks'] = (bool) $debug_config['hooks']['trace_all_slow_hooks'];
			}
			if ( isset( $debug_config['hooks']['max_hook_spans'] ) ) {
				$this->config['max_hook_spans'] = (int) $debug_config['hooks']['max_hook_spans'];
			}
		}
	}
}
