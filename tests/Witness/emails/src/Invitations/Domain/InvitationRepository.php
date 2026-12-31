<?php

declare(strict_types=1);

namespace Banquet\Invitations\Domain;

interface InvitationRepository
{
    public function save(Invitation $invitation): void;
}
