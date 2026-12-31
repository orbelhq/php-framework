<?php

declare(strict_types=1);

namespace App\Products\Domain;

use Orbel\Domain\AggregateRoot;

final class Product extends AggregateRoot
{
    private function __construct(
        public readonly ProductId $id,
        public private(set) string $name,
        public private(set) Price $price,
        public private(set) bool $isForSale,
    ) {}

    public static function add(ProductId $id, string $name, Price $price): self
    {
        return new self($id, $name, $price, isForSale: true);
    }

    public function correct(?string $name, ?Price $price): void
    {
        $this->name = $name ?? $this->name;
        $this->price = $price ?? $this->price;
    }

    public function withdraw(): void
    {
        $this->isForSale = false;
    }
}
