<?php

declare(strict_types=1);

namespace App\Badges\Application;

use App\Badges\Domain\BadgeId;
use Orbel\Application\View;

final readonly class BadgeView extends View
{
    public function __construct(public BadgeId $id, public string $code) {}
}
