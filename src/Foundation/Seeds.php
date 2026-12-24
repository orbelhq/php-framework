<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Container\Container;
use Orbel\Data\Seeder;
use Orbel\Database\Database;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\PhpFile;

/**
 * The files of `database/seeds`, in the order that they run: those that the project names, or else the whole folder.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Seeds
{
    private const string EXAMPLE = 'return static function (Seeder $seeder, UserService $users): void { ... };';

    /** @var list<string> by the name of their file */
    private array $names = [];

    /**
     * @param string $folder that of the project
     */
    public function __construct(private readonly Container $container, private readonly string $folder) {}

    public function add(string ...$names): void
    {
        $this->names = [...$this->names, ...array_values($names)];
    }

    /**
     * @return array<string, int> the rows that each one added; when a row is refused, none is stored
     */
    public function run(): array
    {
        $files = $this->files();

        return $this->container->make(Database::class)->transaction(function () use ($files): array {
            $seeder = new Seeder();

            foreach ($files as $file) {
                $this->container->call(PhpFile::closure($file, self::EXAMPLE), [Seeder::class => $seeder]);
            }

            return $seeder->counts;
        });
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $path = fn(string $name): string => sprintf('%s/database/seeds/%s.php', $this->folder, $name);

        return $this->names === [] ? Files::matching($path('*')) : array_map($path, $this->names);
    }
}
