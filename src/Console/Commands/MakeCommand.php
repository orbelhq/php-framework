<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Data\Plural;
use Override;
use RuntimeException;

/**
 * `orbel make:controller`, `make:middleware`, `make:command` and `make:test`: one class from a stub, at its place.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeCommand implements Command
{
    private const array KINDS = [
        'controller' => [
            'stub' => 'empty-controller',
            'file' => 'src/{{plural}}/{{name}}Controller.php',
            'description' => 'Create a controller in its domain: orbel make:controller Order',
            'next' => 'Add its methods, each returning a resource, and their routes in routes/v1.php.',
        ],
        'middleware' => [
            'stub' => 'middleware',
            'file' => 'src/Http/{{name}}.php',
            'description' => 'Create a PSR-15 middleware in src/Http: orbel make:middleware RequireAdmin',
            'next' => 'Add it to a route with ->middleware(...) or to every route with $app->middleware(...).',
        ],
        'command' => [
            'stub' => 'command',
            'file' => 'src/Console/{{name}}Command.php',
            'description' => 'Create a project command: orbel make:command SendReport',
            'next' => 'List App\Console\{{name}}Command in composer.json, under extra.orbel.commands.',
        ],
        'test' => [
            'stub' => 'test',
            'file' => 'tests/Feature/{{plural}}Test.php',
            'description' => 'Create the HTTP test of a domain: orbel make:test Order',
            'next' => 'It fails until GET /v1/{{route}} exists: write the cases of each endpoint.',
        ],
    ];

    /**
     * @param 'controller'|'middleware'|'command'|'test' $kind
     */
    public function __construct(private string $basePath, private string $kind) {}

    #[Override]
    public function name(): string
    {
        return 'make:' . $this->kind;
    }

    #[Override]
    public function description(): string
    {
        return self::KINDS[$this->kind]['description'];
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            throw new InvalidArgumentException('Give a name in PascalCase: orbel ' . $this->description());
        }

        $kind = self::KINDS[$this->kind];
        $values = self::values($name);
        $file = strtr($kind['file'], $values);
        $stub = (string) file_get_contents(dirname(__DIR__) . '/Stubs/' . $kind['stub'] . '.stub');
        $this->write($file, strtr($stub, $values));
        $next = strtr($kind['next'], $values);
        $output->result($arguments, ['files' => [$file], 'next' => $next], 'Created: ' . $file . PHP_EOL . $next);

        return 0;
    }

    private function write(string $file, string $contents): void
    {
        $path = $this->basePath . '/' . $file;

        if (is_file($path)) {
            throw new RuntimeException(sprintf('%s already exists.', $file));
        }

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }

        file_put_contents($path, $contents);
    }

    /**
     * @return array<string, string>
     */
    private static function values(string $name): array
    {
        $kebab = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));

        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{lowerPlural}}' => Plural::table($name),
            '{{route}}' => Plural::route($name),
            '{{command}}' => $kebab,
        ];
    }
}
