<?php

declare(strict_types=1);

namespace App\Brokens;

/**
 * An entry that gives something else than routes.
 */
final class BrokenRoutes
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return ['/brokens'];
    }
}
