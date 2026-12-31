<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Orbel\Persistence\Aggregate\Outbox;
use Override;

final class SentEvents implements Outbox
{
    /** @var list<array{string, list<object>}> with the name of their aggregate */
    public array $all = [];

    #[Override]
    public function add(string $aggregate, array $events): void
    {
        $this->all[] = [$aggregate, $events];
    }
}
