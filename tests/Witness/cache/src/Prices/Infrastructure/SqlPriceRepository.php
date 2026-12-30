<?php

declare(strict_types=1);

namespace Pricing\Prices\Infrastructure;

use Orbel\Cache\Cache;
use Orbel\Persistence\Database;
use Override;
use Pricing\Prices\Domain\Price;
use Pricing\Prices\Domain\PriceId;
use Pricing\Prices\Domain\PriceRepository;

final readonly class SqlPriceRepository implements PriceRepository
{
    public function __construct(private Database $database, private Cache $cache) {}

    #[Override]
    public function get(PriceId $id): Price
    {
        return $this->database->get(Price::class, 'FROM prices WHERE id = ?', $id);
    }

    #[Override]
    public function save(Price $price): void
    {
        $this->database->save('prices', $price);
        $this->cache->forget("price:{$price->id->value}");
    }
}
