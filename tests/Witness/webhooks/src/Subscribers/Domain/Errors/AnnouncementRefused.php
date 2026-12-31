<?php

declare(strict_types=1);

namespace Market\Subscribers\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class AnnouncementRefused extends Conflict
{
    #[Override]
    protected $message = 'This announcement is refused.';
}
