<?php

declare(strict_types=1);

use Banquet\Invitations\Application\InvitationNotification;
use Orbel\Jobs\Listen;

Listen::to('InvitationCreated', InvitationNotification::class);
