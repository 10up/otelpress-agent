<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Exemplar;

use OPA\VendorPrefixed\OpenTelemetry\Context\ContextInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\AttributesInterface;

final class NoopReservoir implements ExemplarReservoirInterface
{
    #[\Override]
    public function offer($index, $value, AttributesInterface $attributes, ContextInterface $context, int $timestamp): void
    {
        // no-op
    }

    #[\Override]
    public function collect(array $dataPointAttributes): array
    {
        return [];
    }
}
