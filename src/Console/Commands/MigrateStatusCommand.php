<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Config\Env;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Override;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MigrateStatusCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'migrate:status';
    }

    #[Override]
    public function description(): string
    {
        return 'List the SQL files of database/migrations, applied or pending';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $status = $this->status();

        if ($arguments->json()) {
            $output->json(['migrations' => array_map(self::entry(...), array_keys($status), $status)]);

            return 0;
        }

        self::print($status, $output);

        return 0;
    }

    /**
     * @return array<string, ?string> migration => when it was applied, null while it is pending
     */
    private function status(): array
    {
        $database = Database::fromEnv(Env::load($this->basePath . '/.env'));

        return new Migrator($database, $this->basePath . '/database/migrations')->status();
    }

    /**
     * @return array{name: string, applied_at: ?string}
     */
    private static function entry(string $name, ?string $appliedAt): array
    {
        return ['name' => $name, 'applied_at' => $appliedAt];
    }

    /**
     * @param array<string, ?string> $status
     */
    private static function print(array $status, Output $output): void
    {
        if ($status === []) {
            $output->line('No migration in database/migrations.');

            return;
        }

        $output->table(array_map(self::row(...), array_keys($status), $status));
    }

    /**
     * @return list<string>
     */
    private static function row(string $name, ?string $appliedAt): array
    {
        return [$appliedAt === null ? 'Pending' : 'Applied', $name, $appliedAt ?? ''];
    }
}
