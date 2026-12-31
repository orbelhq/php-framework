<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderStatus;
use Orbel\Application\PageRequest;
use Orbel\Validation\OneOf;

final class ListOrdersInput
{
    public PageRequest $page;

    public ?OrderStatus $status = null;

    #[OneOf('placedAt', '-placedAt')]
    public string $sort = '-placedAt';
}
