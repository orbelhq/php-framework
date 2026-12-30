<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery\Domain\Events;

use Orbel\Tests\Jobs\Bakery\BreadId;

final readonly class BreadBaked
{
    /** @param list<BreadId> $sameBatch */
    public function __construct(
        public BreadId $breadId,
        public string $flour,
        public int $weight,
        public array $sameBatch = [],
    ) {}
}
