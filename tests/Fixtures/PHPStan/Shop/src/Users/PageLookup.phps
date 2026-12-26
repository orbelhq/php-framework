<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;

final class PageLookup extends BaseLookup
{
    public function __construct(public Tables $tables) {}
}
