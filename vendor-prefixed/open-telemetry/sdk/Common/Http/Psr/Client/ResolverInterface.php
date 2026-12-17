<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Http\Psr\Client;

use OPA\VendorPrefixed\Psr\Http\Client\ClientInterface;

interface ResolverInterface
{
    public function resolvePsrClient(): ClientInterface;
}
