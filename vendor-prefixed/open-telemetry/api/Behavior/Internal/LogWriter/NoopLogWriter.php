<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Behavior\Internal\LogWriter;

class NoopLogWriter implements LogWriterInterface
{
    #[\Override]
    public function write($level, string $message, array $context): void
    {
        //do nothing
    }
}
