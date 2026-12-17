<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Export\InMemoryStorageManager;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterInterface;

class InMemoryExporterFactory implements MetricExporterFactoryInterface
{
    #[\Override]
    public function create(): MetricExporterInterface
    {
        return new InMemoryExporter(InMemoryStorageManager::metrics());
    }
}
