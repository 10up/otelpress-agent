<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\Exporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Export\InMemoryStorageManager;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LogRecordExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LogRecordExporterInterface;

class InMemoryExporterFactory implements LogRecordExporterFactoryInterface
{
    #[\Override]
    public function create(): LogRecordExporterInterface
    {
        return new InMemoryExporter(InMemoryStorageManager::logs());
    }
}
