<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Schedule;

/**
 * Reads the items of a schedule when its time comes. A crash in the middle starts it again, and doubles no item.
 *
 * @internal
 */
final class ListingJob extends DeclaredJob
{
    public function __construct(string $name, string $domain)
    {
        parent::__construct(Schedule::TIME, ListItems::class, $domain);
        $this->name = $name;
        $this->outsideTransaction();
        $this->concurrency(1);
    }
}
