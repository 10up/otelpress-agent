<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\Detectors;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceDetectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;

final class Constant implements ResourceDetectorInterface
{
    public function __construct(private readonly ResourceInfo $resourceInfo)
    {
    }

    #[\Override]
    public function getResource(): ResourceInfo
    {
        return $this->resourceInfo;
    }
}
