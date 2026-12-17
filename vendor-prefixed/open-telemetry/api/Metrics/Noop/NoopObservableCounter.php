<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Metrics\Noop;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\ObservableCallbackInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\ObservableCounterInterface;

/**
 * @internal
 */
final class NoopObservableCounter implements ObservableCounterInterface
{
    #[\Override]
    public function observe(callable $callback, bool $weaken = false): ObservableCallbackInterface
    {
        return new NoopObservableCallback();
    }

    #[\Override]
    public function isEnabled(): bool
    {
        return false;
    }
}
