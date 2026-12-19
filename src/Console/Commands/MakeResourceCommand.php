<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Closure;
use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\AppLoader;
use RuntimeException;

final readonly class MakeResourceCommand implements Command
{
    private const TYPES = ['string' => 'string', 'int' => 'integer', 'float' => 'numeric', 'bool' => 'boolean'];

    private const PHP_TYPES = ['integer' => 'int', 'numeric' => 'float', 'boolean' => 'bool'];

    private const FILES = [
        'model' => '',
        'repository' => 'Repository',
        'resource' => 'Resource',
        'controller' => 'Controller',
    ];

    public function __construct(private string $basePath) {}

    public function name(): string
    {
        return 'make:resource';
    }

    public function description(): string
    {
        return 'Create a domain: orbel make:resource Product name:string price:float (--eject: from $router->resource())';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            throw new InvalidArgumentException('Give a model name in PascalCase: orbel make:resource Product name:string');
        }

        $eject = $arguments->has('eject');
        $rules = $eject ? $this->resourceRules($name) : self::rules(array_slice($arguments->positional, 1));
        $files = $this->write($name, $rules);
        $routes = self::routes($name, $rules);

        if ($arguments->json()) {
            $output->json(['files' => $files, 'routes' => $routes]);

            return 0;
        }

        $output->line('Created: ' . implode(', ', $files));
        $output->line($eject ? 'Replace the $router->resource() line of the routes file with:' : 'Add the routes to a routes file, such as routes/v1.php:');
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

            if (preg_match('/^[a-z][a-z0-9_]*$/', $field) !== 1 || !isset(self::TYPES[$type])) {
                throw new InvalidArgumentException(sprintf('Invalid field "%s": use name:string, name:int, name:float or name:bool.', $definition));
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
        $path = '/' . strtolower($name) . 's';

        foreach ((new AppLoader($this->basePath))->load()->router()->routes() as $route) {
            if ($route->method === 'POST' && $route->handler instanceof Closure && str_ends_with($route->path(), $path)) {
                return $route->getRules();
            }
        }

        throw new RuntimeException(sprintf("No \$router->resource('%s', ...) with a store action in the routes.", substr($path, 1)));
    }

    /**
     * @param array<string, string> $rules
     *
     * @return list<string> the files created, relative to the project
     */
    private function write(string $name, array $rules): array
    {
        $directory = sprintf('src/%ss', $name);
        $values = self::values($name, $rules);
        $created = [];

        foreach (self::FILES as $stub => $suffix) {
            $file = sprintf('%s/%s%s.php', $directory, $name, $suffix);
            $path = $this->basePath . '/' . $file;

            if (is_file($path)) {
                throw new RuntimeException(sprintf('%s already exists.', $file));
            }

            $template = (string) file_get_contents(dirname(__DIR__) . '/Stubs/' . $stub . '.stub');
            $created[$path] = strtr($template, $values);
        }

        if (!is_dir($this->basePath . '/' . $directory)) {
            mkdir($this->basePath . '/' . $directory, 0o777, true);
        }

        foreach ($created as $path => $contents) {
            file_put_contents($path, $contents);
        }

        return array_map(fn(string $path): string => substr($path, strlen($this->basePath) + 1), array_keys($created));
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
            $properties[$required ? 0 : 1] .= sprintf($required ? "        public %s $%s,\n" : "        public ?%s $%s = null,\n", $type, $field);
            $resourceFields .= sprintf("            '%s' => \$this->%s->%s,\n", $field, $variable, $field);
        }

        return [
            '{{name}}' => $name,
            '{{plural}}' => $name . 's',
            '{{lower}}' => strtolower($name),
            '{{lowerPlural}}' => strtolower($name) . 's',
            '{{variable}}' => $variable,
            '{{variablePlural}}' => $variable . 's',
            '{{properties}}' => implode('', $properties),
            '{{fields}}' => $resourceFields,
        ];
    }

    /**
     * @param list<string> $rules such as `['required', 'integer']`
     */
    private static function phpType(array $rules): string
    {
        foreach (self::PHP_TYPES as $rule => $type) {
            if (in_array($rule, $rules, true)) {
                return $type;
            }
        }

        return 'string';
    }

    /**
     * @param array<string, string> $rules
     */
    private static function routes(string $name, array $rules): string
    {
        $path = '/' . strtolower($name) . 's';
        $controller = sprintf('[%sController::class, ', $name);
        $optional = array_map(static fn(string $rule): string => implode('|', array_diff(explode('|', $rule), ['required'])), $rules);

        return implode("\n", [
            sprintf('use App\\%ss\\%sController;', $name, $name),
            '',
            sprintf("\$router->get('%s', %s'index']);", $path, $controller),
            sprintf("\$router->get('%s/{id:int}', %s'show']);", $path, $controller),
            sprintf("\$router->post('%s', %s'store'])\n    ->rules(%s);", $path, $controller, self::export($rules)),
            sprintf("\$router->patch('%s/{id:int}', %s'update'])\n    ->rules(%s);", $path, $controller, self::export($optional)),
            sprintf("\$router->delete('%s/{id:int}', %s'destroy']);", $path, $controller),
        ]);
    }

    /**
     * @param array<string, string> $rules
     */
    private static function export(array $rules): string
    {
        $items = array_map(static fn(string $field, string $rule): string => var_export($field, true) . ' => ' . var_export($rule, true), array_keys($rules), $rules);

        return '[' . implode(', ', $items) . ']';
    }
}
