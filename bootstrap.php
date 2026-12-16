<?php
/**
 * OtelPress Agent Bootstrap Loader
 *
 * Include this file from wp-config.php BEFORE the ABSPATH check to enable
 * OpenTelemetry instrumentation with early initialization.
 *
 * Example usage in wp-config.php (add before "require_once ABSPATH . 'wp-settings.php';"):
 *
 *     if ( file_exists( __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php' ) ) {
 *         require_once __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php';
 *     }
 *
 * @package OPA
 * @since 1.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) && ! defined( 'WPINC' ) ) {
	// Allow loading from wp-config.php before ABSPATH is defined.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared against a fixed file name; WordPress is not loaded yet.
	if ( ! isset( $_SERVER['SCRIPT_FILENAME'] ) || basename( $_SERVER['SCRIPT_FILENAME'] ) !== 'wp-config.php' ) {
		exit;
	}
}

// Check if we're already loaded.
if ( defined( 'OPA_BOOTSTRAP_LOADED' ) ) {
	return;
}

// Check if composer dependencies are installed.
if ( ! file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	// Silently skip if dependencies are missing - admin notice will be shown by main plugin.
	return;
}

// Mark as loaded to prevent double initialization.
define( 'OPA_BOOTSTRAP_LOADED', true );

// Load Composer autoloader.
require_once __DIR__ . '/vendor-prefixed/autoload.php';

// Initialize Bootstrap (creates root span and starts tracing).
\OPA\Bootstrap::get_instance()->initialize();
