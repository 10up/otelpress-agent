<?php
/**
 * Settings Page
 *
 * Admin interface for configuring the SigNoz WordPress plugin.
 * This is a placeholder for future implementation.
 *
 * @package OPA\Admin
 */

namespace OPA\Admin;

/**
 * Settings Class
 *
 * Manages the plugin settings page in wp-admin.
 */
class Settings {

	/**
	 * Initialize settings page.
	 *
	 * @return void
	 */
	public function init() {
		// Future: Register settings page.
		// add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		// add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Add settings page to admin menu.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'SigNoz Settings', 'otelpress-agent' ),
			__( 'SigNoz', 'otelpress-agent' ),
			'manage_options',
			'otelpress-agent',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		// Future: Register settings fields.
		// register_setting( 'signoz_wordpress_options', 'signoz_wordpress_options' );
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Settings page coming soon. For now, configure the plugin using constants in wp-config.php.', 'otelpress-agent' ); ?></p>
			<p>
				<?php
				printf(
					/* translators: %s: Documentation URL */
					esc_html__( 'See %s for configuration options.', 'otelpress-agent' ),
					'<a href="https://github.com/10up/signoz-wordpress#configuration" target="_blank">' . esc_html__( 'documentation', 'otelpress-agent' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
