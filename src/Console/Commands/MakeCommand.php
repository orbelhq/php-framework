<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\ClassName;
use Orbel\Console\Command;
use Orbel\Console\ModuleList;
use Orbel\Console\Output;
use Orbel\Console\Stub;
use Orbel\Data\Plural;
use Override;

/**
 * `orbel make:controller`, `make:middleware`, `make:command` and `make:test`: one class from a stub, at its place, and
 * its module in `phpstan.neon.dist` when the map does not list it yet.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeCommand implements Command
{
    private const array KINDS = [
        'controller' => [
            'stub' => 'empty-controller',
            'file' => 'src/{{plural}}/Interface/{{name}}Controller.php',
            'module' => '{{plural}}',
            'description' => 'Create a controller in its domain',
            'usage' => 'orbel make:controller Order',
            'next' => 'Add its methods, each returning a resource, and their routes in '
                . 'src/{{plural}}/Interface/{{name}}Routes.php.',
        ],
        'middleware' => [
            'stub' => 'middleware',
            'file' => 'src/Http/{{name}}.php',
            'module' => 'Http',
            'description' => 'Create a PSR-15 middleware in src/Http',
            'usage' => 'orbel make:middleware RequireAdmin',
            'next' => 'Add it to a route with ->middleware(...) or to every route with $app->middleware(...).',
        ],
        'command' => [
            'stub' => 'command',
            'file' => 'src/Console/{{name}}Command.php',
            'module' => 'Console',
            'description' => 'Create a project command',
            'usage' => 'orbel make:command SendReport',
            'next' => 'List App\Console\{{name}}Command in composer.json, under extra.orbel.commands.',
        ],
        'test' => [
            'stub' => 'test',
            'file' => 'tests/Feature/{{plural}}Test.php',
            'module' => null,
            'description' => 'Create the HTTP test of a domain',
            'usage' => 'orbel make:test Order',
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
        return self::KINDS[$this->kind]['description'] . ': ' . self::KINDS[$this->kind]['usage'];
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $kind = self::KINDS[$this->kind];
        $values = self::values(ClassName::of((string) $arguments->first(), $kind['usage']));
        $modules = new ModuleList($this->basePath);
        $map = $kind['module'] === null ? null : $modules->with(strtr($kind['module'], $values));
        $files = Stub::create($this->basePath, [strtr($kind['file'], $values) => Stub::render($kind['stub'], $values)]);
        $output->files($arguments, 'Created', [...$files, ...$modules->write($map)], strtr($kind['next'], $values));

        return 0;
    }

    /**
     * @return array<string, string>
     */
    private static function values(string $name): array
    {
        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{route}}' => Plural::route($name),
            '{{command}}' => Plural::words($name, '-'),
        ];
    }
}
