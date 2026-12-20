<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

final readonly class Profile
{
    public function __construct(public string $email, public string $nickname, public string $cover_title) {}
}
