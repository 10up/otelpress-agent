<?php
/**
 * Minimal fake OTLP/HTTP collector for the smoke test.
 *
 * Used as the router script of PHP's built-in web server. It appends one line per
 * request to the file given in the OPA_SMOKE_RECEIVED environment variable.
 *
 * @package OPA
 */

$body = (string) file_get_contents( 'php://input' );

file_put_contents(
	(string) getenv( 'OPA_SMOKE_RECEIVED' ),
	sprintf( "%s %s %d\n", $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], strlen( $body ) ),
	FILE_APPEND
);

header( 'Content-Type: application/json' );
echo '{}';
