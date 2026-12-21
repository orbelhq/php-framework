<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * The code of a project file that returns its function, as the skeleton writes it.
 */
final class ProjectFile
{
    /**
     * A `routes/v{n}.php` file whose function runs these statements on `$router`.
     */
    public static function routes(string ...$statements): string
    {
        return self::function('Orbel\Routing\Router', 'Router $router', $statements);
    }

    /**
     * A `database/seeds/*.php` file whose function runs these statements on `$seed`.
     */
    public static function seed(string ...$statements): string
    {
        return self::function('Orbel\Data\Seeder', 'Seeder $seed', $statements);
    }

    /**
     * A `config/*.php` file whose function returns this array, written with `$env`.
     */
    public static function config(string $array): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Config\\Env;\n\n"
            . "return static fn(Env \$env): array => {$array};\n";
    }

    /**
     * @param array<string> $statements
     */
    private static function function(string $class, string $parameter, array $statements): string
    {
        $body = implode('', array_map(static fn(string $line): string => "    {$line}\n", $statements));

        return "<?php\n\ndeclare(strict_types=1);\n\nuse {$class};\n\n"
            . "return static function ({$parameter}): void {\n{$body}};\n";
    }
}
