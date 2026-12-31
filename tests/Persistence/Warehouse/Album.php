<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\AggregateRoot;
use Orbel\Domain\FileId;
use Orbel\Domain\ListOf;

final class Album extends AggregateRoot
{
    /** @param list<Photo> $photos */
    public function __construct(
        public readonly CrateId $id,
        public readonly ?FileId $cover = null,
        public readonly ?Photo $favorite = null,
        #[ListOf(Photo::class)]
        public readonly array $photos = [],
    ) {}
}
