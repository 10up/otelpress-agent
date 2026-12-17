<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Resource;

interface ResourceDetectorInterface
{
    public function getResource(): ResourceInfo;
}
