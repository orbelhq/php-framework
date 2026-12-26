<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;

final class OtherLookup extends PlainLookup
{
    public function __construct(public Tables $tables) {}
}
