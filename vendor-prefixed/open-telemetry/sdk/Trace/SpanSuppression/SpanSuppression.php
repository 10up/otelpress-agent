<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression;

use OPA\VendorPrefixed\OpenTelemetry\Context\ContextInterface;

/**
 * @experimental
 */
interface SpanSuppression
{
    public function isSuppressed(ContextInterface $context): bool;

    public function suppress(ContextInterface $context): ContextInterface;
}
