<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Database\Dialect;
use RuntimeException;

/**
 * Writes the domain of a resource, as the example `src/Users` is written: a flat folder with a file per role, the test
 * of its routes and the migration of its table.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ResourceFiles
{
    /** Each file of a domain in its folder, by its template: `%s` stands for the model, `%2$s` for its plural. */
    private const array ROLES = [
        'controller' => '%sController',
        'create' => 'Create%sParams',
        'update' => 'Update%sParams',
        'list' => 'List%2$sParams',
        'response' => '%sResponse',
        'service' => '%sService',
        'model' => '%s',
    ];

    private const string RULES = '/\b(Date|Email|ListOf|Max|Min|OneOf|Url|Uuid)\b(?=[(,\]])/';

    /**
     * @param Dialect $dialect that of the database of the project
     */
    public function __construct(private string $basePath, private Dialect $dialect) {}

    /**
     * @return list<string> the files written, by path from the project
     *
     * @throws RuntimeException when a file is already there, or `bootstrap/app.php` cannot open the version: nothing is
     *     then written
     */
    public function write(NewResource $resource): array
    {
        $names = $resource->names;
        $migration = NumberedFiles::Migrations->next($this->basePath, 'create_' . $names->table);
        $files = [
            ...self::domain($resource),
            $migration => new TableSql($this->dialect)->create($names->table, $resource->properties),
        ];

        $versions = new ApiVersions($this->basePath);
        // The file that opens the version is read first: when it cannot be written, nothing is.
        $opening = $resource->version > $versions->last() ? [$versions->opening($resource->version)] : [];

        return [
            ...ProjectFiles::create($this->basePath, $files),
            ...array_map($versions->write(...), $opening),
        ];
    }

    /**
     * What the project already has of the resource, its folder or its test; null when it has nothing.
     */
    public function present(ResourceNames $names): ?string
    {
        $paths = ['src/' . $names->plural, self::test($names)];

        return array_find($paths, fn(string $path): bool => file_exists($this->basePath . '/' . $path));
    }

    /**
     * @return array<string, string> the contents of each file, by its path
     */
    private static function domain(NewResource $resource): array
    {
        $names = $resource->names;
        $values = self::values($resource);
        $files = [self::test($names) => ProjectFiles::render('test', $values)];
        $roles = ['routes' => '%s' . $values['{{since}}'] . 'Routes', ...self::ROLES];

        foreach ($roles as $stub => $file) {
            $path = sprintf('src/%s/%s.php', $names->plural, sprintf($file, $names->model, $names->plural));
            $files[$path] = ProjectFiles::render($stub, $values);
        }

        return $files;
    }

    private static function test(ResourceNames $names): string
    {
        return sprintf('tests/Feature/%sTest.php', $names->plural);
    }

    /**
     * @return array<string, string> the value of each placeholder
     */
    private static function values(NewResource $resource): array
    {
        $params = self::each($resource, static fn(Property $property): string => $property->param());
        $stored = self::each($resource, static fn(Property $property): string => $property->stored());
        $shown = self::each($resource, static fn(Property $property): string => $property->shown());
        $date = str_contains($stored, 'DateTimeImmutable') ? "use DateTimeImmutable;\n" : '';

        return [
            '{{params}}' => $params,
            '{{stored}}' => $stored,
            '{{shown}}' => $shown,
            '{{date}}' => $date,
            '{{list}}' => str_contains($shown, '#[ListOf') ? "use Orbel\Validation\ListOf;\n" : '',
            '{{rules}}' => self::imports($params, 'Params'),
            '{{partialRules}}' => self::imports($params, 'Params', 'Partial'),
            '{{url}}' => $resource->path(),
            '{{since}}' => $resource->version === 1 ? '' : 'V' . $resource->version,
            ...self::nameValues($resource->names),
            ...self::sampleValues($resource),
        ];
    }

    /**
     * The imports of a class of params: the rules that its properties use, with the classes given.
     */
    private static function imports(string $params, string ...$classes): string
    {
        preg_match_all(self::RULES, $params, $rules);
        $names = array_unique([...$rules[1], ...$classes]);
        sort($names);

        return 'use Orbel\Validation\\' . implode(";\nuse Orbel\Validation\\", $names) . ";\n";
    }

    /**
     * The properties one after the other, with an empty line between them.
     *
     * @param Closure(Property): string $write
     */
    private static function each(NewResource $resource, Closure $write): string
    {
        return implode("\n", array_map($write, $resource->properties));
    }

    /**
     * @return array<string, string>
     */
    private static function nameValues(ResourceNames $names): array
    {
        return [
            '{{model}}' => $names->model,
            '{{plural}}' => $names->plural,
            '{{path}}' => $names->path,
            '{{table}}' => $names->table,
            '{{one}}' => $names->one,
            '{{many}}' => $names->many,
        ];
    }

    /**
     * The values of the test: a body, then a change of the first field that has another value.
     *
     * @return array<string, string>
     */
    private static function sampleValues(NewResource $resource): array
    {
        $lines = [];
        $samples = [];

        foreach ($resource->properties as $property) {
            $samples[$property->name] = new Samples($property->schema);
            $lines[] = sprintf("        '%s' => %s,\n", $property->name, $samples[$property->name]->first);
        }

        $changes = static fn(Samples $sample): bool => $sample->first !== $sample->second;
        $changed = array_find_key($samples, $changes) ?? $resource->properties[0]->name;

        return [
            '{{body}}' => implode('', $lines),
            '{{changed}}' => $changed,
            '{{change}}' => sprintf("'%s' => %s", $changed, $samples[$changed]->second),
            '{{wrong}}' => $samples[$changed]->first[0] === '[' ? "'text'" : '[]',
            // A change to the same value leaves the version of the resource as it was.
            '{{late}}' => $changes($samples[$changed]) ? '412' : '204',
        ];
    }
}
