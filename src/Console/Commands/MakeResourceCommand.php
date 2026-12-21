<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Closure;
use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\Stub;
use Orbel\Data\Plural;
use Orbel\Foundation\AppLoader;
use Orbel\Routing\Route;
use Orbel\Validation\Rule;
use Override;
use RuntimeException;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeResourceCommand implements Command
{
    private const array TYPES = ['string' => 'string', 'int' => 'integer', 'float' => 'numeric', 'bool' => 'boolean'];

    private const array PHP_TYPES = ['integer' => 'int', 'numeric' => 'float', 'boolean' => 'bool', 'array' => 'array'];

    private const array FILES = [
        'model' => '',
        'repository' => 'Repository',
        'resource' => 'Resource',
        'controller' => 'Controller',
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
        $name = $arguments->first() ?? '';

        if (preg_match('/^[A-Z][A-Za-z0-9]*\z/', $name) !== 1) {
            throw new InvalidArgumentException(
                'Give a model name in PascalCase: orbel make:resource Product name:string',
            );
        }

        $eject = $arguments->has('eject');
        $rules = $eject ? $this->resourceRules($name) : self::rules(array_slice($arguments->positional, 1));
        $files = $this->write($name, $rules);
        // An ejected resource keeps its path, which is its table: `$router->resource('order_items', ...)`.
        $routes = implode("\n\n", self::routes($name, $rules, $eject ? '/' . Plural::table($name) : null));

        if ($arguments->json()) {
            $output->json(['files' => $files, 'routes' => $routes]);

            return 0;
        }

        $output->line('Created: ' . implode(', ', $files));
        $output->line($eject
            ? 'Replace the $router->resource() line of the routes file with:'
            : 'Add the routes to the function of a routes file, such as routes/v1.php:');
        $output->line();
        $output->line($routes);

        return 0;
    }

    /**
     * @param list<string> $definitions such as `price:float`
     *
     * @return array<string, string> field => validation rules
     */
    private static function rules(array $definitions): array
    {
        $rules = [];

        foreach ($definitions as $definition) {
            [$field, $type] = array_pad(explode(':', $definition, 2), 2, 'string');

            if (preg_match('/^[a-z][a-z0-9_]*\z/', $field) !== 1 || !isset(self::TYPES[$type])) {
                $message = 'Invalid field "%s": use name:string, name:int, name:float or name:bool.';

                throw new InvalidArgumentException(sprintf($message, $definition));
            }
            $rules[$field] = 'required|' . self::TYPES[$type];
        }

        return $rules;
    }

    /**
     * The rules of the `$router->resource()` that stores the model, such as `products` for `Product`.
     *
     * @return array<string, string>
     */
    private function resourceRules(string $name): array
    {
        $path = '/' . Plural::table($name);
        $store = array_find(
            new AppLoader($this->basePath)->load()->router->routes,
            static fn(Route $route): bool => $route->method === 'POST'
                && $route->handler instanceof Closure
                && str_ends_with($route->path, $path),
        );

        if ($store !== null) {
            return $store->rules;
        }

        $message = "No \$router->resource('%s', ...) with a store action in the routes.";

        throw new RuntimeException(sprintf($message, substr($path, 1)));
    }

    /**
     * Writes the model, repository, resource and controller of a domain, such as `src/Products/`.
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
        $directory = 'src/' . Plural::of($name);
        $values = self::values($name, $rules);
        $files = [];

        foreach (self::FILES as $stub => $suffix) {
            $files[sprintf('%s/%s%s.php', $directory, $name, $suffix)] = Stub::render($stub, $values);
        }

        return Stub::create($this->basePath, $files);
    }

    /**
     * @param list<array-key> $fields
     */
    private static function assertFields(array $fields): void
    {
        foreach ($fields as $field) {
            if (preg_match('/^[a-z_][a-z0-9_]*\z/i', (string) $field) !== 1 || strtolower((string) $field) === 'id') {
                throw new InvalidArgumentException(sprintf('"%s" cannot be a field of a model.', $field));
            }
        }
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     */
    private static function values(string $name, array $rules): array
    {
        $variable = lcfirst($name);
        $properties = ['', ''];
        $resourceFields = '';

        foreach ($rules as $field => $rule) {
            $parts = explode('|', $rule);
            $type = self::phpType($parts);
            $required = in_array('required', $parts, true);
            $property = $required ? "        public %s $%s,\n" : "        public ?%s $%s = null,\n";
            $list = '        /** @var array<mixed>' . ($required ? '' : '|null') . " */\n";
            $property = $type === 'array' ? $list . $property : $property;
            $properties[$required ? 0 : 1] .= sprintf($property, $type, $field);
            $resourceFields .= sprintf("            '%s' => \$this->%s,\n", $field, $field);
        }

        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{lower}}' => Plural::words($name, ' '),
            '{{lowerPlural}}' => Plural::table($name),
            '{{variable}}' => $variable,
            '{{variablePlural}}' => Plural::of($variable),
            '{{properties}}' => implode('', $properties),
            '{{fields}}' => $resourceFields,
        ];
    }

    /**
     * @param list<string> $rules such as `['required', 'integer']`
     */
    private static function phpType(array $rules): string
    {
        $isRule = static fn(string $type, string $rule): bool => in_array($rule, $rules, true);

        return array_find(self::PHP_TYPES, $isRule) ?? 'string';
    }

    /**
     * The `use` line of the controller and the five routes of a domain, written like the skeleton's.
     *
     * @param array<string, string> $rules
     * @param ?string $path such as `/order_items`, by default the plural of the model in kebab-case: `/order-items`
     *
     * @return array{string, string}
     */
    public static function routes(string $name, array $rules, ?string $path = null): array
    {
        $path ??= '/' . Plural::route($name);
        $one = Plural::words($name, ' ');
        $a = in_array($one[0], ['a', 'e', 'i', 'o'], true) ? 'an' : 'a';
        $route = static fn(string $method, string $uri, string $action, string $summary): string => sprintf(
            "    \$router->%s('%s', [%sController::class, '%s'])\n        ->summary('%s')",
            $method,
            $uri,
            $name,
            $action,
            $summary,
        );

        return [sprintf('use App\\%s\\%sController;', Plural::of($name), $name), implode("\n\n", [
            $route('get', $path, 'index', 'List the ' . Plural::of($one)) . self::export(Rule::filters($rules)),
            $route('get', $path . '/{id}', 'show', "Show {$a} {$one}") . ';',
            $route('post', $path, 'store', "Create {$a} {$one}") . self::export($rules),
            $route('patch', $path . '/{id}', 'update', "Change {$a} {$one}") . self::export(Rule::optional($rules)),
            $route('delete', $path . '/{id}', 'destroy', "Delete {$a} {$one}") . ';',
        ])];
    }

    /**
     * @param array<string, string> $rules
     */
    private static function export(array $rules): string
    {
        if ($rules === []) {
            return ';';
        }

        $entry = static fn(string $field, string $rule): string
            => var_export($field, true) . ' => ' . var_export($rule, true);
        $entries = array_map($entry, array_keys($rules), $rules);
        $line = '        ->rules([' . implode(', ', $entries) . ']);';
        $lines = "        ->rules([\n            " . implode(",\n            ", $entries) . ",\n        ]);";

        return "\n" . (strlen($line) <= 120 ? $line : $lines);
    }
}
