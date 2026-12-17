<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\AttributeProcessor;

use OPA\VendorPrefixed\OpenTelemetry\Context\ContextInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\Attributes;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\AttributesInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\AttributeProcessorInterface;

/**
 * @internal
 */
final class FilteredAttributeProcessor implements AttributeProcessorInterface
{
    public function __construct(private readonly array $attributeKeys)
    {
    }

    #[\Override]
    public function process(AttributesInterface $attributes, ContextInterface $context): AttributesInterface
    {
        $filtered = [];
        foreach ($this->attributeKeys as $key) {
            $filtered[$key] = $attributes->get($key);
        }

        return new Attributes($filtered, 0);
    }
}
