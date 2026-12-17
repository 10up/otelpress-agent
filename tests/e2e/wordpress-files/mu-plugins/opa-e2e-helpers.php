<?php
/**
 * Plugin Name: OtelPress Agent E2E Helpers
 * Description: Triggers specific behavior on request, so the end-to-end tests can check how it is traced. Only loaded in the tests site.
 *
 * Usage: add `?opa_e2e=<scenario>&marker=<text>` to any front-end URL.
 *
 * @package OPA
 */

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Test helper, only loaded in the tests site.

/**
 * Get a request parameter as a plain string.
 *
 * @param string $key Parameter name.
 * @return string
 */
function opa_e2e_param( $key ) {
	return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

/**
 * Callback of the cron event the tests schedule.
 *
 * @param string $marker Marker of the test that scheduled the event.
 */
function opa_e2e_cron_task( $marker ) {
	update_option( 'opa_e2e_cron_ran', $marker, false );
	usleep( 50000 );
}
add_action( 'opa_e2e_cron_task', 'opa_e2e_cron_task' );

// The agent wraps the callbacks of the hooks it times when plugins have loaded,
// so the slow callback has to be registered before that, not inside the `wp` action below.
if ( in_array( opa_e2e_param( 'opa_e2e' ), array( 'slow_hook', 'slow_late_hook' ), true ) ) {
	add_action(
		'slow_hook' === opa_e2e_param( 'opa_e2e' ) ? 'init' : 'wp',
		function () {
			usleep( 150000 );
		}
	);
}

add_action(
	'wp',
	function () {
		global $wpdb;

		$scenario = opa_e2e_param( 'opa_e2e' );
		$marker   = opa_e2e_param( 'marker' );

		switch ( $scenario ) {
			case 'warning':
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error, WordPress.Security.EscapeOutput.OutputNotEscaped -- Deliberate error.
				trigger_error( 'E2E warning ' . $marker, E_USER_WARNING );
				break;

			case 'exception':
				throw new RuntimeException( 'E2E exception ' . $marker ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Deliberate error.

			case 'api':
				wp_otel_add_span_attribute( 'e2e.single', $marker );
				wp_otel_add_span_attributes(
					array(
						'e2e.first'  => 'one',
						'e2e.second' => 2,
					)
				);
				wp_otel_info( 'E2E info log ' . $marker, array( 'e2e.context' => 'from-helper' ) );
				wp_otel_error( 'E2E error log ' . $marker );
				break;

			case 'record_error':
				wp_otel_record_error( 'E2E recorded error ' . $marker );
				break;

			case 'slow_query':
				$wpdb->query( 'SELECT SLEEP(0.3)' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately slow query.
				break;

			case 'slow_long_query':
				// A quoted value of 20,000 characters, as in a query that saves a large option.
				$wpdb->query( $wpdb->prepare( 'SELECT SLEEP(0.3), %s', str_repeat( 'a', 20000 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately slow query.
				break;

			case 'http':
				wp_remote_get( 'http://localhost/wp-json/?marker=inner-' . $marker, array( 'timeout' => 10 ) );
				break;

			case 'sleep':
				usleep( 300000 );
				break;

			case 'slow_http':
				wp_remote_get( 'http://localhost/?opa_e2e=sleep&marker=inner-' . $marker, array( 'timeout' => 10 ) );
				break;

			case 'slow_file':
				// Reading from a process that waits before answering makes a slow, real file read.
				$handle = popen( 'sleep 0.3; echo done', 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Deliberately slow read.
				fread( $handle, 100 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Deliberately slow read.
				pclose( $handle );
				file_put_contents( get_temp_dir() . 'opa-e2e.txt', $marker ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test file.
				file_get_contents( get_temp_dir() . 'opa-e2e.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test file.
				break;

			case 'schedule_cron':
				wp_schedule_single_event( time() - 1, 'opa_e2e_cron_task', array( $marker ) );
				// WordPress skips a cron run requested within a minute of the previous one. Clear that
				// lock, so the run the test requests next is not skipped.
				delete_transient( 'doing_cron' );
				break;
		}
	}
);
