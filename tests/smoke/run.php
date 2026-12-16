<?php
/**
 * Smoke test: boot the agent on the current PHP version and export to a fake collector.
 *
 * Fails when the agent prints anything (any PHP warning, notice, or deprecation counts),
 * exits with an error, or the collector does not receive the traces.
 *
 * Run with: composer test:smoke
 *
 * @package OPA
 */

$root = dirname( __DIR__, 2 );

if ( ! file_exists( $root . '/vendor-prefixed/autoload.php' ) ) {
	fwrite( STDERR, "FAIL: vendor-prefixed/ is missing. Run composer install first.\n" );
	exit( 1 );
}

// Find a free local port.
$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
$port   = (int) substr( strrchr( stream_socket_get_name( $socket, false ), ':' ), 1 );
fclose( $socket );

$received = tempnam( sys_get_temp_dir(), 'opa-smoke-' );
$env      = array_merge(
	getenv(),
	array(
		'OPA_SMOKE_RECEIVED' => $received,
		'OPA_SMOKE_ENDPOINT' => 'http://127.0.0.1:' . $port,
	)
);

// Start the fake collector.
$collector = proc_open(
	array( PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/collector.php' ),
	array(
		1 => array( 'file', '/dev/null', 'w' ),
		2 => array( 'file', '/dev/null', 'w' ),
	),
	$collector_pipes,
	$root,
	$env
);

$ready = false;
for ( $i = 0; $i < 50; $i++ ) {
	$connection = @fsockopen( '127.0.0.1', $port, $errno, $errstr, 0.1 );
	if ( $connection ) {
		fclose( $connection );
		$ready = true;
		break;
	}
	usleep( 100000 );
}

$failures = array();
$output   = '';

if ( ! $ready ) {
	$failures[] = 'The fake collector did not start.';
} else {
	// Run the agent in a separate process so its shutdown handler runs to completion.
	$agent = proc_open(
		array( PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-d', 'log_errors=0', __DIR__ . '/agent.php' ),
		array(
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$agent_pipes,
		$root,
		$env
	);

	$output    = stream_get_contents( $agent_pipes[1] ) . stream_get_contents( $agent_pipes[2] );
	$exit_code = proc_close( $agent );

	if ( 0 !== $exit_code ) {
		$failures[] = 'The agent exited with code ' . $exit_code . '.';
	}

	if ( '' !== trim( $output ) ) {
		$failures[] = 'The agent produced output (warnings, notices, or deprecations).';
	}

	$requests = (string) file_get_contents( $received );
	if ( ! preg_match( '#^POST /v1/traces [1-9]#m', $requests ) ) {
		$failures[] = 'The collector did not receive any traces.';
	}
}

proc_terminate( $collector );
proc_close( $collector );
unlink( $received );

if ( $failures ) {
	fwrite( STDERR, 'FAIL (PHP ' . PHP_VERSION . "):\n- " . implode( "\n- ", $failures ) . "\n" );
	if ( '' !== trim( $output ) ) {
		fwrite( STDERR, "\nAgent output:\n" . $output . "\n" );
	}
	exit( 1 );
}

echo 'PASS (PHP ' . PHP_VERSION . "): the agent booted and exported traces without warnings.\n";
