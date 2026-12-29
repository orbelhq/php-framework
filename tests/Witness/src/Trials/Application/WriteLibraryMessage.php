<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;
use Psr\Log\LoggerInterface;

/** It writes as an installed package does. */
final readonly class WriteLibraryMessage
{
    public function __construct(private LoggerInterface $logger) {}

    public function run(Caller $caller): void
    {
        $this->logger->warning('Library message');
    }
}
