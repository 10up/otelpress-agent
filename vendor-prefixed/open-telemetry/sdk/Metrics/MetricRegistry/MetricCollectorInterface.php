<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricRegistry;

/**
 * @internal
 */
interface MetricCollectorInterface
{
    public function collectAndPush(iterable $streamIds): void;
}
