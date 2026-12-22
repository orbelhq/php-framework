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
 * `orbel db:seed`: runs the files of `database/seeds`, in name order, to fill the empty tables with fake rows; a table
 * that holds rows is left as it is.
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
        return 'Fill the empty tables with the rows of database/seeds/*.php';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $seeder = $this->seed();

        if ($arguments->json()) {
            $output->json(['seeded' => $seeder->counts, 'skipped' => $seeder->skipped]);

            return 0;
        }

        foreach (self::summary($seeder) as $line) {
            $output->line($line);
        }

        return 0;
    }

    /**
     * Runs each seed file.
     */
    private function seed(): Seeder
    {
        $seed = new Seeder(new AppLoader($this->basePath)->load()->container->make(Storage::class));

        foreach (Files::matching($this->basePath . '/database/seeds/*.php') as $file) {
            PhpFile::closure($file, self::EXAMPLE)($seed);
        }

        return $seed;
    }

    /**
     * @return non-empty-list<string> the tables seeded, then the tables left as they are
     */
    private static function summary(Seeder $seeder): array
    {
        $lines = [...self::seeded($seeder->counts), ...self::skipped($seeder->skipped)];

        return $lines === [] ? ['Nothing to seed: add a file to database/seeds.'] : $lines;
    }

    /**
     * @param array<string, int> $counts
     *
     * @return list<string> the line of the tables seeded, none without any
     */
    private static function seeded(array $counts): array
    {
        $tables = array_map(
            static fn(string $table, int $rows): string => sprintf('%s: %d rows', $table, $rows),
            array_keys($counts),
            $counts,
        );

        return $tables === [] ? [] : ['Seeded ' . implode(', ', $tables)];
    }

    /**
     * @param list<string> $tables
     *
     * @return list<string> the line of the tables left as they are, none without any
     */
    private static function skipped(array $tables): array
    {
        return $tables === [] ? [] : ['Left as they are, since they hold rows: ' . implode(', ', $tables)];
    }
}
