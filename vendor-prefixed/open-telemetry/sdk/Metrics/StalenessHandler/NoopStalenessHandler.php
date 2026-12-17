<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandler;

use Closure;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\ReferenceCounterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandlerInterface;

/**
 * @internal
 */
final class NoopStalenessHandler implements StalenessHandlerInterface, ReferenceCounterInterface
{
    #[\Override]
    public function acquire(bool $persistent = false): void
    {
        // no-op
    }

    #[\Override]
    public function release(): void
    {
        // no-op
    }

    #[\Override]
    public function onStale(Closure $callback): void
    {
        // no-op
    }
}
