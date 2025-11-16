<?php
/**
 * Uninstall Script
 *
 * Cleanup when the plugin is uninstalled.
 *
 * @package OPA
 */

// Exit if accessed directly or not uninstalling.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Future: Add cleanup logic here if needed.
// For example:
// - Delete plugin options from database
// - Clean up transients
// - Remove custom database tables (if any)

// Currently, this plugin stores no data in the database,
// so no cleanup is necessary.
