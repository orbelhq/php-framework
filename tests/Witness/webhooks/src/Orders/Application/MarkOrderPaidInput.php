<?php

declare(strict_types=1);

namespace Market\Orders\Application;

use Market\Orders\Domain\OrderId;
use Orbel\Decimal\Decimal;
use Orbel\Validation\Between;
use Orbel\Validation\Length;

final class MarkOrderPaidInput
{
    public OrderId $orderId;

    #[Between(1, 1_000_000)]
    public int $amount;

    #[Length(1, 100)]
    public string $method = 'card';

    public ?Decimal $tip = null;
}
