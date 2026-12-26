<?php

declare(strict_types=1);

namespace App\Orders;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Mapping\Entity;
use Orbel\Data\Tables;
use Orbel\Database\DatabaseUrl;
use PDO;

#[Entity]
final readonly class OrderModule
{
    public function __construct(private Tables $tables, private DatabaseUrl $url) {}

    public function opens(PDO $pdo, Connection $connection): void
    {
        \mysqli_connect('db');
    }
}
