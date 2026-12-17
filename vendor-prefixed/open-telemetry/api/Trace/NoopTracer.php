<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Trace;

use OPA\VendorPrefixed\OpenTelemetry\Context\Context;

final class NoopTracer implements TracerInterface
{
    private static ?self $instance = null;

    public static function getInstance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    #[\Override]
    public function spanBuilder(string $spanName): SpanBuilderInterface
    {
        return new NoopSpanBuilder(Context::storage());
    }

    #[\Override]
    public function isEnabled(): bool
    {
        return false;
    }
}
