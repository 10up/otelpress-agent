<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\Detectors;

use function class_exists;
use OPA\VendorPrefixed\Composer\InstalledVersions;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\Attributes;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceDetectorInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use OPA\VendorPrefixed\OpenTelemetry\SemConv\ResourceAttributes;

/**
 * Detect service name and version of root package. Not included in `all` detectors.
 */
final class Composer implements ResourceDetectorInterface
{
    #[\Override]
    public function getResource(): ResourceInfo
    {
        if (!class_exists(InstalledVersions::class)) {
            return ResourceInfoFactory::emptyResource();
        }

        $attributes = [
            ResourceAttributes::SERVICE_NAME => InstalledVersions::getRootPackage()['name'],
            ResourceAttributes::SERVICE_VERSION => InstalledVersions::getRootPackage()['pretty_version'],
        ];

        return ResourceInfo::create(Attributes::create($attributes), ResourceAttributes::SCHEMA_URL);
    }
}
