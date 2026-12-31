<?php

declare(strict_types=1);

namespace Florist\Orders\Infrastructure;

use Florist\Orders\Application\OrderQueries;
use Florist\Orders\Application\Recipient;
use Florist\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlOrderQueries implements OrderQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getRecipient(Caller $caller, OrderId $orderId): Recipient
    {
        return $this->reads->get(Recipient::class, 'FROM orders WHERE id = ?', $orderId);
    }
}
