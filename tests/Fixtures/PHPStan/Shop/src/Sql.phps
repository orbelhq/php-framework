<?php

declare(strict_types=1);

namespace App;

use Acme\Db;

final readonly class Sql
{
    public function __construct(private Db $db) {}

    public function count(): int
    {
        return $this->db->count();
    }
}
