<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricReader;

use function array_keys;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\AggregationInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\AggregationTemporalitySelectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\DefaultAggregationProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\DefaultAggregationProviderTrait;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricFactory\StreamMetricSourceProvider;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricMetadataInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricReaderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricRegistry\MetricCollectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricSourceInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricSourceProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricSourceRegistryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricSourceRegistryUnregisterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\PushMetricExporterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandlerInterface;
use function spl_object_id;

final class ExportingReader implements MetricReaderInterface, MetricSourceRegistryInterface, MetricSourceRegistryUnregisterInterface, DefaultAggregationProviderInterface
{
    use DefaultAggregationProviderTrait { defaultAggregation as private _defaultAggregation; }
    /** @var array<int, MetricSourceInterface> */
    private array $sources = [];

    /** @var array<int, MetricCollectorInterface> */
    private array $registries = [];
    /** @var array<int, array<int, list<int>>> */
    private array $streamIds = [];

    private bool $closed = false;

    public function __construct(private readonly MetricExporterInterface $exporter)
    {
    }

    #[\Override]
    public function defaultAggregation($instrumentType, array $advisory = []): ?AggregationInterface
    {
        if ($this->exporter instanceof DefaultAggregationProviderInterface) {
            /** @phan-suppress-next-line PhanParamTooMany @phpstan-ignore-next-line */
            return $this->exporter->defaultAggregation($instrumentType, $advisory);
        }

        return $this->_defaultAggregation($instrumentType, $advisory);
    }

    #[\Override]
    public function add(MetricSourceProviderInterface $provider, MetricMetadataInterface $metadata, StalenessHandlerInterface $stalenessHandler): void
    {
        if ($this->closed) {
            return;
        }
        if (!$this->exporter instanceof AggregationTemporalitySelectorInterface) {
            return;
        }
        if (!$temporality = $this->exporter->temporality($metadata)) {
            return;
        }

        $source = $provider->create($temporality);
        $sourceId = spl_object_id($source);

        $this->sources[$sourceId] = $source;
        if (!$provider instanceof StreamMetricSourceProvider) {
            $stalenessHandler->onStale(function () use ($sourceId): void {
                unset($this->sources[$sourceId]);
            });

            return;
        }

        $streamId = $provider->streamId;
        $registry = $provider->metricCollector;
        $registryId = spl_object_id($registry);

        $this->registries[$registryId] = $registry;
        $this->streamIds[$registryId][$streamId][] = $sourceId;
    }

    #[\Override]
    public function unregisterStream(MetricCollectorInterface $collector, int $streamId): void
    {
        $registryId = spl_object_id($collector);
        foreach ($this->streamIds[$registryId][$streamId] ?? [] as $sourceId) {
            unset($this->sources[$sourceId]);
        }
        unset($this->streamIds[$registryId][$streamId]);
        if (!$this->streamIds[$registryId]) {
            unset(
                $this->registries[$registryId],
                $this->streamIds[$registryId],
            );
        }
    }

    private function doCollect(): bool
    {
        foreach ($this->registries as $registryId => $registry) {
            $streamIds = $this->streamIds[$registryId] ?? [];
            $registry->collectAndPush(array_keys($streamIds));
        }

        $metrics = [];
        foreach ($this->sources as $source) {
            $metrics[] = $source->collect();
        }

        if ($metrics === []) {
            return true;
        }

        return $this->exporter->export($metrics);
    }

    #[\Override]
    public function collect(): bool
    {
        if ($this->closed) {
            return false;
        }

        return $this->doCollect();
    }

    #[\Override]
    public function shutdown(): bool
    {
        if ($this->closed) {
            return false;
        }

        $this->closed = true;

        $collect = $this->doCollect();
        $shutdown = $this->exporter->shutdown();

        $this->sources = [];

        return $collect && $shutdown;
    }

    #[\Override]
    public function forceFlush(): bool
    {
        if ($this->closed) {
            return false;
        }
        if ($this->exporter instanceof PushMetricExporterInterface) {
            $collect = $this->doCollect();
            $forceFlush = $this->exporter->forceFlush();

            return $collect && $forceFlush;
        }

        return true;
    }
}
