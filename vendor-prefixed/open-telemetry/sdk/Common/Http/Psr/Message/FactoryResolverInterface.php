<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Http\Psr\Message;

use OPA\VendorPrefixed\Psr\Http\Message\RequestFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\ResponseFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\ServerRequestFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\StreamFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\UploadedFileFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\UriFactoryInterface;

interface FactoryResolverInterface
{
    public function resolveRequestFactory(): RequestFactoryInterface;
    public function resolveResponseFactory(): ResponseFactoryInterface;
    public function resolveServerRequestFactory(): ServerRequestFactoryInterface;
    public function resolveStreamFactory(): StreamFactoryInterface;
    public function resolveUploadedFileFactory(): UploadedFileFactoryInterface;
    public function resolveUriFactory(): UriFactoryInterface;
}
