<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Notifications\Application\WhatsappMessage;
use Florist\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

final readonly class OrderShippedNotification extends Notification
{
    public function __construct(private OrderQueries $orders) {}

    public function toSms(Caller $caller, OrderId $orderId): SmsMessage
    {
        return new SmsMessage($this->orders->getRecipient($caller, $orderId)->phone, self::text($orderId));
    }

    public function toWhatsapp(Caller $caller, OrderId $orderId): WhatsappMessage
    {
        return new WhatsappMessage($this->orders->getRecipient($caller, $orderId)->phone, self::text($orderId));
    }

    private static function text(OrderId $orderId): string
    {
        return "Your order {$orderId->value} left.";
    }
}
