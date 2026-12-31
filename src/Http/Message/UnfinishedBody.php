<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use RuntimeException;

/** @internal */
final class UnfinishedBody extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The body stopped before its end.');
    }
}
