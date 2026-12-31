<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Aggregate;

use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Tests\Persistence\Crates;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\Errors\CrateLabelTaken;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class UniqueKeyTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesADuplicateWithTheRefusalThatTheKeyNames(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        Crates::save($base, Crates::labelled('Books'));

        $this->expectExceptionObject(new CrateLabelTaken());

        Crates::save($base, Crates::labelled('Books'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesAComputedKeyThatHasNoRefusal(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        [$first, $second] = [Crates::labelled('Books'), Crates::labelled('Plates')];
        Crates::save($base, $first);
        Crates::save($base, $second);
        Crates::change($base, $first->id, static fn(Crate $one) => $one->close(null));

        try {
            Crates::change($base, $second->id, static fn(Crate $one) => $one->close(null));
            self::fail('Two closed crates are fragile.');
        } catch (DatabaseError $error) {
            self::assertSame([Failure::Duplicate, 'state_already_fragile'], [$error->failure, $error->key]);
        }
    }
}
