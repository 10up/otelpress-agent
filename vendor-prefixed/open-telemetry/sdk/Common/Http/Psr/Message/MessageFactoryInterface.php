<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Http\Psr\Message;

use OPA\VendorPrefixed\Psr\Http\Message\RequestFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\ResponseFactoryInterface;
use OPA\VendorPrefixed\Psr\Http\Message\ServerRequestFactoryInterface;

interface MessageFactoryInterface extends RequestFactoryInterface, ServerRequestFactoryInterface, ResponseFactoryInterface
{
}
