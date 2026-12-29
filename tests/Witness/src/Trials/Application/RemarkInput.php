<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Validation\Length;

final class RemarkInput
{
    #[Length(0, 10_000)]
    public string $text;
}
