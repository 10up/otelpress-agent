<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Propagation;

use OPA\VendorPrefixed\OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\MultiResponsePropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopResponsePropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\ResponsePropagatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\Configuration;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\Variables;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Registry;

/**
 * @experimental
 */
class ResponsePropagatorFactory
{
    use LogsMessagesTrait;

    public function create(): ResponsePropagatorInterface
    {
        $responsePropagators = Configuration::getList(Variables::OTEL_EXPERIMENTAL_RESPONSE_PROPAGATORS);

        return match (count($responsePropagators)) {
            0 => new NoopResponsePropagator(),
            1 => $this->buildResponsePropagator($responsePropagators[0]),
            default => new MultiResponsePropagator($this->buildResponsePropagators($responsePropagators)),
        };
    }

    /**
     * @return list<ResponsePropagatorInterface>
     */
    private function buildResponsePropagators(array $names): array
    {
        $responsePropagators = [];
        foreach ($names as $name) {
            $responsePropagators[] = $this->buildResponsePropagator($name);
        }

        return $responsePropagators;
    }

    private function buildResponsePropagator(string $name): ResponsePropagatorInterface
    {
        try {
            return Registry::responsePropagator($name);
        } catch (\RuntimeException $e) {
            self::logWarning($e->getMessage());
        }

        return NoopResponsePropagator::getInstance();
    }
}
