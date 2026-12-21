<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use JsonException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ResourceRoutes;
use Orbel\Console\SafeSchema;
use Orbel\Data\Plural;
use Orbel\Filesystem\Files;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Orbel\Routing\SchemaRules;
use Override;
use RuntimeException;

/**
 * Design first: turns the resources of an OpenAPI document into domains and routes. Each `POST /v1/products`
 * with a JSON body becomes `src/Products/` (model, repository, resource, controller) and its five routes in
 * `routes/v1.php`, with the rules of the body. An existing domain is left as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeApiCommand implements Command
{
    private const string ROUTES = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n};\n";

    private const string PATH = '#^/v(\d+)/([a-z][a-z0-9_]*s)\z#';

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make:api';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the domains and routes of an OpenAPI document: orbel make:api openapi.json';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $file = $arguments->first() ?? 'openapi.json';
        $path = str_starts_with($file, '/') ? $file : $this->basePath . '/' . $file;
        $resources = self::resources(self::document($path, $file));
        $result = array_reduce($resources, $this->generate(...), ['created' => [], 'skipped' => []]);
        $output->result($arguments, $result, self::summary($result));

        return 0;
    }

    /**
     * Writes the domain and the routes of a resource, unless its domain is already there.
     *
     * @param array{created: list<string>, skipped: list<string>} $result
     * @param array{int, string, array<string, string>, string} $resource
     *
     * @return array{created: list<string>, skipped: list<string>}
     */
    private function generate(array $result, array $resource): array
    {
        $name = $resource[1];

        if (is_dir(sprintf('%s/src/%s', $this->basePath, Plural::of($name)))) {
            $result['skipped'][] = $name;

            return $result;
        }

        $this->write(...$resource);
        $result['created'][] = $name;

        return $result;
    }

    /**
     * @param array<string, string> $rules
     */
    private function write(int $version, string $name, array $rules, string $uri): void
    {
        $routesFile = sprintf('%s/routes/v%d.php', $this->basePath, $version);
        $routes = self::withRoutes($routesFile, $version, ...ResourceRoutes::of($name, $rules, $uri));
        new MakeResourceCommand($this->basePath)->write($name, $rules);
        Files::write($routesFile, $routes);
    }

    /**
     * @param array{created: list<string>, skipped: list<string>} $result
     */
    private static function summary(array $result): string
    {
        $text = sprintf('Created: %s', $result['created'] === [] ? 'nothing' : implode(', ', $result['created']));

        $skipped = implode(', ', $result['skipped']);

        return $text . ($skipped === '' ? '' : sprintf(' (already there: %s)', $skipped));
    }

    /**
     * @param array<mixed> $document
     *
     * @return list<array{int, string, array<string, string>, string}> version, model name, rules and path of each
     *     resource, the path as the document writes it without its version: `/order_items`
     */
    private static function resources(array $document): array
    {
        $paths = self::arrayAt($document, 'paths');

        return array_merge([], ...array_map(self::resource(...), array_keys($paths), $paths));
    }

    /**
     * The resource of a path whose POST takes a JSON body, none for another path.
     *
     * @return list<array{int, string, array<string, string>, string}>
     */
    private static function resource(int|string $path, mixed $operations): array
    {
        $schema = self::dig($operations, ['post', 'requestBody', 'content', 'application/json', 'schema']);
        $matched = preg_match(self::PATH, (string) $path, $match) === 1;

        return $matched && is_array($schema) ? [self::described((string) $path, $match[1], $match[2], $schema)] : [];
    }

    /**
     * @param array<array-key, mixed> $schema
     *
     * @return array{int, string, array<string, string>, string}
     */
    private static function described(string $path, string $version, string $plural, array $schema): array
    {
        $name = str_replace(' ', '', ucwords(str_replace('_', ' ', Plural::singular($plural))));

        return [(int) $version, $name, SchemaRules::of(SafeSchema::checked($path, $schema)), '/' . $plural];
    }

    /**
     * @return array<mixed>
     */
    private static function document(string $path, string $file): array
    {
        $contents = Files::read($path);

        if ($contents === null) {
            throw new InvalidArgumentException(sprintf('No OpenAPI document at "%s" (JSON).', $file));
        }

        try {
            return Json::decode($contents);
        } catch (JsonException $error) {
            throw new InvalidArgumentException(
                sprintf('"%s" is not an OpenAPI document in JSON: %s.', $file, $error->getMessage()),
            );
        }
    }

    /**
     * @param list<string> $keys
     */
    private static function dig(mixed $value, array $keys): mixed
    {
        $step = static fn(mixed $value, string $key): mixed => is_array($value) ? $value[$key] ?? null : null;

        return array_reduce($keys, $step, $value);
    }

    /**
     * The array at the key of a JSON object, empty when there is none.
     *
     * @return array<array-key, mixed>
     */
    private static function arrayAt(mixed $value, string $key): array
    {
        $found = self::dig($value, [$key]);

        return is_array($found) ? $found : [];
    }

    /**
     * The routes file with the routes at the end of its function, from the template when the version has none.
     */
    private static function withRoutes(string $file, int $version, string $use, string $routes): string
    {
        $body = self::body(rtrim(self::addUse(Files::read($file) ?? self::ROUTES, $use)), $version);

        return $body . (str_ends_with($body, '{') ? "\n" : "\n\n") . $routes . "\n};\n";
    }

    /**
     * The code of a routes file without the `};` that closes its function.
     *
     * @throws RuntimeException when the routes file does not end with the `};` of its function
     */
    private static function body(string $code, int $version): string
    {
        $message = sprintf('routes/v%d.php must end with the "};" of the function it returns.', $version);

        return str_ends_with($code, "\n};") ? rtrim(substr($code, 0, -3)) : throw new RuntimeException($message);
    }

    /**
     * Adds a `use` line to the block of imports, kept in alphabetical order.
     */
    private static function addUse(string $code, string $use): string
    {
        preg_match('/^(?:use [^;]+;\n)+/m', $code, $block, PREG_OFFSET_CAPTURE);
        $lines = [...explode("\n", trim($block[0][0] ?? '')), $use];
        sort($lines);
        $lines = array_filter($lines, static fn(string $line): bool => $line !== '');
        $imports = implode("\n", array_unique($lines)) . "\n";

        return isset($block[0]) ? substr_replace($code, $imports, $block[0][1], strlen($block[0][0])) : $code;
    }
}
