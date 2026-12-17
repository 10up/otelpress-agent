<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Propagation;

use Closure;
use OPA\VendorPrefixed\OpenTelemetry\Context\ContextInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\PropagationSetterInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\ResponsePropagatorInterface;

/**
 * @internal
 */
final class LateBindingResponsePropagator implements ResponsePropagatorInterface
{
    /**
     * @param ResponsePropagatorInterface|Closure(): ResponsePropagatorInterface $responsePropagator
     */
    public function __construct(
        private ResponsePropagatorInterface|Closure $responsePropagator,
    ) {
    }

    #[\Override]
    public function inject(mixed &$carrier, ?PropagationSetterInterface $setter = null, ?ContextInterface $context = null): void
    {
        if (!$this->responsePropagator instanceof ResponsePropagatorInterface) {
            $this->responsePropagator = ($this->responsePropagator)();
        }

        $this->responsePropagator->inject($carrier, $setter, $context);
    }
}
