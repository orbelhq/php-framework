<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use RuntimeException;

final readonly class MakeResourceCommand implements Command
{
    private const TYPES = ['string' => 'string', 'int' => 'integer', 'float' => 'numeric', 'bool' => 'boolean'];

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
        return 'Create a domain: orbel make:resource Product name:string price:float';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            throw new InvalidArgumentException('Give a model name in PascalCase: orbel make:resource Product name:string');
        }

        $fields = self::fields(array_slice($arguments->positional, 1));
        $files = $this->write($name, $fields);
        $routes = self::routes($name, $fields);

        if ($arguments->json()) {
            $output->json(['files' => $files, 'routes' => $routes]);

            return 0;
        }

        $output->line('Created: ' . implode(', ', $files));
        $output->line('Add the routes to a routes file, such as routes/v1.php:');
        $output->line();
        $output->line($routes);

        return 0;
    }

    /**
     * @param list<string> $definitions such as `price:float`
     *
     * @return array<string, string> field => PHP type
     */
    private static function fields(array $definitions): array
    {
        $fields = [];

        foreach ($definitions as $definition) {
            [$field, $type] = array_pad(explode(':', $definition, 2), 2, 'string');

            if (preg_match('/^[a-z][a-z0-9_]*$/', $field) !== 1 || !isset(self::TYPES[$type])) {
                throw new InvalidArgumentException(sprintf('Invalid field "%s": use name:string, name:int, name:float or name:bool.', $definition));
            }
            $fields[$field] = $type;
        }

        return $fields;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<string> the files created, relative to the project
     */
    private function write(string $name, array $fields): array
    {
        $directory = sprintf('src/%ss', $name);
        $values = self::values($name, $fields);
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
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    private static function values(string $name, array $fields): array
    {
        $variable = lcfirst($name);
        $properties = '';
        $resourceFields = '';

        foreach ($fields as $field => $type) {
            $properties .= sprintf("        public %s $%s,\n", $type, $field);
            $resourceFields .= sprintf("            '%s' => \$this->%s->%s,\n", $field, $variable, $field);
        }

        return [
            '{{name}}' => $name,
            '{{plural}}' => $name . 's',
            '{{lower}}' => strtolower($name),
            '{{lowerPlural}}' => strtolower($name) . 's',
            '{{variable}}' => $variable,
            '{{variablePlural}}' => $variable . 's',
            '{{properties}}' => $properties,
            '{{fields}}' => $resourceFields,
        ];
    }

    /**
     * @param array<string, string> $fields
     */
    private static function routes(string $name, array $fields): string
    {
        $path = '/' . strtolower($name) . 's';
        $rules = array_map(static fn(string $field, string $type): string => sprintf("'%s' => 'required|%s'", $field, self::TYPES[$type]), array_keys($fields), $fields);
        $controller = sprintf('[%sController::class, ', $name);

        return implode("\n", [
            sprintf('use App\\%ss\\%sController;', $name, $name),
            '',
            sprintf("\$router->get('%s', %s'index']);", $path, $controller),
            sprintf("\$router->get('%s/{id:int}', %s'show']);", $path, $controller),
            sprintf("\$router->post('%s', %s'store'])\n    ->rules([%s]);", $path, $controller, implode(', ', $rules)),
            sprintf("\$router->delete('%s/{id:int}', %s'destroy']);", $path, $controller),
        ]);
    }
}
