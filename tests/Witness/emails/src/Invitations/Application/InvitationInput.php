<?php

declare(strict_types=1);

namespace Banquet\Invitations\Application;

final class InvitationInput
{
    public string $email;

    public string $subject;

    public string $text;
}
