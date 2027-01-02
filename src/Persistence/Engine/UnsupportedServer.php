<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use LogicException;

/** @internal */
final class UnsupportedServer extends LogicException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("This database cannot be used: {$reason}.");
    }
}
