<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Configuration;

use function class_alias;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\LoggerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\NoopLoggerProvider;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\Noop\NoopMeterProvider;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\NoopTracerProvider;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\TracerProviderInterface;
use OPA\VendorPrefixed\Psr\Log\LoggerInterface;
use OPA\VendorPrefixed\Psr\Log\NullLogger;

final class Context
{
    /** @psalm-var class-string-map<T, T> */
    private array $extensions = [];

    public function __construct(
        public readonly TracerProviderInterface $tracerProvider = new NoopTracerProvider(),
        public readonly MeterProviderInterface $meterProvider = new NoopMeterProvider(),
        public readonly LoggerProviderInterface $loggerProvider = new NoopLoggerProvider(),
        public readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @psalm-template T of object
     * @psalm-param T $extension
     * @psalm-param class-string<T>|null $type
     */
    public function withExtension(object $extension, ?string $type = null): self
    {
        $type ??= $extension::class;

        $clone = clone $this;
        $clone->extensions[$type] = $extension;

        return $clone;
    }

    /**
     * @psalm-template T of object
     * @psalm-param class-string<T> $type
     * @psalm-return T|null
     */
    public function getExtension(string $type): ?object
    {
        return $this->extensions[$type] ?? null;
    }
}

/** @phpstan-ignore-next-line @phan-suppress-next-line PhanUndeclaredClassReference */
class_alias(Context::class, \OpenTelemetry\Config\SDK\Configuration\Context::class);
