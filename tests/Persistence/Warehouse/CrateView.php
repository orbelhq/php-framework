<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class CrateView extends View
{
    /** @param list<BoxView> $boxes */
    public function __construct(
        public CrateId $id,
        public Label $label,
        public DateTimeImmutable $packedAt,
        public ?Price $price,
        #[ListOf(BoxView::class)]
        public array $boxes,
        public int $version,
    ) {}
}
