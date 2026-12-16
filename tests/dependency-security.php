<?php
/**
 * Check scoped HTTP credentials after building the prefixed dependencies.
 *
 * Run with: composer test:dependencies
 *
 * @package OPA
 */

use OPA\Vendor_Prefixed\Symfony\Component\HttpClient\MockHttpClient;
use OPA\Vendor_Prefixed\Symfony\Component\HttpClient\Response\MockResponse;
use OPA\Vendor_Prefixed\Symfony\Component\HttpClient\ScopingHttpClient;

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';

$request_headers = array();
$client          = new MockHttpClient(
	static function ( $method, $url, $options ) use ( &$request_headers ) {
		$request_headers[] = $options['normalized_headers'];
		return new MockResponse( 'ok' );
	}
);
$scoped_client   = ScopingHttpClient::forBaseUri(
	$client,
	'https://origin.example.test/',
	array( 'auth_bearer' => 'fixture-token' )
);

$scoped_client->request( 'GET', '/same-origin' )->getContent();
$scoped_client->request( 'GET', '//other.example.test/cross-origin' )->getContent();

$origin_authorization = implode( "\n", $request_headers[0]['authorization'] ?? array() );
if ( ! str_contains( $origin_authorization, 'Bearer fixture-token' ) ) {
	throw new RuntimeException( 'The origin request did not receive its scoped credential.' );
}
if ( ! empty( $request_headers[1]['authorization'] ) ) {
	throw new RuntimeException( 'Scoped credentials were sent to another origin.' );
}

echo "PASS: scoped HTTP credentials stay on their original origin.\n";
