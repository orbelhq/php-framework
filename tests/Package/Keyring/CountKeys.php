<?php

declare(strict_types=1);

namespace Orbel\Tests\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement;

final readonly class CountKeys
{
    public function __construct(private Source $reads) {}

    public function run(Caller $caller): KeyCount
    {
        return new KeyCount(count($this->reads->rows(Statement::of('SELECT code FROM door_keys', []))));
    }
}
