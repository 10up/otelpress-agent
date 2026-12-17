<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\Context;

/**
 * @internal
 */
final class ContextStorageHead
{
    public ?ContextStorageNode $node = null;

    public function __construct(public ContextStorageHeadAware $storage)
    {
    }
}
