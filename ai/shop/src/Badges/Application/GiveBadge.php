<?php

declare(strict_types=1);

namespace App\Badges\Application;

use App\Badges\Domain\Badge;
use App\Badges\Domain\BadgeId;
use App\Badges\Domain\BadgeRepository;
use Orbel\Application\Caller;
use Orbel\Security\Password;

final readonly class GiveBadge
{
    public function __construct(private BadgeRepository $badges) {}

    public function run(Caller $caller, GiveBadgeInput $input): BadgeView
    {
        $code = Password::generate();
        $badge = Badge::give(BadgeId::new(), $input->userId, hash('sha256', $code));
        $this->badges->save($badge);

        return new BadgeView($badge->id, $code);
    }
}
