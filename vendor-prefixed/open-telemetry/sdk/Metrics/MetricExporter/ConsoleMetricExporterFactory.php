<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterInterface;

class ConsoleMetricExporterFactory implements MetricExporterFactoryInterface
{
    #[\Override]
    public function create(): MetricExporterInterface
    {
        return new ConsoleMetricExporter();
    }
}
