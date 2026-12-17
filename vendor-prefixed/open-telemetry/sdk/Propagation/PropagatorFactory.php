<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Propagation;

use OPA\VendorPrefixed\OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\MultiTextMapPropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopTextMapPropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\TextMapPropagatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\Configuration;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\Variables;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Registry;

class PropagatorFactory
{
    use LogsMessagesTrait;

    public function create(): TextMapPropagatorInterface
    {
        $propagators = Configuration::getList(Variables::OTEL_PROPAGATORS);

        return match (count($propagators)) {
            0 => new NoopTextMapPropagator(),
            1 => $this->buildPropagator($propagators[0]),
            default => new MultiTextMapPropagator($this->buildPropagators($propagators)),
        };
    }

    /**
     * @return list<TextMapPropagatorInterface>
     */
    private function buildPropagators(array $names): array
    {
        $propagators = [];
        foreach ($names as $name) {
            $propagators[] = $this->buildPropagator($name);
        }

        return $propagators;
    }

    private function buildPropagator(string $name): TextMapPropagatorInterface
    {
        try {
            return Registry::textMapPropagator($name);
        } catch (\RuntimeException $e) {
            self::logWarning($e->getMessage());
        }

        return NoopTextMapPropagator::getInstance();
    }
}
