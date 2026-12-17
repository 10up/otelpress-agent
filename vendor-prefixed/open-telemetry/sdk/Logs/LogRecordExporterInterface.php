<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Logs;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Future\FutureInterface;

interface LogRecordExporterInterface
{
    /**
     * @param iterable<ReadableLogRecord> $batch
     */
    public function export(iterable $batch, ?CancellationInterface $cancellation = null): FutureInterface;
    public function forceFlush(?CancellationInterface $cancellation = null): bool;
    public function shutdown(?CancellationInterface $cancellation = null): bool;
}
