<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use DateTimeImmutable;
use Orbel\Application\View;

final readonly class LoanView extends View
{
    public function __construct(public BookId $id, public DateTimeImmutable $lentAt) {}
}
