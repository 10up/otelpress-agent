<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricRegistry;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\ObserverInterface;

/**
 * @internal
 */
final class NoopObserver implements ObserverInterface
{
    #[\Override]
    public function observe($amount, iterable $attributes = []): void
    {
        // no-op
    }
}
