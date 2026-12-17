<?php
/**
 * Check that every place declaring the plugin version agrees.
 *
 * Prints the version when they match, so the release workflow can use it.
 *
 * Run with: composer check-versions
 *
 * @package OPA
 */

$root     = dirname( __DIR__ );
$patterns = array(
	'otelpress-agent.php (header)'        => array( 'otelpress-agent.php', '/^ \* Version:\s*(\S+)/m' ),
	'otelpress-agent.php (OPA_VERSION)'   => array( 'otelpress-agent.php', "/define\( 'OPA_VERSION', '([^']+)' \)/" ),
	'otelpress-agent-loader.php (header)' => array( 'otelpress-agent-loader.php', '/^ \* Version:\s*(\S+)/m' ),
	'Bootstrap.php (OPA_VERSION)'         => array( 'includes/classes/Bootstrap.php', "/define\( 'OPA_VERSION', '([^']+)' \)/" ),
);

$versions = array();
foreach ( $patterns as $label => list( $file, $pattern ) ) {
	if ( ! preg_match( $pattern, (string) file_get_contents( $root . '/' . $file ), $matches ) ) {
		fwrite( STDERR, "FAIL: no version found in $label.\n" );
		exit( 1 );
	}
	$versions[ $label ] = $matches[1];
}

if ( 1 !== count( array_unique( $versions ) ) ) {
	fwrite( STDERR, "FAIL: the version strings do not match:\n" );
	foreach ( $versions as $label => $version ) {
		fwrite( STDERR, "- $label: $version\n" );
	}
	exit( 1 );
}

echo reset( $versions ) . "\n";
