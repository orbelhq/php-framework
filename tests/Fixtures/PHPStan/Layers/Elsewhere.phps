<?php

declare(strict_types=1);

namespace Shop\Users\Domain;

use Shop\Users\Support\Slug;

final class Elsewhere
{
    public function names(): string
    {
        return Slug::class;
    }
}
