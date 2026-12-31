<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Application\ListOrdersInput;
use App\Orders\Application\OrderQueries;
use App\Orders\Application\OrderView;
use App\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlOrderQueries implements OrderQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getOrder(Caller $caller, OrderId $orderId): OrderView
    {
        $sql = 'FROM orders WHERE id = ? AND customer_id = ?';

        return $this->reads->get(OrderView::class, $sql, $orderId, $caller->id);
    }

    #[Override]
    public function listOrders(Caller $caller, ListOrdersInput $input): Page
    {
        $sql = match ($input->sort) {
            'placedAt' => 'FROM orders WHERE customer_id = ? [AND status = ?] ORDER BY placed_at',
            default => 'FROM orders WHERE customer_id = ? [AND status = ?] ORDER BY placed_at DESC',
        };

        return $this->reads->page($input->page)->of(OrderView::class, $sql, $caller->id, $input->status);
    }
}
