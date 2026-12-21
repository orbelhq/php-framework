<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Closure;
use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ResourceRoutes;
use Orbel\Console\Stub;
use Orbel\Data\Plural;
use Orbel\Foundation\AppLoader;
use Orbel\Routing\Route;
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
        $rules = $eject ? $this->resourceRules($name) : self::rules(array_slice($arguments->positional, 1));
        $files = $this->write($name, $rules);
        // An ejected resource keeps its path, which is its table: `$router->resource('order_items', ...)`.
        $routes = implode("\n\n", ResourceRoutes::of($name, $rules, $eject ? '/' . Plural::table($name) : null));
        $output->result($arguments, ['files' => $files, 'routes' => $routes], self::text($files, $routes, $eject));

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
     * The files created, then the routes to add or, for `--eject`, to put in place of `$router->resource()`.
     *
     * @param list<string> $files
     */
    private static function text(array $files, string $routes, bool $eject): string
    {
        $next = $eject
            ? 'Replace the $router->resource() line of the routes file with:'
            : 'Add the routes to the function of a routes file, such as routes/v1.php:';

        return implode(PHP_EOL, ['Created: ' . implode(', ', $files), $next, '', $routes]);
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
     * The rules of the `$router->resource()` that stores the model, such as `products` for `Product`.
     *
     * @return array<string, string>
     */
    private function resourceRules(string $name): array
    {
        $path = '/' . Plural::table($name);
        $routes = new AppLoader($this->basePath)->load()->router->routes;
        $store = array_find($routes, static fn(Route $route): bool => self::stores($route, $path));
        $message = "No \$router->resource('%s', ...) with a store action in the routes.";

        return $store->rules ?? throw new RuntimeException(sprintf($message, substr($path, 1)));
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
     * resource and controller in `Interface/`.
     *
     * @param array<string, string> $rules field => validation rules of the creation
     *
     * @return list<string> the files created, relative to the project
     *
     * @throws RuntimeException when one of the files already exists
     * @throws InvalidArgumentException when a field name is not a plain identifier, or is `id`, which every model has
     */
    public function write(string $name, array $rules): array
    {
        self::assertFields(array_keys($rules));
        $values = self::values($name, $rules);
        $path = static fn(string $file): string => sprintf('src/%1$s/' . $file . '.php', Plural::of($name), $name);
        $files = array_map(static fn(string $stub): string => Stub::render($stub, $values), array_keys(self::FILES));

        return Stub::create($this->basePath, array_combine(array_map($path, self::FILES), $files));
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
     * The constructor properties of the model: the required fields first, then the optional ones.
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
        $property = $required ? "        public %s $%s,\n" : "        public ?%s $%s = null,\n";

        return sprintf(self::listType($type, $required) . $property, $type, $field);
    }

    /**
     * The `@var` of a list property, which PHPStan needs; nothing for another type.
     */
    private static function listType(string $type, bool $required): string
    {
        return $type === 'array' ? '        /** @var array<mixed>' . ($required ? '' : '|null') . " */\n" : '';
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
