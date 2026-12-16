<?php
/**
 * Boots the agent the way wp-config.php does (before WordPress loads), creates a
 * child span, and lets the shutdown handler export everything.
 *
 * Run through tests/smoke/run.php, which provides the collector and checks the output.
 *
 * @package OPA
 */

error_reporting( E_ALL );
ini_set( 'display_errors', 'stderr' );

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/smoke-test';
$_SERVER['HTTP_HOST']      = 'smoke.test';

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'WP_OTEL_ENDPOINT', (string) getenv( 'OPA_SMOKE_ENDPOINT' ) );
define( 'WP_OTEL_SERVICE_NAME', 'otelpress-smoke-test' );
define( 'WP_OTEL_ENVIRONMENT', 'ci' );
define( 'WP_OTEL_ENABLE_LOG_EXPORT', true );

require dirname( __DIR__, 2 ) . '/bootstrap.php';

$bootstrap = \OPA\Bootstrap::get_instance();

if ( ! $bootstrap->is_active() ) {
	fwrite( STDERR, "The agent did not become active.\n" );
	exit( 1 );
}

$span = $bootstrap->get_tracer()->spanBuilder( 'smoke-child' )->startSpan();
usleep( 1000 );
$span->end();

$bootstrap->early_flush();
