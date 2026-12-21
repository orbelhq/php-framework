<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Data\Seeder;
use Orbel\Data\Storage;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\PhpFile;
use Orbel\Foundation\AppLoader;
use Override;

/**
 * `orbel db:seed`: runs the files of `database/seeds`, in name order, to fill the tables with fake rows.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class DbSeedCommand implements Command
{
    private const string EXAMPLE = 'return static function (Seeder $seed): void { $seed->table(...); };';

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'db:seed';
    }

    #[Override]
    public function description(): string
    {
        return 'Fill the tables with the rows of database/seeds/*.php';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $counts = $this->seed();

        if ($arguments->json()) {
            $output->json(['seeded' => $counts]);

            return 0;
        }

        $output->line(self::summary($counts));

        return 0;
    }

    /**
     * Runs each seed file.
     *
     * @return array<string, int> the rows added, by table
     */
    private function seed(): array
    {
        $seed = new Seeder(new AppLoader($this->basePath)->load()->container->make(Storage::class));

        foreach (Files::matching($this->basePath . '/database/seeds/*.php') as $file) {
            PhpFile::closure($file, self::EXAMPLE)($seed);
        }

        return $seed->counts;
    }

    /**
     * @param array<string, int> $counts
     */
    private static function summary(array $counts): string
    {
        $lines = array_map(
            static fn(string $table, int $rows): string => sprintf('%s: %d rows', $table, $rows),
            array_keys($counts),
            $counts,
        );

        return $lines === [] ? 'Nothing to seed: add a file to database/seeds.' : 'Seeded ' . implode(', ', $lines);
    }
}
