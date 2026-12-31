<?php

declare(strict_types=1);

namespace Banquet\Invitations\Domain\Events;

use Banquet\Invitations\Domain\InvitationId;

final readonly class InvitationCreated
{
    public function __construct(public InvitationId $invitationId) {}
}
