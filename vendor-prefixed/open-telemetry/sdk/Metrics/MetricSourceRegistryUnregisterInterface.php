<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricRegistry\MetricCollectorInterface;

/**
 * To be replaced by MetricProducer abstraction.
 *
 * @internal
 */
interface MetricSourceRegistryUnregisterInterface
{
    public function unregisterStream(MetricCollectorInterface $collector, int $streamId): void;
}
