<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Data\Plural;
use Orbel\Validation\ListRules;
use RuntimeException;

/**
 * The files of a new domain, for `make:resource` and `make:api`: its façade, its four layers and its test, with
 * only the actions it serves, its line in `routes/api.php` and its module in `phpstan.neon.dist`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class DomainFiles
{
    private const array PHP_TYPES = ['integer' => 'int', 'numeric' => 'float', 'boolean' => 'bool', 'array' => 'array'];

    /** The path of each file of a domain, after `src/{plural}/`: `%1$s` is the plural, `%2$s` the model. */
    private const array FILES = [
        'facade' => '%1$s',
        'controller' => 'Interface/%2$sController',
        'routes' => 'Interface/%2$sRoutes',
        'resource' => 'Interface/%2$sResource',
        'service' => 'Application/%2$sService',
        'model' => 'Domain/%2$s',
        'repository' => 'Infrastructure/%2$sRepository',
    ];

    /**
     * @param list<string> $actions the actions of the domain, among {@see ActionStubs::ALL}
     */
    public function __construct(private string $basePath, private array $actions) {}

    /**
     * Writes the façade of a domain, such as `src/Products/`, its four layers: its controller, routes and resource in
     * `Interface/`, its use cases in `Application/`, its model in `Domain/`, its repository in `Infrastructure/`; its
     * test, `tests/Feature/ProductsTest.php`; then lists it in the version, in `routes/api.php`, and as a module that
     * uses no other one, in `phpstan.neon.dist`.
     *
     * @param array<string, string> $rules field => validation rules of the creation
     * @param string $path the path of its routes, such as `/order-lines`
     *
     * @return list<string> the files written, relative to the project
     *
     * @throws RuntimeException when a file of the domain or its test already exists, or `routes/api.php` or
     *     `phpstan.neon.dist` cannot list it, before any file is written
     * @throws InvalidArgumentException when a field name is not a plain identifier, holds a vague word, or is `id`,
     *     which every model has
     */
    public function write(string $name, array $rules, string $path, int $version): array
    {
        $values = $this->placeholders($name, $rules, $path, $version);
        $render = static fn(string $stub): string => Stub::render($stub, $values);
        $files = [...self::layers($name, $render), self::testFile($name) => $render('domain-test')];
        $routes = new ApiRoutes($this->basePath);
        $modules = new ModuleList($this->basePath);
        $listed = $routes->with(Plural::of($name), $version);
        $map = $modules->with(Plural::of($name));

        return [...Stub::create($this->basePath, $files), $routes->write($listed), ...$modules->write($map)];
    }

    /**
     * The façade and the layers of a domain, rendered.
     *
     * @param Closure(string): string $render
     *
     * @return array<string, string> file => contents
     */
    private static function layers(string $name, Closure $render): array
    {
        $file = static fn(string $file): string => sprintf('src/%1$s/' . $file . '.php', Plural::of($name), $name);

        return array_combine(array_map($file, self::FILES), array_map($render, array_keys(self::FILES)));
    }

    /**
     * @throws RuntimeException when the test of the domain already exists, or `routes/api.php` cannot list the domain
     */
    public static function assertWritable(string $basePath, string $name, int $version): void
    {
        $test = self::testFile($name);

        if (is_file($basePath . '/' . $test)) {
            throw new RuntimeException(sprintf('%s already exists.', $test));
        }

        new ApiRoutes($basePath)->with(Plural::of($name), $version);
    }

    private static function testFile(string $name): string
    {
        return sprintf('tests/Feature/%sTest.php', Plural::of($name));
    }

    /**
     * The placeholders of the stubs: those of the domain, then those of its actions, which render with the first.
     *
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException when a field cannot be one of a model
     */
    private function placeholders(string $name, array $rules, string $path, int $version): array
    {
        $fields = ListRules::top($rules);
        self::assertFields(array_keys($fields));
        $routes = ResourceRoutes::values($name, $rules, $path);
        $domain = [...self::values($name, $fields), ...$routes, '{{version}}' => (string) $version];

        return [...$domain, ...ActionStubs::values($this->actions, $domain)];
    }

    /**
     * @param list<array-key> $fields
     */
    private static function assertFields(array $fields): void
    {
        $problems = array_map(static fn(int|string $field): ?string => FieldName::problem((string) $field), $fields);
        $first = array_find_key($problems, static fn(?string $problem): bool => $problem !== null);

        if ($first !== null) {
            $message = sprintf('"%s" cannot be a field of a model: it %s.', $fields[$first], $problems[$first]);

            throw new InvalidArgumentException($message);
        }
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     */
    private static function values(string $name, array $rules): array
    {
        $line = static fn(string $field): string => sprintf("        '%s',\n", $field);
        $isRefused = array_any($rules, self::isRequired(...));

        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{lower}}' => Plural::words($name, ' '),
            '{{lowerPlural}}' => Plural::table($name),
            '{{emptyAnswer}}' => $isRefused ? 'Refused' : 'Created',
            '{{emptyAssertion}}' => $isRefused ? 'Unprocessable' : 'Created',
            '{{properties}}' => self::properties($rules),
            '{{fields}}' => implode('', array_map($line, array_keys($rules))),
        ];
    }

    /**
     * The properties of the model: the required fields first, then the optional ones, which allow null.
     *
     * @param array<string, string> $rules
     */
    private static function properties(array $rules): string
    {
        $required = array_filter($rules, self::isRequired(...));
        $ordered = $required + $rules;

        return implode('', array_map(self::property(...), array_keys($ordered), $ordered));
    }

    private static function isRequired(string $rule): bool
    {
        return in_array('required', explode('|', $rule), true);
    }

    private static function property(string $field, string $rule): string
    {
        $parts = explode('|', $rule);
        $type = self::phpType($parts);
        $required = in_array('required', $parts, true);
        $property = $required ? "    public %s $%s;\n" : "    public ?%s $%s;\n";

        return "\n" . sprintf(self::listType($type, $required) . $property, $type, $field);
    }

    /**
     * The `@var` of a list property, which PHPStan needs; nothing for another type.
     */
    private static function listType(string $type, bool $required): string
    {
        return $type === 'array' ? '    /** @var array<mixed>' . ($required ? '' : '|null') . " */\n" : '';
    }

    /**
     * @param list<string> $rules such as `['required', 'integer']`
     */
    private static function phpType(array $rules): string
    {
        $isRule = static fn(string $type, string $rule): bool => in_array($rule, $rules, true);

        return array_find(self::PHP_TYPES, $isRule) ?? 'string';
    }
}
