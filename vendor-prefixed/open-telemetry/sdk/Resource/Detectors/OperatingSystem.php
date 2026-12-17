<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\Detectors;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceDetectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;

/**
 * @deprecated Use Host detector instead.
 */
final class OperatingSystem implements ResourceDetectorInterface
{
    #[\Override]
    public function getResource(): ResourceInfo
    {
        return ResourceInfo::emptyResource();
    }
}
