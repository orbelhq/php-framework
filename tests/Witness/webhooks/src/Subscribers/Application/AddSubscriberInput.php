<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Orbel\Validation\Length;

final class AddSubscriberInput
{
    #[Length(1, 2_000)]
    public string $url;
}
