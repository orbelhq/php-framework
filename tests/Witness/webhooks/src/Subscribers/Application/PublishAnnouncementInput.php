<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Orbel\Validation\Length;

final class PublishAnnouncementInput
{
    #[Length(1, 70_000)]
    public string $text;

    public bool $isRefused = false;
}
