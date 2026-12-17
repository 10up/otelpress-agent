<?php

declare(strict_types=1);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerLogRecordExporterFactory('console', \OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\Exporter\ConsoleExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerLogRecordExporterFactory('memory', \OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\Exporter\InMemoryExporterFactory::class);
