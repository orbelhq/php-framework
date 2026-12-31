<?php

declare(strict_types=1);

namespace Banquet\Invitations\Application;

use Banquet\Invitations\Domain\InvitationId;
use Orbel\Application\Caller;
use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\Notification;

final readonly class InvitationNotification extends Notification
{
    public function __construct(private InvitationQueries $invitations) {}

    public function toEmail(Caller $caller, InvitationId $invitationId): EmailMessage
    {
        $letter = $this->invitations->getLetter($caller, $invitationId);

        return new EmailMessage($letter->email, $letter->subject, $letter->text);
    }
}
