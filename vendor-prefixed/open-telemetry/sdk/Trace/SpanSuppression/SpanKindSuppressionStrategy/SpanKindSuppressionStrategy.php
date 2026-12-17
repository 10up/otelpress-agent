<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\SpanKindSuppressionStrategy;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\SpanSuppressionStrategy;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\SpanSuppressor;

/**
 * @experimental
 */
final class SpanKindSuppressionStrategy implements SpanSuppressionStrategy
{
    #[\Override]
    public function getSuppressor(string $name, ?string $version, ?string $schemaUrl): SpanSuppressor
    {
        static $suppressor = new SpanKindSuppressor();

        return $suppressor;
    }
}
