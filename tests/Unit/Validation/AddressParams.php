<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Validation\Min;
use Orbel\Validation\Params;

final class AddressParams extends Params
{
    #[Min(2)]
    public string $city;
}
