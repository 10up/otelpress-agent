<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\Context;

/**
 * @internal
 */
interface ContextStorageHeadAware
{
    public function head(): ?ContextStorageHead;
}
