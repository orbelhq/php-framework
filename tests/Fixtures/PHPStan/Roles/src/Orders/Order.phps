<?php

declare(strict_types=1);

namespace App\Orders;

use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\Persistence\ObjectManager;
use Orbel\Data\Model;
use Orbel\Doctrine\Entities;
use PDO;

#[Model]
#[Entity]
final readonly class Order
{
    public int $id;

    #[Column(type: Types::STRING)]
    public OrderStatus $status;

    public Collection $lines;

    public function paid(OrderService $service, PDO $pdo): void {}

    public function stored(Entities $entities, EntityManagerInterface $store): void {}

    public function read(Connection $connection, ObjectManager $store): void {}
}
