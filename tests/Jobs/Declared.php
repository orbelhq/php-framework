<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use Orbel\Jobs\JobCollector;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;

final class Declared
{
    /** @param Closure(): mixed $file */
    public static function schedule(Closure $file): Schedule
    {
        $jobs = JobCollector::in($file, 'BakerySchedules.php', 'Bakery');

        return JobCollector::only(Schedule::class, $jobs, 'BakerySchedules.php')[0];
    }

    /**
     * @param Closure(): mixed $file
     * @return non-empty-list<Listen>
     */
    public static function by(Closure $file, string $domain = 'Shipping'): array
    {
        $jobs = JobCollector::in($file, 'ShippingListeners.php', $domain);

        return JobCollector::only(Listen::class, $jobs, 'ShippingListeners.php');
    }
}
