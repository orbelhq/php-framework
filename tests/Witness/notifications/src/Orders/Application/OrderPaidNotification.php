<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

final readonly class OrderPaidNotification extends Notification
{
    public function __construct(private OrderQueries $orders) {}

    public function toSms(Caller $caller, OrderId $orderId): SmsMessage
    {
        $phone = $this->orders->getRecipient($caller, $orderId)->phone;

        return new SmsMessage($phone, "Your order {$orderId->value} is paid.");
    }
}
