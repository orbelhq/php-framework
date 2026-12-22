<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\Stub;
use Orbel\Data\Plural;
use Override;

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
        $kind = self::KINDS[$this->kind];
        $values = self::values($this->className($arguments));
        $files = Stub::create($this->basePath, [strtr($kind['file'], $values) => Stub::render($kind['stub'], $values)]);
        $output->files($arguments, 'Created', $files, strtr($kind['next'], $values));

        return 0;
    }

    private function className(Arguments $arguments): string
    {
        $name = $arguments->first() ?? '';

        return preg_match('/^[A-Z][A-Za-z0-9]*\z/', $name) === 1
            ? $name
            : throw new InvalidArgumentException('Give a name in PascalCase: orbel ' . $this->description());
    }

    /**
     * @return array<string, string>
     */
    private static function values(string $name): array
    {
        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{lowerPlural}}' => Plural::table($name),
            '{{route}}' => Plural::route($name),
            '{{command}}' => Plural::words($name, '-'),
        ];
    }
}
