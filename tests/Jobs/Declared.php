<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use Orbel\Jobs\Listen;
use Orbel\Jobs\ListenerCollector;

final class Declared
{
    /**
     * @param Closure(): mixed $file
     * @return non-empty-list<Listen>
     */
    public static function by(Closure $file, string $domain = 'Shipping'): array
    {
        return ListenerCollector::in($file, 'ShippingListeners.php', $domain);
    }
}
