<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ResourceRoutes;
use Orbel\Console\Stub;
use Orbel\Data\Plural;
use Orbel\Foundation\AppLoader;
use Orbel\Routing\Route;
use Orbel\Routing\RoutesFiles;
use Override;
use RuntimeException;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeResourceCommand implements Command
{
    private const array TYPES = ['string' => 'string', 'int' => 'integer', 'float' => 'numeric', 'bool' => 'boolean'];

    private const array PHP_TYPES = ['integer' => 'int', 'numeric' => 'float', 'boolean' => 'bool', 'array' => 'array'];

    /** The path of each file of a domain, after `src/{plural}/`: `%1$s` is the plural, `%2$s` the model. */
    private const array FILES = [
        'model' => '%2$s',
        'facade' => '%1$s',
        'repository' => 'Application/%2$sRepository',
        'resource' => 'Interface/%2$sResource',
        'controller' => 'Interface/%2$sController',
    ];

    private const string NEXT = 'Run orbel check, then add the tests of the routes.';

    private const string NEXT_EJECTED = 'Delete the $router->resource() line of its routes file: the application '
        . 'starts again once it is gone, and the new routes file replaces it. Copy that file to each other version '
        . 'that declares the resource.';

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make:resource';
    }

    #[Override]
    public function description(): string
    {
        return 'Create a domain: orbel make:resource Product name:string price:float '
            . '(--eject: from $router->resource())';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $name = self::modelName($arguments->first());
        $eject = $arguments->has('eject');
        [$rules, $version] = $eject ? $this->ejected($name) : $this->defined($arguments);
        $files = $this->write($name, $rules, self::path($name, $eject), $version);
        $output->files($arguments, 'Created', $files, $eject ? self::NEXT_EJECTED : self::NEXT);

        return 0;
    }

    private static function modelName(?string $name): string
    {
        $name ??= '';

        return preg_match('/^[A-Z][A-Za-z0-9]*\z/', $name) === 1
            ? $name
            : throw new InvalidArgumentException(
                'Give a model name in PascalCase: orbel make:resource Product name:string',
            );
    }

    /**
     * The path of the routes: an ejected resource keeps its own, which is its table: `/order_items` for
     * `$router->resource('order_items', ...)`.
     */
    private static function path(string $name, bool $eject): string
    {
        return '/' . ($eject ? Plural::table($name) : Plural::route($name));
    }

    /**
     * The last version of the API, whose routes get the new domain; 1 in a project with no routes yet.
     */
    private function lastVersion(): int
    {
        return array_key_last(RoutesFiles::in($this->basePath . '/routes')) ?? 1;
    }

    /**
     * @param list<string> $definitions such as `price:float`
     *
     * @return array<string, string> field => validation rules
     */
    private static function rules(array $definitions): array
    {
        return array_merge([], ...array_map(self::rule(...), $definitions));
    }

    /**
     * @return array<string, string> such as `['price' => 'required|numeric']` for `price:float`
     */
    private static function rule(string $definition): array
    {
        [$field, $type] = array_pad(explode(':', $definition, 2), 2, 'string');
        $rule = self::TYPES[$type] ?? self::invalid($definition);

        return preg_match('/^[a-z][a-z0-9_]*\z/', $field) === 1
            ? [$field => 'required|' . $rule]
            : self::invalid($definition);
    }

    private static function invalid(string $definition): never
    {
        $message = 'Invalid field "%s": use name:string, name:int, name:float or name:bool.';

        throw new InvalidArgumentException(sprintf($message, $definition));
    }

    /**
     * The rules of the fields of the command line, such as `price:float`, in the last version of the API.
     *
     * @return array{array<string, string>, int}
     */
    private function defined(Arguments $arguments): array
    {
        return [self::rules(array_slice($arguments->positional, 1)), $this->lastVersion()];
    }

    /**
     * The rules and the version of the `$router->resource()` that stores the model, such as `products` for
     * `Product`: its routes file replaces it in that version.
     *
     * @return array{array<string, string>, int}
     */
    private function ejected(string $name): array
    {
        $path = self::path($name, true);
        $routes = new AppLoader($this->basePath)->load()->router->routes;
        $message = sprintf("No \$router->resource('%s', ...) with a store action in the routes.", substr($path, 1));
        $store = array_find($routes, static fn(Route $route): bool => self::stores($route, $path))
            ?? throw new RuntimeException($message);
        $version = $store->version ?? throw new LogicException('A routes file declares its routes in its version.');
        $this->assertNoRoutesFile($name, $version);

        return [$store->rules, $version];
    }

    /**
     * The routes file of the domain in the version, such as `routes/v1/order-items.php` for `OrderItem`.
     */
    private static function routesFile(string $name, int $version): string
    {
        return sprintf('routes/v%d/%s.php', $version, Plural::route($name));
    }

    /**
     * @throws RuntimeException when the routes file of the domain exists, such as the file that declares the resource
     */
    private function assertNoRoutesFile(string $name, int $version): void
    {
        $file = self::routesFile($name, $version);

        if (is_file($this->basePath . '/' . $file)) {
            throw new RuntimeException(sprintf(
                '%s already exists: rename the routes file that declares the resource, then eject it again.',
                $file,
            ));
        }
    }

    /**
     * Whether the route is the store action of a `$router->resource()` at this path.
     */
    private static function stores(Route $route, string $path): bool
    {
        return $route->method === 'POST' && $route->handler instanceof Closure && str_ends_with($route->path, $path);
    }

    /**
     * Writes the model and the façade of a domain, such as `src/Products/`, its repository in `Application/`, its
     * resource and controller in `Interface/`, and its routes in `routes/v{n}/`, such as `routes/v1/products.php`.
     *
     * @param array<string, string> $rules field => validation rules of the creation
     * @param string $path the path of its routes, such as `/order-items`
     *
     * @return list<string> the files created, relative to the project
     *
     * @throws RuntimeException when one of the files already exists
     * @throws InvalidArgumentException when a field name is not a plain identifier, or is `id`, which every model has
     */
    public function write(string $name, array $rules, string $path, int $version): array
    {
        self::assertFields(array_keys($rules));
        $routes = self::routesFile($name, $version);
        $values = [...self::values($name, $rules), ...ResourceRoutes::values($name, $rules, $path)];
        $file = static fn(string $file): string => sprintf('src/%1$s/' . $file . '.php', Plural::of($name), $name);
        $stubs = [...array_combine(array_map($file, self::FILES), array_keys(self::FILES)), $routes => 'routes'];
        $render = static fn(string $stub): string => Stub::render($stub, $values);

        return Stub::create($this->basePath, array_map($render, $stubs));
    }

    /**
     * @param list<array-key> $fields
     */
    private static function assertFields(array $fields): void
    {
        $invalid = array_find($fields, static fn(int|string $field): bool => !self::isField((string) $field));

        if ($invalid !== null) {
            throw new InvalidArgumentException(sprintf('"%s" cannot be a field of a model.', $invalid));
        }
    }

    private static function isField(string $field): bool
    {
        return preg_match('/^[a-z_][a-z0-9_]*\z/i', $field) === 1 && strtolower($field) !== 'id';
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     */
    private static function values(string $name, array $rules): array
    {
        $variable = lcfirst($name);
        $line = static fn(string $field): string => sprintf("            '%s' => \$this->%s,\n", $field, $field);

        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{lower}}' => Plural::words($name, ' '),
            '{{lowerPlural}}' => Plural::table($name),
            '{{variable}}' => $variable,
            '{{variablePlural}}' => Plural::of($variable),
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
        $isRequired = static fn(string $rule): bool => in_array('required', explode('|', $rule), true);
        $required = array_filter($rules, $isRequired);
        $ordered = $required + $rules;

        return implode('', array_map(self::property(...), array_keys($ordered), $ordered));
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
