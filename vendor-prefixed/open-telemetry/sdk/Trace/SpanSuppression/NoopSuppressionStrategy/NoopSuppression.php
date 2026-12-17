<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\NoopSuppressionStrategy;

use OPA\VendorPrefixed\OpenTelemetry\Context\ContextInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\SpanSuppression;

/**
 * @internal
 */
final class NoopSuppression implements SpanSuppression
{
    #[\Override]
    public function isSuppressed(ContextInterface $context): bool
    {
        return false;
    }

    #[\Override]
    public function suppress(ContextInterface $context): ContextInterface
    {
        return $context;
    }
}
