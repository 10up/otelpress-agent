<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricRegistry;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Instrument;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Stream\MetricAggregatorFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Stream\MetricAggregatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Stream\MetricStreamInterface;

/**
 * @internal
 */
interface MetricRegistryInterface extends MetricCollectorInterface
{
    public function registerSynchronousStream(Instrument $instrument, MetricStreamInterface $stream, MetricAggregatorInterface $aggregator): int;

    public function registerAsynchronousStream(Instrument $instrument, MetricStreamInterface $stream, MetricAggregatorFactoryInterface $aggregatorFactory): int;

    public function unregisterStreams(Instrument $instrument): array;
}
