<?php

declare(strict_types=1);

namespace Orbel\Persistence;

/**
 * What the core stored and nobody needs any more (P21).
 *
 * @internal
 */
interface Removable
{
    /** @return bool true when others may be left */
    public function removeBatch(Transaction $transaction): bool;
}
