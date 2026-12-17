<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Logs;

use OPA\VendorPrefixed\OpenTelemetry\API\Logs\LoggerInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\NoopLogger;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\Configurator;

class NoopLoggerProvider implements LoggerProviderInterface
{
    public static function getInstance(): self
    {
        static $instance;

        return $instance ??= new self();
    }

    #[\Override]
    public function getLogger(string $name, ?string $version = null, ?string $schemaUrl = null, iterable $attributes = []): LoggerInterface
    {
        return NoopLogger::getInstance();
    }

    #[\Override]
    public function shutdown(): bool
    {
        return true;
    }

    #[\Override]
    public function forceFlush(): bool
    {
        return true;
    }

    #[\Override]
    public function updateConfigurator(Configurator $configurator): void
    {
        //no-op
    }
}
