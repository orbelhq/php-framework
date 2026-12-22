<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Closure;
use Orbel\Data\JsonTable;
use Orbel\Data\SqlTable;
use Orbel\Data\Table;
use Orbel\Domain\RefusedException;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What a JSON table refuses to store: a value that another row holds in a unique column, and a file above 8 MiB.
 */
final class JsonTableLimitsTest extends TestCase
{
    private const int MAX_BYTES = 8 * 1024 * 1024;

    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-table-limits-' . bin2hex(random_bytes(4)) . '/users.json';
        Folders::create(dirname($this->file), Folders::PRIVATE_FOLDER);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove(dirname($this->file));
    }

    /**
     * @return array<string, array{Closure(Table): mixed}>
     */
    public static function repeats(): array
    {
        $ada = ['email' => 'ada@example.com'];
        $alan = ['email' => 'alan@example.com'];

        return [
            'an insert' => [static fn(Table $users): array => $users->insert($ada)],
            'an insert of many rows' => [
                static function (Table $users) use ($alan, $ada): void {
                    $users->insertMany([$alan, $ada]);
                },
            ],
            'two new rows' => [
                static function (Table $users) use ($alan): void {
                    $users->insertMany([$alan, $alan]);
                },
            ],
            'an update' => [static fn(Table $users): ?array => $users->update(2, $ada)],
        ];
    }

    /**
     * @param Closure(Table): mixed $write
     */
    #[DataProvider('repeats')]
    public function testAValueThatAnotherRowHoldsIsRefused(Closure $write): void
    {
        $users = $this->users();
        $stored = file_get_contents($this->file);

        try {
            $write($users);
            self::fail('The value was stored twice.');
        } catch (RefusedException $error) {
            self::assertSame(SqlTable::CONFLICT, $error->getMessage());
        }

        self::assertSame($stored, file_get_contents($this->file));
    }

    public function testOnlyAValueHeldByAnotherRowIsRefused(): void
    {
        $users = $this->users();
        $users->update(1, ['email' => 'ada@example.com']);
        $users->insertMany([['email' => null], ['email' => null], [], [], ['email' => '7'], ['email' => 7]]);
        $users->delete(1);

        self::assertSame(['id' => 9, 'email' => 'ada@example.com'], $users->insert(['email' => 'ada@example.com']));
    }

    public function testAnUpdateOfAnotherColumnIgnoresTheValuesStoredTwiceBefore(): void
    {
        $twice = ['email' => 'ada@example.com'];
        new JsonTable($this->file)->insertMany([$twice, $twice]);
        $users = new JsonTable($this->file, static fn(): array => ['email']);

        self::assertSame(['id' => 2, ...$twice, 'name' => 'Ada'], $users->update(2, ['name' => 'Ada']));
    }

    #[TestWith([self::MAX_BYTES, true])]
    #[TestWith([self::MAX_BYTES + 1, false])]
    public function testAFileTakes8MiBAtMost(int $bytes, bool $stored): void
    {
        $users = $this->users();
        $name = str_repeat('a', $bytes - $this->sizeWithAnEmptyName($users));

        if (!$stored) {
            $this->expectExceptionObject(new HttpException(507, 'The storage is full.'));
        }

        self::assertNotNull($users->update(1, ['name' => $name]));
    }

    public function testADeleteMakesRoomInAFullFile(): void
    {
        file_put_contents($this->file, sprintf('{"1":{"name":"%s"},"2":{}}', str_repeat('a', self::MAX_BYTES)));
        $users = new JsonTable($this->file);

        self::assertTrue($users->delete(2));
        self::assertTrue($users->delete(1));
        self::assertSame(['id' => 3], $users->insert([]));
    }

    /**
     * Two users, whose email is unique.
     */
    private function users(): JsonTable
    {
        $unique = static fn(string $table): array => $table === 'users' ? ['email'] : [];
        $users = new JsonTable($this->file, $unique);
        $users->insertMany([['email' => 'ada@example.com'], ['email' => 'grace@example.com']]);

        return $users;
    }

    private function sizeWithAnEmptyName(JsonTable $users): int
    {
        $users->update(1, ['name' => '']);

        return strlen((string) file_get_contents($this->file));
    }
}
