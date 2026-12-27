<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;

final class OtherLookup extends PlainLookup
{
    public function __construct(public Database $database) {}
}
