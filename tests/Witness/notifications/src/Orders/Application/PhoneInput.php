<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Orbel\Validation\Length;

final class PhoneInput
{
    #[Length(1, 20)]
    public ?string $phone = null;
}
