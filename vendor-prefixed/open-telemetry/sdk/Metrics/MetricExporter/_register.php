<?php

declare(strict_types=1);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerMetricExporterFactory('memory', \OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporter\InMemoryExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerMetricExporterFactory('console', \OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporter\ConsoleMetricExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerMetricExporterFactory('none', \OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporter\NoopMetricExporterFactory::class);
