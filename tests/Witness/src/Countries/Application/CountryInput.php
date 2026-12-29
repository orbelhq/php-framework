<?php

declare(strict_types=1);

namespace Witness\Countries\Application;

use Orbel\Validation\Between;

final class CountryInput
{
    #[Between(1, 50)]
    public int $guests = 1;
}
