<?php

declare(strict_types=1);

namespace Bookshop\Buyers\Infrastructure;

use LogicException;
use Orbel\Cache\CacheStore;
use Override;
use Psr\SimpleCache\CacheInterface;

final readonly class ShelfStore implements CacheStore
{
    #[Override]
    public static function name(): string
    {
        return 'shelf';
    }

    #[Override]
    public function open(): CacheInterface
    {
        throw new LogicException('Each test puts another one in this place.');
    }
}
