<?php

declare(strict_types=1);

namespace Banquet\Invitations\Application;

use Banquet\Invitations\Domain\InvitationId;
use Orbel\Application\View;

final readonly class InvitationView extends View
{
    public function __construct(public InvitationId $id) {}
}
