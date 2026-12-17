<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use Closure;

interface StalenessHandlerInterface
{
    public function onStale(Closure $callback): void;
}
