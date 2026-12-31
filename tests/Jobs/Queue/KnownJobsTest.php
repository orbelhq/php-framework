<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\KnownJobs;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class KnownJobsTest extends TestCase
{
    #[TestWith(['WrapBread', 'BreadSold', true])]
    #[TestWith(['WrapBread', 'BreadBaked', false])]
    #[TestWith(['SellBread', 'BreadSold', false])]
    public function testHasAnActionWithTheEventThatItListensTo(string $action, string $event, bool $isKnown): void
    {
        $known = KnownJobs::of(Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class)));

        self::assertSame($isKnown, $known->has($action, $event));
    }
}
