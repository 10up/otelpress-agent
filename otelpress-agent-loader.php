<?php
/**
 * Plugin Name: OtelPress Agent Loader
 * Plugin URI:  https://github.com/10up/otelpress-agent
 * Description: Loads the OtelPress Agent - OpenTelemetry instrumentation for WordPress.
 * Version:     1.0.2
 * Author:      10up
 * Author URI:  https://10up.com
 * License:     GPL-2.0-or-later
 * Text Domain: otelpress-agent
 *
 * This is a mu-plugins loader that loads the main plugin from its subdirectory.
 * WordPress doesn't automatically load plugins from subdirectories in mu-plugins,
 * so this loader file must exist in the mu-plugins root directory.
 *
 * @package OPA
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Resolve the real path of this loader file (handles symlinks correctly).
$loader_dir = dirname( realpath( __FILE__ ) );

// Load the main plugin file (it's in the same directory as this loader).
$plugin_file = $loader_dir . '/otelpress-agent.php';

if ( file_exists( $plugin_file ) ) {
	require_once $plugin_file;
} else {
	// Show admin notice if plugin not found.
	add_action(
		'admin_notices',
		function () use ( $plugin_file ) {
			?>
			<div class="notice notice-error">
				<p>
					<strong><?php esc_html_e( 'OtelPress Agent:', 'otelpress-agent' ); ?></strong>
					<?php esc_html_e( 'Plugin files not found. Please ensure the plugin is installed correctly.', 'otelpress-agent' ); ?>
				</p>
				<p>
					<?php
					printf(
						/* translators: %s: Expected plugin path */
						esc_html__( 'Expected location: %s', 'otelpress-agent' ),
						'<code>' . esc_html( $plugin_file ) . '</code>'
					);
					?>
				</p>
			</div>
			<?php
		}
	);
}
