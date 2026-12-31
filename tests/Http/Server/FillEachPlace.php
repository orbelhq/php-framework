<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Application\Caller;

/** Needs the eight places of the large bodies. */
final readonly class FillEachPlace
{
    public function run(Caller $caller, string $note): void
    {
        LargeRequests::atOnce(8, LargeRequests::LARGEST);
    }
}
