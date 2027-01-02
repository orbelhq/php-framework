<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

use LogicException;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\MigrationText;
use RuntimeException;

/** @internal */
final readonly class MigrationFolder
{
    /** The folders of a project made for one database (D15). */
    public const array ENGINES = ['postgresql', 'mysql', 'sqlite'];

    private string $path;

    /**
     * @param list<RequiredTable> $needed what the project uses of the core and of its packages
     * @param list<RequiredTable> $lent the ones that the core creates itself when the project does not hold them
     */
    public function __construct(string $root, private array $needed, private array $lent)
    {
        $this->path = "{$root}/migrations";
    }

    /** @return list<Migration> */
    public function read(Engine $engine): array
    {
        $name = $engine->name();
        $folder = $this->pathFor($name);
        $isForIt = static fn(string $file): bool => self::isFor($file, $name);
        $files = array_values(array_filter(self::files($folder), $isForIt));
        $lent = $this->lend(str_replace(".{$name}.sql", '.sql', $files));

        return array_map(
            static fn(string $file): Migration => self::migration($file, $engine),
            [...$lent, ...$files],
        );
    }

    private static function migration(string $file, Engine $engine): Migration
    {
        $name = basename($file);
        $sql = (string) file_get_contents($file);

        try {
            self::refuseATransaction(new MigrationText($sql)->transaction());

            return new Migration($name, $engine->steps($sql));
        } catch (RuntimeException $error) {
            throw new RuntimeException("{$name}: {$error->getMessage()}", previous: $error);
        }
    }

    private static function refuseATransaction(string $word): void
    {
        if ($word !== '') {
            throw new RuntimeException(
                "Take \"{$word}\" away. The command migrate begins and ends the transaction itself, "
                . 'so that an error undoes everything (L4).',
            );
        }
    }

    /**
     * @param list<string> $files
     * @return list<string> the files of the tables that the core lends
     */
    private function lend(array $files): array
    {
        $isMissing = static fn(RequiredTable $table): bool
            => !self::hasOneNamed(basename($table->file()), $files);
        $missing = array_filter($this->needed, $isMissing);
        $refused = array_find($missing, fn(RequiredTable $table): bool => !in_array($table, $this->lent, true));

        return $refused === null
            ? array_values(array_map(static fn(RequiredTable $table): string => $table->file(), $missing))
            : throw new LogicException($refused->advice());
    }

    /** @param list<string> $files */
    private static function hasOneNamed(string $stub, array $files): bool
    {
        return array_any($files, static fn(string $file): bool => str_ends_with($file, "_{$stub}"));
    }

    /** A project made for one database keeps its tables in `migrations/postgresql/`, and starts on no other one. */
    private function pathFor(string $engine): string
    {
        $made = array_values(array_filter(self::ENGINES, fn(string $one): bool => is_dir("{$this->path}/{$one}")));

        return match (true) {
            !is_dir($this->path) => throw new LogicException(
                "The folder {$this->path} does not exist. "
                . 'Create it, even empty, or start from the root of the project (G3).',
            ),
            $made === [] => $this->path,
            count($made) > 1 || self::files($this->path) !== [] => throw new LogicException(
                "{$this->path} holds the folder of a database and other migrations. "
                . 'A project for one database keeps all of them in this folder. For the three, end the name of a file '
                . 'with its database, such as cut_invoices.postgresql.sql (D14, D15).',
            ),
            $made[0] === $engine => "{$this->path}/{$engine}",
            default => throw new LogicException(
                "This project is made for {$made[0]}: its tables are in {$this->path}/{$made[0]}. "
                . 'Give the address of such a database in DATABASE_URL (D15).',
            ),
        };
    }

    private static function isFor(string $file, string $engine): bool
    {
        $only = pathinfo(basename($file, '.sql'), PATHINFO_EXTENSION);

        return $only === $engine || !in_array($only, self::ENGINES, true);
    }

    /** @return list<string> */
    private static function files(string $folder): array
    {
        $files = glob("{$folder}/*.sql");

        return $files === false ? [] : $files;
    }
}
