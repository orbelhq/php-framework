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
        mkdir($this->project . '/database/seeds', 0o777, true);
        file_put_contents($this->project . '/database/seeds/2_tags.php', <<<'PHP'
            <?php
            return static function (Orbel\Data\Seeder $seed): void {
                $seed->table(
                    'tags',
                    2,
                    static fn(Orbel\Data\Fake $fake, int $number): array => ['name' => 'tag ' . $number],
                );
            };
            PHP);
        file_put_contents($this->project . '/database/seeds/1_users.php', <<<'PHP'
            <?php
            return static function (Orbel\Data\Seeder $seed): void {
                $seed->table(
                    'users',
                    3,
                    static fn(Orbel\Data\Fake $fake): array => ['name' => $fake->name(), 'email' => $fake->email()],
                );
            };
            PHP);

        self::assertSame(['seeded' => ['users' => 3, 'tags' => 2]], Json::decode($this->execute(['--json'])));
        self::assertSame("Seeded users: 3 rows, tags: 2 rows\n", $this->execute([]));

        $users = Json::decode((string) file_get_contents($this->project . '/storage/data/users.json'));
        self::assertSame([1, 2, 3, 4, 5, 6], array_keys($users));
    }

    public function testTheSameSeedGivesTheSameValues(): void
    {
        $first = new Fake(7);
        $second = new Fake(7);

        self::assertSame(
            [
                $first->name(),
                $first->email(),
                $first->sentence(3),
                $first->number(1, 5),
                $first->boolean(),
                $first->date(),
            ],
            [
                $second->name(),
                $second->email(),
                $second->sentence(3),
                $second->number(1, 5),
                $second->boolean(),
                $second->date(),
            ],
        );
        self::assertMatchesRegularExpression('/^2026-\d{2}-\d{2}$/', $first->date());
        self::assertMatchesRegularExpression('/^[A-Z][a-z]+( [a-z]+){2}\.$/', $first->sentence(3));
        self::assertContains($first->pick(['a', 'b']), ['a', 'b']);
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
