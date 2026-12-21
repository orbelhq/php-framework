<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Data\Model;

#[Model]
final readonly class Profile
{
    public string $email;

    public string $nickname;

    public string $cover_title;
}
