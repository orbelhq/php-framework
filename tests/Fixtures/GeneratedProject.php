<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use Orbel\Console\ActionStubs;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeCommand;
use Orbel\Console\DomainFiles;
use Orbel\Console\Output;
use Orbel\Data\Plural;
use Orbel\Filesystem\Folders;
use RuntimeException;

/**
 * What every generator writes for the longest names that `ClassName` takes, 40 characters of one word or of many,
 * with the path of `make:api` in snake_case, a resource of 30 fields, and domains of some actions only, in a project
 * whose `routes/v1.php` holds as many routes as a function can: the rules of `orbel check` find nothing.
 */
final class GeneratedProject
{
    private const array NAMES = [
        'InternationalShippingContainerLabelPrint',
        'A1B1C1D1E1F1G1H1I1J1K1L1M1N1O1P1Q1R1S1T1',
        'AAbAAbAAbAAbAAbAAbAAbAAbAAbAAbAAbAAbAAbA',
        'AAbAAbAAbAAbAAbAAbAAbAAbAAbAAbAAbAAbAAbX',
    ];

    private const array KINDS = ['controller', 'middleware', 'command', 'test'];

    /** A routes file at the limit of its function, 8 statements: a generator that added one would be refused. */
    private const string FULL_ROUTES = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n"
        . "    \$router->get('/a', static fn(): array => []);\n    \$router->get('/b', static fn(): array => []);\n"
        . "    \$router->get('/c', static fn(): array => []);\n    \$router->get('/d', static fn(): array => []);\n"
        . "    \$router->get('/e', static fn(): array => []);\n    \$router->get('/f', static fn(): array => []);\n"
        . "    \$router->get('/g', static fn(): array => []);\n    \$router->get('/h', static fn(): array => []);\n"
        . "};\n";

    /**
     * Writes the project in a temporary folder, gives the path of each of its files to the check, then removes it.
     *
     * @param Closure(list<string>): void $check
     */
    public static function check(Closure $check): void
    {
        $path = sys_get_temp_dir() . '/orbel-generated-' . bin2hex(random_bytes(4));

        try {
            self::writeAll($path);
            $check(array_map(static fn(string $file): string => $path . '/' . $file, Folders::files($path)));
        } finally {
            Folders::remove($path);
        }
    }

    private static function writeAll(string $path): void
    {
        mkdir($path . '/routes', 0o777, true);
        file_put_contents($path . '/routes/v1.php', self::FULL_ROUTES);
        copy(__DIR__ . '/Make/phpstan.neon.dist', $path . '/phpstan.neon.dist');
        self::writeMaps($path);

        foreach (self::NAMES as $name) {
            self::write($path, $name);
        }

        self::writeSomeActions($path);
    }

    /**
     * The map of the modules of the project of each kind of `make:*`.
     */
    private static function writeMaps(string $path): void
    {
        foreach (self::KINDS as $kind) {
            Folders::create($path . '/' . $kind, Folders::PROJECT_FOLDER);
            copy(__DIR__ . '/Make/phpstan.neon.dist', $path . '/' . $kind . '/phpstan.neon.dist');
        }
    }

    /**
     * Domains that serve some of the actions only.
     */
    private static function writeSomeActions(string $path): void
    {
        new DomainFiles($path, ['store', 'index'])->write('Listing', ['title' => 'required|string'], '/listings', 1);
        new DomainFiles($path, ['store'])->write('Signup', ['email' => 'required|email'], '/signups', 1);
        $rental = new DomainFiles($path, ['store', 'update', 'destroy']);
        $rental->write('Rental', ['title' => 'required|string'], '/rentals', 1);
    }

    /**
     * @throws RuntimeException when no stream in memory opens
     */
    private static function write(string $path, string $name): void
    {
        $fields = array_map(static fn(int $field): string => 'international_field_' . $field, range(1, 30));
        $rules = array_fill_keys($fields, 'required|string|max:80|in:first_value,second_value,third_value');
        new DomainFiles($path, ActionStubs::ALL)->write($name, $rules, '/' . Plural::table($name), 1);
        $stream = fopen('php://memory', 'w+');
        $output = new Output($stream === false ? throw new RuntimeException('No stream in memory.') : $stream);

        // Another name of the same length: the domain has the test of its own name already.
        foreach (self::KINDS as $kind) {
            new MakeCommand($path . '/' . $kind, $kind)->run(Arguments::parse(['B' . substr($name, 1)]), $output);
        }
    }
}
