<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\Endpoint\RouteTime;
use Orbel\Http\Server\Endpoint\UninterruptedUnitOfWork;
use Orbel\Persistence\Transaction\SqlUnitOfWork;
use Orbel\Tests\Persistence\Crates;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class UninterruptedUnitOfWorkTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAndReadsAfterTheEndOfTheRoute(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $time = new RouteTime(new CallTime());
        $unit = new UninterruptedUnitOfWork(new SqlUnitOfWork($base->transaction), $time);

        $found = $time->during(1, null, static function () use ($base, $unit): int {
            $unit->run(static function () use ($base): void {
                $base->database->save('crates', Crates::new('Books'), searchable: ['label']);
                usleep(1_050_000);
                // Here PHP does not count the time that it sleeps, so only its limit shows that it would go on.
                self::assertSame('311', ini_get('max_execution_time'));
            });

            return count($base->reads()->rows('SELECT id FROM crates'));
        });

        self::assertSame(1, $found);
    }
}
