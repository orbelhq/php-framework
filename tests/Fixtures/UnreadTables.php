<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use LogicException;
use Orbel\Data\Table;

/**
 * The tables of a validator whose rules read none: a test that reaches a table fails instead of reading one.
 */
final class UnreadTables
{
    /**
     * @return Closure(string): Table
     */
    public static function get(): Closure
    {
        return static fn(string $name): Table => throw new LogicException(
            sprintf('The test read the table "%s".', $name),
        );
    }
}
