<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;

final class PageLookup extends BaseLookup
{
    public function __construct(public Database $database) {}
}
