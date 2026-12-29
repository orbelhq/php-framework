<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Validation\Between;
use Orbel\Validation\Length;

final class CorrectParcelInput
{
    #[Length(1, 200)]
    public ?string $label = null;
    #[Between(0, 1000)]
    public ?int $priority = null;
}
