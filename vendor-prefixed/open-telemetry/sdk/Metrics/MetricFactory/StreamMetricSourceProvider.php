<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricFactory;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScopeInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Instrument;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricMetadataInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricRegistry\MetricCollectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricSourceInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricSourceProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Stream\MetricStreamInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\ViewProjection;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;

/**
 * @internal
 */
final class StreamMetricSourceProvider implements MetricSourceProviderInterface, MetricMetadataInterface
{
    public function __construct(
        public readonly ViewProjection $view,
        public readonly Instrument $instrument,
        public readonly InstrumentationScopeInterface $instrumentationLibrary,
        public readonly ResourceInfo $resource,
        public readonly MetricStreamInterface $stream,
        public readonly MetricCollectorInterface $metricCollector,
        public readonly int $streamId,
    ) {
    }

    #[\Override]
    public function create($temporality): MetricSourceInterface
    {
        return new StreamMetricSource($this, $this->stream->register($temporality));
    }

    #[\Override]
    public function instrumentType()
    {
        return $this->instrument->type;
    }

    #[\Override]
    public function name(): string
    {
        return $this->view->name;
    }

    #[\Override]
    public function unit(): ?string
    {
        return $this->view->unit;
    }

    #[\Override]
    public function description(): ?string
    {
        return $this->view->description;
    }

    #[\Override]
    public function temporality()
    {
        return $this->stream->temporality();
    }
}
