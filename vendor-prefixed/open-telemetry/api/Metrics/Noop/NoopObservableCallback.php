<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Metrics\Noop;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\ObservableCallbackInterface;

/**
 * @internal
 */
final class NoopObservableCallback implements ObservableCallbackInterface
{
    #[\Override]
    public function detach(): void
    {
        // no-op
    }
}
