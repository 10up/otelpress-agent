<?php
/**
 * Configurator Admin Page
 *
 * Provides an interactive interface for configuring all OtelPress Agent settings.
 * Allows generating wp-config.php snippets and saving debug configurations.
 *
 * @package OPA\Admin
 * @since 1.0.0
 */

namespace OPA\Admin;

use OPA\Config;

/**
 * Configurator Class
 *
 * Manages the configurator admin page with interactive settings.
 */
class Configurator {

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
	 * Initialize configurator.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_opa_generate_snippet', array( $this, 'ajax_generate_snippet' ) );
		add_action( 'wp_ajax_opa_load_debug_config', array( $this, 'ajax_load_debug_config' ) );
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'opa_configurator',
			'opa_configurator_settings',
			array(
				'type'              => 'string',
				'description'       => __( 'OtelPress Agent configuration as JSON', 'otelpress-agent' ),
				'sanitize_callback' => array( $this, 'sanitize_configurator_settings' ),
				'default'           => $this->get_default_debug_configuration(),
			)
		);
	}

	/**
	 * Get default debug configuration.
	 *
	 * Returns current active configuration with template_tracking and capture_backtraces enabled.
	 *
	 * @return string JSON-encoded configuration.
	 */
	private function get_default_debug_configuration() {
		$features                       = $this->config->get_features();
		$features['template_tracking']  = true;
		$features['capture_backtraces'] = true;

		$config = array(
			'core'       => array(
				'service_name'     => $this->config->get_service_name(),
				'endpoint'         => $this->config->get_endpoint(),
				'environment'      => $this->config->get_environment(),
				'attribute_prefix' => $this->config->get_attribute_prefix(),
			),
			'features'   => $features,
			'thresholds' => array(
				'slow_query_threshold'         => $this->config->get( 'slow_query_threshold' ),
				'slow_io_threshold'            => $this->config->get( 'slow_io_threshold' ),
				'slow_http_threshold'          => $this->config->get( 'slow_http_threshold' ),
				'slow_dir_threshold'           => $this->config->get( 'slow_dir_threshold' ),
				'slow_serialization_threshold' => $this->config->get( 'slow_serialization_threshold' ),
				'slow_exec_threshold'          => $this->config->get( 'slow_exec_threshold' ),
				'slow_hook_threshold'          => $this->config->get( 'slow_hook_threshold' ),
				'slow_cron_threshold'          => $this->config->get( 'slow_cron_threshold' ),
			),
			'hooks'      => array(
				'trace_all_slow_hooks' => $this->config->get( 'trace_all_slow_hooks' ),
				'max_hook_spans'       => $this->config->get( 'max_hook_spans' ),
			),
			'cron'       => array(
				'max_cron_spans' => $this->config->get( 'max_cron_spans' ),
			),
		);

		return wp_json_encode( $config );
	}

	/**
	 * Sanitize configurator settings.
	 *
	 * @param string $input JSON string of settings.
	 * @return string Sanitized JSON string.
	 */
	public function sanitize_configurator_settings( $input ) {
		if ( empty( $input ) ) {
			return '';
		}

		$settings = json_decode( $input, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			add_settings_error(
				'opa_configurator_settings',
				'invalid_json',
				__( 'Invalid configuration format', 'otelpress-agent' ),
				'error'
			);
			return get_option( 'opa_configurator_settings', '' );
		}

		// Validate and sanitize each setting type.
		$sanitized = array();

		// Core settings (strings).
		if ( isset( $settings['core'] ) && is_array( $settings['core'] ) ) {
			$sanitized['core'] = array(
				'service_name'     => isset( $settings['core']['service_name'] ) ? sanitize_text_field( $settings['core']['service_name'] ) : '',
				'endpoint'         => isset( $settings['core']['endpoint'] ) ? esc_url_raw( $settings['core']['endpoint'] ) : '',
				'environment'      => isset( $settings['core']['environment'] ) ? sanitize_text_field( $settings['core']['environment'] ) : '',
				'attribute_prefix' => isset( $settings['core']['attribute_prefix'] ) ? sanitize_text_field( $settings['core']['attribute_prefix'] ) : '',
			);
		}

		// Features (booleans).
		if ( isset( $settings['features'] ) && is_array( $settings['features'] ) ) {
			$sanitized['features'] = array();
			foreach ( $settings['features'] as $key => $value ) {
				$sanitized['features'][ sanitize_key( $key ) ] = (bool) $value;
			}
		}

		// Thresholds (floats, must be positive).
		if ( isset( $settings['thresholds'] ) && is_array( $settings['thresholds'] ) ) {
			$sanitized['thresholds'] = array();
			foreach ( $settings['thresholds'] as $key => $value ) {
				$float_value = (float) $value;
				if ( $float_value < 0 ) {
					$float_value = 0.0;
				}
				$sanitized['thresholds'][ sanitize_key( $key ) ] = $float_value;
			}
		}

		// Hook config.
		if ( isset( $settings['hooks'] ) && is_array( $settings['hooks'] ) ) {
			$sanitized['hooks'] = array(
				'trace_all_slow_hooks' => isset( $settings['hooks']['trace_all_slow_hooks'] ) ? (bool) $settings['hooks']['trace_all_slow_hooks'] : true,
				'max_hook_spans'       => isset( $settings['hooks']['max_hook_spans'] ) ? absint( $settings['hooks']['max_hook_spans'] ) : 20,
			);
		}

		// Cron config.
		if ( isset( $settings['cron'] ) && is_array( $settings['cron'] ) ) {
			$sanitized['cron'] = array(
				'max_cron_spans' => isset( $settings['cron']['max_cron_spans'] ) ? absint( $settings['cron']['max_cron_spans'] ) : 50,
			);
		}

		// If debug cookie is active, regenerate cookie value with new config.
		if ( $this->config->is_debug_cookie_active() ) {
			$cookie_data = array(
				'version'   => 1,
				'app_key'   => $this->config->get_debug_app_key(),
				'timestamp' => time(),
				'config'    => $sanitized,
			);

			$cookie_value = base64_encode( wp_json_encode( $cookie_data ) );

			// Store cookie value in transient for JavaScript to pick up.
			set_transient( 'opa_updated_debug_cookie_' . get_current_user_id(), $cookie_value, 60 );
		}

		return wp_json_encode( $sanitized );
	}

	/**
	 * Enqueue scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'settings_page_otelpress-agent' !== $hook ) {
			return;
		}

		// Check if we're on the configurator tab.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'status';
		if ( 'configurator' !== $tab ) {
			return;
		}

		$this->enqueue_styles();
		$this->enqueue_javascript();
	}

	/**
	 * Enqueue CSS styles.
	 *
	 * @return void
	 */
	private function enqueue_styles() {
		$css = '
			.opa-configurator-section { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 20px; margin-bottom: 20px; }
			.opa-configurator-section h3 { margin-top: 0; }
			.opa-configurator-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 15px; }
			.opa-configurator-field { margin-bottom: 15px; }
			.opa-configurator-field label { display: block; font-weight: 600; margin-bottom: 5px; }
			.opa-configurator-field input[type="text"],
			.opa-configurator-field input[type="number"] { width: 100%; max-width: 400px; }
			.opa-configurator-field input[type="checkbox"] { margin-right: 8px; }
			.opa-configurator-field .description { font-size: 12px; color: #646970; margin-top: 3px; }
			.opa-configurator-buttons { display: flex; gap: 10px; margin-top: 20px; margin-bottom: 20px; }
			.opa-snippet-modal { display: none; position: fixed; z-index: 100000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4); }
			.opa-snippet-modal-content { background-color: #fefefe; margin: 5% auto; padding: 20px; border: 1px solid #888; width: 80%; max-width: 800px; border-radius: 4px; }
			.opa-snippet-modal-close { color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer; }
			.opa-snippet-modal-close:hover { color: #000; }
			.opa-snippet-code { background: #f7f7f7; padding: 15px; border-left: 4px solid #0073aa; margin: 15px 0; overflow-x: auto; font-family: monospace; font-size: 13px; white-space: pre; }
		';
		wp_add_inline_style( 'common', $css );
	}

	/**
	 * Enqueue JavaScript.
	 *
	 * @return void
	 */
	private function enqueue_javascript() {
		// Check if we need to update the debug cookie.
		$updated_cookie = get_transient( 'opa_updated_debug_cookie_' . get_current_user_id() );
		if ( $updated_cookie ) {
			// Delete transient immediately.
			delete_transient( 'opa_updated_debug_cookie_' . get_current_user_id() );
		}

		$js = '
			jQuery(document).ready(function($) {
				// Update debug cookie if configuration was saved while debug mode is active.
				' . ( $updated_cookie ? "
				(function() {
					// Check if we've already reloaded to prevent infinite loop
					var hasReloaded = sessionStorage.getItem('opa_cookie_updated');

					if (!hasReloaded) {
						// Update the cookie
						var expires = new Date();
						expires.setTime(expires.getTime() + (24 * 60 * 60 * 1000));
						document.cookie = 'otel_debug_cookie=" . esc_js( $updated_cookie ) . "; expires=' + expires.toUTCString() + '; path=/; SameSite=Lax';

						// Set flag to prevent reload loop
						sessionStorage.setItem('opa_cookie_updated', '1');

						console.log('OtelPress: Debug cookie updated, reloading to apply new configuration...');

						// Reload the page to apply new configuration
						location.reload();
						return;
					} else {
						// Remove the flag after reload
						sessionStorage.removeItem('opa_cookie_updated');
						console.log('OtelPress: Debug cookie configuration applied');
					}
				})();
				" : '' ) . "

				// Helper function to show admin notice
				function showAdminNotice(message, type) {
					type = type || 'success'; // success, error, warning, info

					// Remove any existing notices
					$('.opa-admin-notice').remove();

					// Create notice HTML
					var noticeHtml = '<div class=\"notice notice-' + type + ' is-dismissible opa-admin-notice\" style=\"margin: 20px 0;\">' +
						'<p>' + message + '</p>' +
						'<button type=\"button\" class=\"notice-dismiss\">' +
							'<span class=\"screen-reader-text\">Dismiss this notice.</span>' +
						'</button>' +
					'</div>';

					// Insert after the h1 title
					$('.wrap h1').first().after(noticeHtml);

					// Scroll to the notice
					$('html, body').animate({
						scrollTop: $('.opa-admin-notice').offset().top - 50
					}, 500);

					// Make dismiss button work
					$('.opa-admin-notice .notice-dismiss').on('click', function() {
						$(this).parent().fadeOut(300, function() {
							$(this).remove();
						});
					});

					// Auto-dismiss success messages after 5 seconds
					if (type === 'success') {
						setTimeout(function() {
							$('.opa-admin-notice').fadeOut(300, function() {
								$(this).remove();
							});
						}, 5000);
					}
				}

				// Handle 'Get Snippet' button (both top and bottom)
				$('.opa-generate-snippet').on('click', function(e) {
					e.preventDefault();
					var button = $(this);
					var originalText = button.text();
					button.text('" . esc_js( __( 'Generating...', 'otelpress-agent' ) ) . "').prop('disabled', true);

					// Collect form data
					var config = {
						core: {
							service_name: $('input[name=\"opa_service_name\"]').val(),
							endpoint: $('input[name=\"opa_endpoint\"]').val(),
							environment: $('input[name=\"opa_environment\"]').val(),
							attribute_prefix: $('input[name=\"opa_attribute_prefix\"]').val()
						},
						features: {},
						thresholds: {},
						hooks: {
							trace_all_slow_hooks: $('input[name=\"opa_trace_all_slow_hooks\"]').is(':checked'),
							max_hook_spans: parseInt($('input[name=\"opa_max_hook_spans\"]').val())
						},
						cron: {
							max_cron_spans: parseInt($('input[name=\"opa_max_cron_spans\"]').val())
						}
					};

					// Collect features
					$('input[name^=\"opa_feature_\"]').each(function() {
						var name = $(this).attr('name').replace('opa_feature_', '');
						config.features[name] = $(this).is(':checked');
					});

					// Collect thresholds (in milliseconds)
					$('input[name^=\"opa_threshold_\"]').each(function() {
						var name = $(this).attr('name').replace('opa_threshold_', '');
						config.thresholds[name] = parseFloat($(this).val());
					});

					// AJAX call
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'opa_generate_snippet',
							nonce: '" . wp_create_nonce( 'opa_generate_snippet' ) . "',
							config: JSON.stringify(config)
						},
						success: function(response) {
							button.text(originalText).prop('disabled', false);
							if (response.success) {
								$('#opa-snippet-code').text(response.data.snippet);
								$('#opa-snippet-modal').show();
							} else {
								showAdminNotice(response.data.message || '" . esc_js( __( 'Failed to generate snippet', 'otelpress-agent' ) ) . "', 'error');
							}
						},
						error: function() {
							button.text(originalText).prop('disabled', false);
							showAdminNotice('" . esc_js( __( 'Request failed', 'otelpress-agent' ) ) . "', 'error');
						}
					});
				});

				// Close modal
				$('.opa-snippet-modal-close, .opa-snippet-modal').on('click', function(e) {
					if (e.target === this) {
						$('#opa-snippet-modal').hide();
					}
				});

				// Copy to clipboard with fallback
				$('#opa-copy-snippet').on('click', function() {
					var code = $('#opa-snippet-code').text();
					var button = $('#opa-copy-snippet');
					var originalText = button.text();

					// Try modern Clipboard API first
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(code).then(function() {
							button.text('" . esc_js( __( 'Copied!', 'otelpress-agent' ) ) . "');
							setTimeout(function() {
								button.text(originalText);
							}, 2000);
						}).catch(function(err) {
							// Fallback to textarea method
							copyToClipboardFallback(code, button, originalText);
						});
					} else {
						// Use fallback method for older browsers
						copyToClipboardFallback(code, button, originalText);
					}
				});

				// Fallback copy method using textarea
				function copyToClipboardFallback(text, button, originalText) {
					var textarea = $('<textarea>');
					textarea.val(text);
					textarea.css({
						position: 'fixed',
						top: 0,
						left: 0,
						width: '2em',
						height: '2em',
						padding: 0,
						border: 'none',
						outline: 'none',
						boxShadow: 'none',
						background: 'transparent'
					});
					$('body').append(textarea);
					textarea[0].select();

					try {
						var successful = document.execCommand('copy');
						if (successful) {
							button.text('" . esc_js( __( 'Copied!', 'otelpress-agent' ) ) . "');
							setTimeout(function() {
								button.text(originalText);
							}, 2000);
						} else {
							showAdminNotice('" . esc_js( __( 'Failed to copy to clipboard. Please copy manually.', 'otelpress-agent' ) ) . "', 'error');
						}
					} catch (err) {
						showAdminNotice('" . esc_js( __( 'Failed to copy to clipboard. Please copy manually.', 'otelpress-agent' ) ) . "', 'error');
					}

					textarea.remove();
				}

				// Update hidden JSON field on form change
				$('#opa-configurator-form').on('change', 'input', function() {
					var config = {
						core: {
							service_name: $('input[name=\"opa_service_name\"]').val(),
							endpoint: $('input[name=\"opa_endpoint\"]').val(),
							environment: $('input[name=\"opa_environment\"]').val(),
							attribute_prefix: $('input[name=\"opa_attribute_prefix\"]').val()
						},
						features: {},
						thresholds: {},
						hooks: {
							trace_all_slow_hooks: $('input[name=\"opa_trace_all_slow_hooks\"]').is(':checked'),
							max_hook_spans: parseInt($('input[name=\"opa_max_hook_spans\"]').val())
						},
						cron: {
							max_cron_spans: parseInt($('input[name=\"opa_max_cron_spans\"]').val())
						}
					};

					$('input[name^=\"opa_feature_\"]').each(function() {
						var name = $(this).attr('name').replace('opa_feature_', '');
						config.features[name] = $(this).is(':checked');
					});

					$('input[name^=\"opa_threshold_\"]').each(function() {
						var name = $(this).attr('name').replace('opa_threshold_', '');
						config.thresholds[name] = parseFloat($(this).val());
					});

					$('input[name=\"opa_configurator_settings\"]').val(JSON.stringify(config));
				});

				// Handle 'Load Debug-Cookie Configuration' button (both top and bottom)
				$('#opa-load-config, #opa-load-config-bottom').on('click', function(e) {
					e.preventDefault();
					var button = $(this);
					var originalText = button.text();
					button.text('" . esc_js( __( 'Loading...', 'otelpress-agent' ) ) . "').prop('disabled', true);

					// AJAX call to load saved configuration
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'opa_load_debug_config',
							nonce: '" . wp_create_nonce( 'opa_load_debug_config' ) . "'
						},
						success: function(response) {
							button.text(originalText).prop('disabled', false);
							if (response.success) {
								var config = response.data.config;

								// Populate core settings
								if (config.core) {
									$('input[name=\"opa_service_name\"]').val(config.core.service_name || '');
									$('input[name=\"opa_endpoint\"]').val(config.core.endpoint || '');
									$('input[name=\"opa_environment\"]').val(config.core.environment || '');
									$('input[name=\"opa_attribute_prefix\"]').val(config.core.attribute_prefix || '');
								}

								// Populate features
								if (config.features) {
									$.each(config.features, function(key, value) {
										$('input[name=\"opa_feature_' + key + '\"]').prop('checked', value);
									});
								}

								// Populate thresholds (in milliseconds)
								if (config.thresholds) {
									$.each(config.thresholds, function(key, value) {
										$('input[name=\"opa_threshold_' + key + '\"]').val(value);
									});
								}

								// Populate hooks
								if (config.hooks) {
									$('input[name=\"opa_trace_all_slow_hooks\"]').prop('checked', config.hooks.trace_all_slow_hooks || false);
									$('input[name=\"opa_max_hook_spans\"]').val(config.hooks.max_hook_spans || 20);
								}

								// Populate cron
								if (config.cron) {
									$('input[name=\"opa_max_cron_spans\"]').val(config.cron.max_cron_spans || 50);
								}

								// Update hidden field with loaded config
								$('input[name=\"opa_configurator_settings\"]').val(JSON.stringify(config));

								showAdminNotice('" . esc_js( __( 'Debug-cookie configuration loaded successfully.', 'otelpress-agent' ) ) . "', 'success');
							} else {
								showAdminNotice(response.data.message || '" . esc_js( __( 'Failed to load configuration.', 'otelpress-agent' ) ) . "', 'error');
							}
						},
						error: function() {
							button.text(originalText).prop('disabled', false);
							showAdminNotice('" . esc_js( __( 'Request failed', 'otelpress-agent' ) ) . "', 'error');
						}
					});
				});
			});
		";
		wp_add_inline_script( 'jquery', $js );
	}

	/**
	 * AJAX handler for generating wp-config.php snippet.
	 *
	 * @return void
	 */
	public function ajax_generate_snippet() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_generate_snippet' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'otelpress-agent' ) ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON document; decoded and validated below.
		$config_json = isset( $_POST['config'] ) ? wp_unslash( $_POST['config'] ) : '';
		$config      = json_decode( $config_json, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $config ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid configuration', 'otelpress-agent' ) ) );
		}

		$snippet = $this->generate_php_snippet( $config );

		wp_send_json_success( array( 'snippet' => $snippet ) );
	}

	/**
	 * AJAX handler for loading saved debug-cookie configuration.
	 *
	 * @return void
	 */
	public function ajax_load_debug_config() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opa_load_debug_config' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'otelpress-agent' ) ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'otelpress-agent' ) ) );
		}

		// Get saved configuration.
		$saved = get_option( 'opa_configurator_settings', '' );

		if ( empty( $saved ) ) {
			wp_send_json_error( array( 'message' => __( 'No saved debug-cookie configuration found', 'otelpress-agent' ) ) );
		}

		$config = json_decode( $saved, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $config ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to parse saved configuration', 'otelpress-agent' ) ) );
		}

		wp_send_json_success( array( 'config' => $config ) );
	}

	/**
	 * Generate complete PHP snippet for wp-config.php.
	 *
	 * Includes section markers, configuration constants, and bootstrap require line.
	 * Only includes non-default values.
	 *
	 * @param array $config Configuration array.
	 * @return string Complete PHP code snippet.
	 */
	private function generate_php_snippet( $config ) {
		$lines = array();

		// Opening section marker with instructions.
		$lines[] = '// ============================================================================';
		$lines[] = '// OtelPress Agent Configuration - START';
		$lines[] = '// ============================================================================';
		$lines[] = '// This section contains all OtelPress Agent settings.';
		$lines[] = '// To update: Replace everything between START and END markers.';
		$lines[] = '// ============================================================================';
		$lines[] = '';

		// Track if we added any configuration.
		$has_config = false;

		// Core settings.
		if ( isset( $config['core'] ) && is_array( $config['core'] ) ) {
			if ( ! empty( $config['core']['service_name'] ) && 'wordpress-site' !== $config['core']['service_name'] ) {
				$lines[]    = "define( 'WP_OTEL_SERVICE_NAME', '" . addslashes( $config['core']['service_name'] ) . "' );";
				$has_config = true;
			}
			if ( ! empty( $config['core']['endpoint'] ) && 'http://localhost:4318' !== $config['core']['endpoint'] ) {
				$lines[]    = "define( 'WP_OTEL_ENDPOINT', '" . addslashes( $config['core']['endpoint'] ) . "' );";
				$has_config = true;
			}
			if ( ! empty( $config['core']['environment'] ) ) {
				$lines[]    = "define( 'WP_OTEL_ENVIRONMENT', '" . addslashes( $config['core']['environment'] ) . "' );";
				$has_config = true;
			}
			if ( ! empty( $config['core']['attribute_prefix'] ) && 'opa.' !== $config['core']['attribute_prefix'] ) {
				$lines[]    = "define( 'WP_OTEL_ATTRIBUTE_PREFIX', '" . addslashes( $config['core']['attribute_prefix'] ) . "' );";
				$has_config = true;
			}
		}

		// Features - only include if different from default.
		$feature_defaults = array(
			'transaction_naming'        => true,
			'error_tracking'            => true,
			'hook_tracing'              => true,
			'cron_tracking'             => true,
			'low_level_instrumentation' => true,
			'obfuscate_queries'         => true,
			'propagate_trace_context'   => true,
			'template_tracking'         => false,
			'content_context'           => false,
			'user_context'              => false,
			'log_export'                => false,
			'capture_backtraces'        => false,
			'detailed_stats'            => false,
			'expose_trace_context_js'   => false,
			'track_username'            => false,
			'track_post_title'          => false,
			'track_author_name'         => false,
		);

		if ( isset( $config['features'] ) && is_array( $config['features'] ) ) {
			$added_features = false;
			foreach ( $config['features'] as $key => $value ) {
				$default = isset( $feature_defaults[ $key ] ) ? $feature_defaults[ $key ] : false;
				if ( (bool) $value !== $default ) {
					if ( ! $added_features ) {
						$lines[]        = '';
						$lines[]        = '// Feature Flags';
						$added_features = true;
						$has_config     = true;
					}
					$constant_name = 'WP_OTEL_ENABLE_' . strtoupper( $key );
					if ( in_array( $key, array( 'track_username', 'track_post_title', 'track_author_name' ), true ) ) {
						$constant_name = 'WP_OTEL_' . strtoupper( $key );
					} elseif ( in_array( $key, array( 'capture_backtraces', 'detailed_stats', 'expose_trace_context_js', 'obfuscate_queries' ), true ) ) {
						$constant_name = 'WP_OTEL_' . strtoupper( $key );
					}
					$lines[] = "define( '" . $constant_name . "', " . ( $value ? 'true' : 'false' ) . ' );';
				}
			}
		}

		// Thresholds - only include if different from default.
		$threshold_defaults = array(
			'slow_query_threshold'         => 200,
			'slow_io_threshold'            => 100,
			'slow_http_threshold'          => 1000,
			'slow_dir_threshold'           => 200,
			'slow_serialization_threshold' => 200,
			'slow_exec_threshold'          => 500,
			'slow_hook_threshold'          => 100,
			'slow_cron_threshold'          => 1000,
		);

		if ( isset( $config['thresholds'] ) && is_array( $config['thresholds'] ) ) {
			$added_thresholds = false;
			foreach ( $config['thresholds'] as $key => $value ) {
				$default = isset( $threshold_defaults[ $key ] ) ? $threshold_defaults[ $key ] : 0.0;
				if ( abs( (float) $value - $default ) > 0.001 ) {
					if ( ! $added_thresholds ) {
						$lines[]          = '';
						$lines[]          = '// Performance Thresholds (milliseconds)';
						$added_thresholds = true;
						$has_config       = true;
					}
					$constant_name = 'WP_OTEL_' . strtoupper( $key );
					$lines[]       = "define( '" . $constant_name . "', " . (float) $value . ' );';
				}
			}
		}

		// Hook config.
		if ( isset( $config['hooks'] ) && is_array( $config['hooks'] ) ) {
			$added_hooks = false;
			if ( isset( $config['hooks']['trace_all_slow_hooks'] ) && false === $config['hooks']['trace_all_slow_hooks'] ) {
				if ( ! $added_hooks ) {
					$lines[]     = '';
					$lines[]     = '// Hook Tracing';
					$added_hooks = true;
					$has_config  = true;
				}
				$lines[] = "define( 'WP_OTEL_TRACE_ALL_SLOW_HOOKS', false );";
			}
			if ( isset( $config['hooks']['max_hook_spans'] ) && 20 !== (int) $config['hooks']['max_hook_spans'] ) {
				if ( ! $added_hooks ) {
					$lines[]     = '';
					$lines[]     = '// Hook Tracing';
					$added_hooks = true;
					$has_config  = true;
				}
				$lines[] = "define( 'WP_OTEL_MAX_HOOK_SPANS', " . (int) $config['hooks']['max_hook_spans'] . ' );';
			}
		}

		// Cron config.
		if ( isset( $config['cron'] ) && is_array( $config['cron'] ) ) {
			$added_cron = false;
			if ( isset( $config['cron']['max_cron_spans'] ) && 50 !== (int) $config['cron']['max_cron_spans'] ) {
				if ( ! $added_cron ) {
					$lines[]    = '';
					$lines[]    = '// Cron Tracking';
					$added_cron = true;
					$has_config = true;
				}
				$lines[] = "define( 'WP_OTEL_MAX_CRON_SPANS', " . (int) $config['cron']['max_cron_spans'] . ' );';
			}
		}

		// Add note if no custom configuration.
		if ( ! $has_config ) {
			$lines[] = '// All settings are using default values.';
			$lines[] = '// You can configure OtelPress Agent using the settings below.';
		}

		// Add bootstrap section.
		$lines[] = '';
		$lines[] = '// ============================================================================';
		$lines[] = '// OtelPress Agent Bootstrap - DO NOT MODIFY';
		$lines[] = '// ============================================================================';

		// Generate dynamic path to bootstrap.php based on actual installation location.
		$bootstrap_path = $this->get_bootstrap_relative_path();
		$lines[]        = "require_once __DIR__ . '" . $bootstrap_path . "';";

		$lines[] = '';
		$lines[] = '// ============================================================================';
		$lines[] = '// OtelPress Agent Configuration - END';
		$lines[] = '// ============================================================================';

		return implode( "\n", $lines );
	}

	/**
	 * Get relative path from WordPress root to bootstrap.php.
	 *
	 * Generates the correct path regardless of folder names or custom WordPress paths.
	 *
	 * @return string Relative path from WordPress root (e.g., '/wp-content/mu-plugins/otelpress-agent/bootstrap.php').
	 */
	private function get_bootstrap_relative_path() {
		// Get the full path to bootstrap.php.
		$bootstrap_file = OPA_PLUGIN_DIR . '/bootstrap.php';

		// Get WordPress root directory (ABSPATH without trailing slash).
		$wp_root = untrailingslashit( ABSPATH );

		// Calculate relative path from WordPress root.
		// Remove the WordPress root path to get the relative path.
		if ( 0 === strpos( $bootstrap_file, $wp_root ) ) {
			$relative_path = substr( $bootstrap_file, strlen( $wp_root ) );
		} else {
			// Fallback: If we can't determine relative path, use absolute path.
			$relative_path = $bootstrap_file;
		}

		// Ensure path starts with / and uses forward slashes.
		$relative_path = str_replace( '\\', '/', $relative_path );
		if ( '/' !== substr( $relative_path, 0, 1 ) ) {
			$relative_path = '/' . $relative_path;
		}

		return $relative_path;
	}

	/**
	 * Get current active configuration from wp-config constants and defaults.
	 *
	 * Always returns the currently active configuration, not the saved debug-cookie.
	 *
	 * @return array Configuration array.
	 */
	private function get_current_config() {
		// Always return current active configuration (wp-config constants + defaults).
		// The saved debug-cookie configuration is only used when user clicks "Load Debug-Cookie Configuration".
		return array(
			'core'       => array(
				'service_name'     => $this->config->get_service_name(),
				'endpoint'         => $this->config->get_endpoint(),
				'environment'      => $this->config->get_environment(),
				'attribute_prefix' => $this->config->get_attribute_prefix(),
			),
			'features'   => $this->config->get_features(),
			'thresholds' => array(
				'slow_query_threshold'         => $this->config->get( 'slow_query_threshold' ),
				'slow_io_threshold'            => $this->config->get( 'slow_io_threshold' ),
				'slow_http_threshold'          => $this->config->get( 'slow_http_threshold' ),
				'slow_dir_threshold'           => $this->config->get( 'slow_dir_threshold' ),
				'slow_serialization_threshold' => $this->config->get( 'slow_serialization_threshold' ),
				'slow_exec_threshold'          => $this->config->get( 'slow_exec_threshold' ),
				'slow_hook_threshold'          => $this->config->get( 'slow_hook_threshold' ),
				'slow_cron_threshold'          => $this->config->get( 'slow_cron_threshold' ),
			),
			'hooks'      => array(
				'trace_all_slow_hooks' => $this->config->get( 'trace_all_slow_hooks' ),
				'max_hook_spans'       => $this->config->get( 'max_hook_spans' ),
			),
			'cron'       => array(
				'max_cron_spans' => $this->config->get( 'max_cron_spans' ),
			),
		);
	}

	/**
	 * Render configurator tab content.
	 *
	 * @return void
	 */
	public function render_configurator_tab() {
		$config = $this->get_current_config();
		?>
		<form method="post" action="options.php" id="opa-configurator-form">
			<?php settings_fields( 'opa_configurator' ); ?>

			<input type="hidden" name="opa_configurator_settings" value="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">

			<div class="opa-configurator-buttons">
				<button type="button" class="opa-generate-snippet button button-secondary">
					<?php esc_html_e( 'Get wp-config.php Snippet', 'otelpress-agent' ); ?>
				</button>
				<button type="button" id="opa-load-config" class="button button-secondary">
					<?php esc_html_e( 'Load Debug-Cookie Configuration', 'otelpress-agent' ); ?>
				</button>
				<?php submit_button( __( 'Save Debug-Cookie Configuration', 'otelpress-agent' ), 'primary', 'submit', false ); ?>
			</div>

			<!-- Core Settings -->
			<div class="opa-configurator-section">
				<h3><?php esc_html_e( 'Core OpenTelemetry Connection', 'otelpress-agent' ); ?></h3>

				<div class="opa-configurator-field">
					<label for="opa_service_name"><?php esc_html_e( 'Service Name', 'otelpress-agent' ); ?></label>
					<input type="text" name="opa_service_name" id="opa_service_name"
						value="<?php echo esc_attr( $config['core']['service_name'] ?? '' ); ?>"
						class="regular-text">
					<p class="description"><?php esc_html_e( 'Name of your WordPress service in traces', 'otelpress-agent' ); ?></p>
				</div>

				<div class="opa-configurator-field">
					<label for="opa_endpoint"><?php esc_html_e( 'OTLP Endpoint', 'otelpress-agent' ); ?></label>
					<input type="text" name="opa_endpoint" id="opa_endpoint"
						value="<?php echo esc_attr( $config['core']['endpoint'] ?? '' ); ?>"
						class="regular-text">
					<p class="description"><?php esc_html_e( 'OpenTelemetry collector endpoint URL', 'otelpress-agent' ); ?></p>
				</div>

				<div class="opa-configurator-field">
					<label for="opa_environment"><?php esc_html_e( 'Environment', 'otelpress-agent' ); ?></label>
					<input type="text" name="opa_environment" id="opa_environment"
						value="<?php echo esc_attr( $config['core']['environment'] ?? '' ); ?>"
						class="regular-text">
					<p class="description"><?php esc_html_e( 'Deployment environment (e.g., production, staging)', 'otelpress-agent' ); ?></p>
				</div>

				<div class="opa-configurator-field">
					<label for="opa_attribute_prefix"><?php esc_html_e( 'Attribute Prefix', 'otelpress-agent' ); ?></label>
					<input type="text" name="opa_attribute_prefix" id="opa_attribute_prefix"
						value="<?php echo esc_attr( $config['core']['attribute_prefix'] ?? '' ); ?>"
						class="regular-text">
					<p class="description"><?php esc_html_e( 'Prefix for custom span attributes', 'otelpress-agent' ); ?></p>
				</div>
			</div>

			<!-- Essential Features -->
			<div class="opa-configurator-section">
				<h3><?php esc_html_e( 'Essential Features', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Core features for performance observability (enabled by default):', 'otelpress-agent' ); ?></p>

				<div class="opa-configurator-grid">
					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_transaction_naming" value="1"
								<?php checked( ! empty( $config['features']['transaction_naming'] ) ); ?>>
							<?php esc_html_e( 'Transaction Naming', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Rich transaction names for frontend, admin, and REST API', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_error_tracking" value="1"
								<?php checked( ! empty( $config['features']['error_tracking'] ) ); ?>>
							<?php esc_html_e( 'Error Tracking', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Record PHP errors and exceptions in spans', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_cron_tracking" value="1"
								<?php checked( ! empty( $config['features']['cron_tracking'] ) ); ?>>
							<?php esc_html_e( 'Cron Tracking', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Track cron jobs with separate service name', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_low_level_instrumentation" value="1"
								<?php checked( ! empty( $config['features']['low_level_instrumentation'] ) ); ?>>
							<?php esc_html_e( 'Low-Level Instrumentation', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Trace file I/O, database, HTTP / Remote requests (requires PHP extension)', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_obfuscate_queries" value="1"
								<?php checked( ! empty( $config['features']['obfuscate_queries'] ) ); ?>>
							<?php esc_html_e( 'Obfuscate Queries', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Replace query values with ? placeholders for security', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_propagate_trace_context" value="1"
								<?php checked( ! empty( $config['features']['propagate_trace_context'] ) ); ?>>
							<?php esc_html_e( 'Propagate Trace Context', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Inject traceparent headers into same-site HTTP requests for distributed tracing', 'otelpress-agent' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Optional Features -->
			<div class="opa-configurator-section">
				<h3><?php esc_html_e( 'Optional Features', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Additional features (disabled by default):', 'otelpress-agent' ); ?></p>

				<div class="opa-configurator-grid">
					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_template_tracking" value="1"
								<?php checked( ! empty( $config['features']['template_tracking'] ) ); ?>>
							<?php esc_html_e( 'Template Tracking', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Track theme and template loading', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_content_context" value="1"
								<?php checked( ! empty( $config['features']['content_context'] ) ); ?>>
							<?php esc_html_e( 'Content Context', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Track post types, taxonomies, search queries', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_user_context" value="1"
								<?php checked( ! empty( $config['features']['user_context'] ) ); ?>>
							<?php esc_html_e( 'User Context', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Track user authentication and roles', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_log_export" value="1"
								<?php checked( ! empty( $config['features']['log_export'] ) ); ?>>
							<?php esc_html_e( 'Log Export', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Export logs to OTLP collector', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_capture_backtraces" value="1"
								<?php checked( ! empty( $config['features']['capture_backtraces'] ) ); ?>>
							<?php esc_html_e( 'Capture Backtraces', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Include backtraces in instrumentation spans', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_expose_trace_context_js" value="1"
								<?php checked( ! empty( $config['features']['expose_trace_context_js'] ) ); ?>>
							<?php esc_html_e( 'Expose Trace Context to JavaScript', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Export trace id for request correlation', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_track_username" value="1"
								<?php checked( ! empty( $config['features']['track_username'] ) ); ?>>
							<?php esc_html_e( 'Track Username', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Include username in user context', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_track_post_title" value="1"
								<?php checked( ! empty( $config['features']['track_post_title'] ) ); ?>>
							<?php esc_html_e( 'Track Post Title', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Include post title in content context', 'otelpress-agent' ); ?></p>
					</div>

					<div class="opa-configurator-field">
						<label>
							<input type="checkbox" name="opa_feature_track_author_name" value="1"
								<?php checked( ! empty( $config['features']['track_author_name'] ) ); ?>>
							<?php esc_html_e( 'Track Author Name', 'otelpress-agent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Include author name in content context', 'otelpress-agent' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Performance Thresholds -->
			<div class="opa-configurator-section">
				<h3><?php esc_html_e( 'Performance Thresholds', 'otelpress-agent' ); ?></h3>
				<p><?php esc_html_e( 'Operations slower than these thresholds will create child spans (in milliseconds):', 'otelpress-agent' ); ?></p>

				<div class="opa-configurator-grid">
					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_query_threshold"><?php esc_html_e( 'Slow Query', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_query_threshold" id="opa_threshold_slow_query_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_query_threshold'] ?? 200 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (Database queries)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_io_threshold"><?php esc_html_e( 'Slow I/O', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_io_threshold" id="opa_threshold_slow_io_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_io_threshold'] ?? 100 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (File operations)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_http_threshold"><?php esc_html_e( 'Slow Remote Requests', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_http_threshold" id="opa_threshold_slow_http_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_http_threshold'] ?? 1000 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (Remote requests)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_dir_threshold"><?php esc_html_e( 'Slow Directory', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_dir_threshold" id="opa_threshold_slow_dir_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_dir_threshold'] ?? 200 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (Directory operations)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_serialization_threshold"><?php esc_html_e( 'Slow Serialization', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_serialization_threshold" id="opa_threshold_slow_serialization_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_serialization_threshold'] ?? 200 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (Serialize/JSON)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_exec_threshold"><?php esc_html_e( 'Slow Exec', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_exec_threshold" id="opa_threshold_slow_exec_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_exec_threshold'] ?? 500 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (Exec operations)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_hook_threshold"><?php esc_html_e( 'Slow Hook', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_hook_threshold" id="opa_threshold_slow_hook_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_hook_threshold'] ?? 100 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (WordPress hooks)', 'otelpress-agent' ); ?></span>
					</div>

					<div class="opa-configurator-field">
						<label for="opa_threshold_slow_cron_threshold"><?php esc_html_e( 'Slow Cron Task', 'otelpress-agent' ); ?></label>
						<input type="number" name="opa_threshold_slow_cron_threshold" id="opa_threshold_slow_cron_threshold"
							value="<?php echo esc_attr( $config['thresholds']['slow_cron_threshold'] ?? 1000 ); ?>"
							step="1" min="0" class="small-text">
						<span class="description"><?php esc_html_e( 'ms (Cron tasks)', 'otelpress-agent' ); ?></span>
					</div>
				</div>
			</div>

			<!-- Hook Tracing -->
			<div class="opa-configurator-section">
				<h3><?php esc_html_e( 'Hook Tracing Configuration', 'otelpress-agent' ); ?></h3>

				<div class="opa-configurator-field">
					<label>
						<input type="checkbox" name="opa_feature_hook_tracing" value="1"
							<?php checked( ! empty( $config['features']['hook_tracing'] ) ); ?>>
						<?php esc_html_e( 'Enable Hook Tracing', 'otelpress-agent' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Create spans for slow WordPress hooks (disabled by default for performance)', 'otelpress-agent' ); ?></p>
				</div>

				<div class="opa-configurator-field">
					<label>
						<input type="checkbox" name="opa_trace_all_slow_hooks" value="1"
							<?php checked( ! empty( $config['hooks']['trace_all_slow_hooks'] ) ); ?>>
						<?php esc_html_e( 'Trace All Slow Hooks', 'otelpress-agent' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Automatically trace any hook exceeding threshold', 'otelpress-agent' ); ?></p>
				</div>

				<div class="opa-configurator-field">
					<label for="opa_max_hook_spans"><?php esc_html_e( 'Max Hook Spans', 'otelpress-agent' ); ?></label>
					<input type="number" name="opa_max_hook_spans" id="opa_max_hook_spans"
						value="<?php echo esc_attr( $config['hooks']['max_hook_spans'] ?? 20 ); ?>"
						min="1" class="small-text">
					<p class="description"><?php esc_html_e( 'Maximum number of hook spans per request', 'otelpress-agent' ); ?></p>
				</div>
			</div>

			<!-- Cron Tracking -->
			<div class="opa-configurator-section">
				<h3><?php esc_html_e( 'Cron Tracking Configuration', 'otelpress-agent' ); ?></h3>

				<div class="opa-configurator-field">
					<label for="opa_max_cron_spans"><?php esc_html_e( 'Max Cron Spans', 'otelpress-agent' ); ?></label>
					<input type="number" name="opa_max_cron_spans" id="opa_max_cron_spans"
						value="<?php echo esc_attr( $config['cron']['max_cron_spans'] ?? 50 ); ?>"
						min="1" class="small-text">
					<p class="description"><?php esc_html_e( 'Maximum number of cron task spans per execution', 'otelpress-agent' ); ?></p>
				</div>
			</div>

			<div class="opa-configurator-buttons">
				<button type="button" class="opa-generate-snippet button button-secondary">
					<?php esc_html_e( 'Get wp-config.php Snippet', 'otelpress-agent' ); ?>
				</button>
				<button type="button" id="opa-load-config-bottom" class="button button-secondary">
					<?php esc_html_e( 'Load Debug-Cookie Configuration', 'otelpress-agent' ); ?>
				</button>
				<?php submit_button( __( 'Save Debug-Cookie Configuration', 'otelpress-agent' ), 'primary', 'submit', false ); ?>
			</div>
		</form>

		<!-- Snippet Modal -->
		<div id="opa-snippet-modal" class="opa-snippet-modal">
			<div class="opa-snippet-modal-content">
				<span class="opa-snippet-modal-close">&times;</span>
				<h2><?php esc_html_e( 'wp-config.php Snippet', 'otelpress-agent' ); ?></h2>
				<div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px 15px; margin: 15px 0; border-radius: 3px;">
					<strong style="display: block; margin-bottom: 8px; color: #856404;"><?php esc_html_e( 'How to Use This Configuration', 'otelpress-agent' ); ?></strong>

					<div style="font-size: 13px; color: #333; line-height: 1.6;">
						<p style="margin: 0 0 10px 0;">
							<strong><?php esc_html_e( 'First Time Setup:', 'otelpress-agent' ); ?></strong><br>
							<?php esc_html_e( 'Copy and paste the entire code block below into your wp-config.php file, just before this line:', 'otelpress-agent' ); ?>
							<code style="background: #f7f7f7; padding: 2px 6px; border-radius: 3px; font-size: 12px; display: inline-block; margin: 3px 0;">require_once ABSPATH . 'wp-settings.php';</code>
						</p>

						<p style="margin: 10px 0;">
							<strong><?php esc_html_e( 'Updating Existing Configuration:', 'otelpress-agent' ); ?></strong><br>
							<?php esc_html_e( 'Find the section in wp-config.php marked with:', 'otelpress-agent' ); ?>
							<code style="background: #f7f7f7; padding: 2px 6px; border-radius: 3px; font-size: 12px; display: inline-block; margin: 3px 0;">// OtelPress Agent Configuration - START</code>
							<br>
							<?php esc_html_e( 'Replace everything from START to END (including all markers) with the new code below.', 'otelpress-agent' ); ?>
						</p>

						<p style="margin: 10px 0 0 0; padding: 10px; background: #e7f3ff; border-left: 3px solid #2196F3; border-radius: 3px; font-size: 12px;">
							<strong><?php esc_html_e( 'ℹ️ Note:', 'otelpress-agent' ); ?></strong>
							<?php esc_html_e( 'This complete block includes both the configuration constants AND the bootstrap require line. Do not add the bootstrap line separately.', 'otelpress-agent' ); ?>
						</p>
					</div>
				</div>
				<div class="opa-snippet-code" id="opa-snippet-code"></div>
				<button type="button" id="opa-copy-snippet" class="button button-primary">
					<?php esc_html_e( 'Copy to Clipboard', 'otelpress-agent' ); ?>
				</button>
			</div>
		</div>
		<?php
	}
}
