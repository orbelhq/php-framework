<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

final readonly class CountKeys
{
    public function __construct(private Source $reads) {}

    public function run(Caller $caller): KeyCount
    {
        $keys = $this->reads->rows(Statement::of('SELECT code FROM door_keys', []));

        return new KeyCount(new KeyTotal(count($keys)));
    }
}
