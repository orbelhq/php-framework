<?php

declare(strict_types=1);

namespace Banquet\Invitations\Application;

use Orbel\Application\View;

final readonly class InvitationLetter extends View
{
    public function __construct(public string $email, public string $subject, public string $text) {}
}
