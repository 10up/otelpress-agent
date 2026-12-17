<?php

namespace OPA\VendorPrefixed\Psr\Http\Client;

use OPA\VendorPrefixed\Psr\Http\Message\RequestInterface;
use OPA\VendorPrefixed\Psr\Http\Message\ResponseInterface;

interface ClientInterface
{
    /**
     * Sends a PSR-7 request and returns a PSR-7 response.
     *
     * @param RequestInterface $request
     *
     * @return ResponseInterface
     *
     * @throws \OPA\VendorPrefixed\Psr\Http\Client\ClientExceptionInterface If an error happens while processing the request.
     */
    public function sendRequest(RequestInterface $request): ResponseInterface;
}
