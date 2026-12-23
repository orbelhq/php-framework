<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Validation\Params;
use Orbel\Validation\Partial;

#[Partial]
final class PatchParams extends Params
{
    public string $title = 'none';

    public ?string $note;
}
