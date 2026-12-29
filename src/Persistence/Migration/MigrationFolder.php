<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

use LogicException;
use Orbel\Persistence\Engine\Engine;

/** @internal */
final readonly class MigrationFolder
{
    private const array ENGINES = ['postgresql', 'mysql', 'sqlite'];

    private function __construct(private string $path, private string $prefix) {}

    public static function ofTheKernel(): self
    {
        return new self(dirname(__DIR__, 3) . '/migrations', 'orbel/');
    }

    public static function ofTheFeatures(): self
    {
        return new self(dirname(__DIR__, 3) . '/migrations/features', 'orbel/');
    }

    public static function ofTheProject(string $root): self
    {
        return new self("{$root}/migrations", '');
    }

    /** @return list<Migration> */
    public function read(Engine $engine): array
    {
        $name = $engine->name();
        $migrations = [];

        foreach (self::files($this->pathFor($name)) as $file) {
            if (self::isFor($file, $name)) {
                $steps = $engine->steps((string) file_get_contents($file));
                $migrations[] = new Migration($this->prefix . basename($file), $steps);
            }
        }

        return $migrations;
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
