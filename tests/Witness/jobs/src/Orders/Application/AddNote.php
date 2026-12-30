<?php

declare(strict_types=1);

namespace Printshop\Orders\Application;

use Orbel\Application\Caller;
use Printshop\Orders\Domain\Errors\NoteRefused;
use Printshop\Orders\Domain\OrderId;
use Printshop\Orders\Domain\OrderRepository;

final readonly class AddNote
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId, AddNoteInput $input): void
    {
        $order = $this->orders->get($orderId);
        $order->addNote($input->text);
        $this->orders->save($order);
        NoteRefused::when($input->isRefused);
    }
}
