<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Data\Temporality;

interface MetricSourceProviderInterface
{
    /**
     * @param string|Temporality $temporality
     */
    public function create($temporality): MetricSourceInterface;
}
