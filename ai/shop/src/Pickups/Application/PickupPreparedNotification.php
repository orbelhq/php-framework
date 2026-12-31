<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PickupId;
use Orbel\Application\Caller;
use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

final readonly class PickupPreparedNotification extends Notification
{
    public function __construct(private PickupQueries $pickups) {}

    public function toEmail(Caller $caller, PickupId $pickupId): EmailMessage
    {
        $recipient = $this->pickups->getRecipient($caller, $pickupId);
        $email = $recipient->collectedAt === null ? $recipient->email : null;

        return new EmailMessage($email, 'Your order is ready', self::text($recipient));
    }

    public function toSms(Caller $caller, PickupId $pickupId): SmsMessage
    {
        $recipient = $this->pickups->getRecipient($caller, $pickupId);
        $phone = $recipient->collectedAt === null ? $recipient->phone->value : null;

        return new SmsMessage($phone, self::text($recipient));
    }

    private static function text(Recipient $recipient): string
    {
        return "Your order waits for you in the locker {$recipient->locker}.";
    }
}
