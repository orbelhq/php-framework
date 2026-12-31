<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

/**
 * What waits for one service that observes the program.
 *
 * @internal
 */
interface Export
{
    public string $url { get; }

    public function isEmpty(): bool;

    /** @return ?ExportMessage null when nothing waits */
    public function next(): ?ExportMessage;

    /** @param string $errorType the status that the service answered, or the class of the error */
    public function logLoss(string $errorType): void;
}
