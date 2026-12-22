<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Commands\DbSeedCommand;
use Orbel\Console\Output;
use Orbel\Data\Fake;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\TestCase;

final class DbSeedCommandTest extends TestCase
{
    private const string TAGS = <<<'PHP'
        <?php
        return static function (Orbel\Data\Seeder $seed): void {
            $seed->table(
                'tags',
                2,
                static fn(Orbel\Data\Fake $fake, int $number): array => ['name' => 'tag ' . $number],
            );
        };
        PHP;

    private const string USERS = <<<'PHP'
        <?php
        return static function (Orbel\Data\Seeder $seed): void {
            $seed->table(
                'users',
                3,
                static fn(Orbel\Data\Fake $fake): array => ['name' => $fake->name(), 'email' => $fake->email()],
            );
        };
        PHP;

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-seed-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', 0o777, true);
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes());
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testWithoutSeedsNothingIsSeeded(): void
    {
        self::assertSame("Nothing to seed: add a file to database/seeds.\n", $this->execute([]));
    }

    public function testTheSeedsFillTheTablesInNameOrder(): void
    {
        $this->writeSeeds();

        self::assertSame(
            ['seeded' => ['users' => 3, 'tags' => 2], 'skipped' => []],
            Json::decode($this->execute(['--json'])),
        );
    }

    public function testTheSummaryListsEachSeededTable(): void
    {
        $this->writeSeeds();

        self::assertSame("Seeded users: 3 rows, tags: 2 rows\n", $this->execute([]));
    }

    public function testASecondRunLeavesTheTablesAsTheyAre(): void
    {
        $this->writeSeeds();
        $this->execute([]);

        self::assertSame(
            "Left as they are, since they hold rows: users, tags\n",
            $this->execute([]),
        );
        self::assertSame(
            ['seeded' => [], 'skipped' => ['users', 'tags']],
            Json::decode($this->execute(['--json'])),
        );
        $users = Json::decode((string) file_get_contents($this->project . '/storage/data/users.json'));
        self::assertSame([1, 2, 3], array_keys($users));
    }

    public function testOnlyTheEmptyTablesAreSeeded(): void
    {
        $this->writeSeeds();
        mkdir($this->project . '/storage/data', 0o777, true);
        file_put_contents($this->project . '/storage/data/tags.json', '{"1":{"name":"kept"}}');

        self::assertSame(
            "Seeded users: 3 rows\nLeft as they are, since they hold rows: tags\n",
            $this->execute([]),
        );
    }

    public function testTheSameSeedGivesTheSameValues(): void
    {
        $first = new Fake(7);

        self::assertSame(self::values($first), self::values(new Fake(7)));
        self::assertMatchesRegularExpression('/^2026-\d{2}-\d{2}$/', $first->date());
        self::assertMatchesRegularExpression('/^[A-Z][a-z]+( [a-z]+){2}\.$/', $first->sentence(3));
        self::assertContains($first->pick(['a', 'b']), ['a', 'b']);
    }

    /**
     * @return list<mixed>
     */
    private static function values(Fake $fake): array
    {
        return [
            $fake->name(), $fake->email(), $fake->sentence(3), $fake->number(1, 5), $fake->boolean(), $fake->date(),
        ];
    }

    /**
     * Two seeds, the second one first by name.
     */
    private function writeSeeds(): void
    {
        mkdir($this->project . '/database/seeds', 0o777, true);
        file_put_contents($this->project . '/database/seeds/2_tags.php', self::TAGS);
        file_put_contents($this->project . '/database/seeds/1_users.php', self::USERS);
    }

    /**
     * @param list<string> $argv
     */
    private function execute(array $argv): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        self::assertSame(0, new DbSeedCommand($this->project)->run(Arguments::parse($argv), new Output($stream)));
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
