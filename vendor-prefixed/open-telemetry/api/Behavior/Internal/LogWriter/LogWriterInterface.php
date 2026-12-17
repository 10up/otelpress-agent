<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Behavior\Internal\LogWriter;

interface LogWriterInterface
{
    public function write($level, string $message, array $context): void;
}
