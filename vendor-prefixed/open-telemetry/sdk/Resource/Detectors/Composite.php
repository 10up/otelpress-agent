<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\Detectors;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceDetectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfoFactory;

final class Composite implements ResourceDetectorInterface
{
    /**
     * @param iterable<ResourceDetectorInterface> $resourceDetectors
     */
    public function __construct(private readonly iterable $resourceDetectors)
    {
    }

    #[\Override]
    public function getResource(): ResourceInfo
    {
        $resource = ResourceInfoFactory::mandatoryResource();
        foreach ($this->resourceDetectors as $resourceDetector) {
            $resource = $resource->merge($resourceDetector->getResource());
        }

        return $resource;
    }
}
