<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\KnownJobs;
use Orbel\Jobs\Listen;
use Orbel\Tests\Jobs\Bakery\WrapBread;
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
