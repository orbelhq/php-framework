<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use JsonException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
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

    /**
     * A field name that can be written as a PHP property and an array key, never as code.
     */
    private const string FIELD = '/^[a-z_][a-z0-9_]*\z/i';

    /**
     * An enum value cannot hold what separates rules (`|`) or values (`,`), nor a control character.
     */
    private const string ENUM_VALUE = '/^[^|,\x00-\x1f\x7f]+\z/';

    private const array BOUNDS = ['minLength', 'minimum', 'minItems', 'maxLength', 'maximum', 'maxItems'];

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

        $document = self::document($path, $file);
        $result = ['created' => [], 'skipped' => []];
        $resources = new MakeResourceCommand($this->basePath);

        foreach (self::resources($document) as [$version, $name, $rules, $uri]) {
            if (is_dir(sprintf('%s/src/%s', $this->basePath, Plural::of($name)))) {
                $result['skipped'][] = $name;

                continue;
            }

            $routesFile = sprintf('%s/routes/v%d.php', $this->basePath, $version);
            $routes = self::withRoutes($routesFile, $version, ...MakeResourceCommand::routes($name, $rules, $uri));
            $resources->write($name, $rules);
            Files::write($routesFile, $routes);
            $result['created'][] = $name;
        }

        $text = sprintf('Created: %s', $result['created'] === [] ? 'nothing' : implode(', ', $result['created']));
        $text .= $result['skipped'] === [] ? '' : sprintf(' (already there: %s)', implode(', ', $result['skipped']));
        $output->result($arguments, $result, $text);

        return 0;
    }

    /**
     * @param array<mixed> $document
     *
     * @return list<array{int, string, array<string, string>, string}> version, model name, rules and path of each
     *     resource, the path as the document writes it without its version: `/order_items`
     */
    private static function resources(array $document): array
    {
        $resources = [];

        foreach (is_array($document['paths'] ?? null) ? $document['paths'] : [] as $path => $operations) {
            $schema = self::dig($operations, ['post', 'requestBody', 'content', 'application/json', 'schema']);

            if (preg_match(self::PATH, (string) $path, $match) === 1 && is_array($schema)) {
                $name = str_replace(' ', '', ucwords(str_replace('_', ' ', Plural::singular($match[2]))));
                $rules = SchemaRules::of(self::checked((string) $path, $schema));
                $resources[] = [(int) $match[1], $name, $rules, '/' . $match[2]];
            }
        }

        return $resources;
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
     * The schema of a request body, once each field name, enum value and bound is safe to write as code.
     *
     * @param array<array-key, mixed> $schema
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException naming the first field that is not, before any file is written
     */
    private static function checked(string $path, array $schema): array
    {
        foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $field) {
            self::checkField($path, (string) $name, is_array($field) ? $field : []);
        }

        return $schema;
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function checkField(string $path, string $name, array $field): void
    {
        if (preg_match(self::FIELD, $name) !== 1 || strtolower($name) === 'id') {
            throw self::unsafe($path, $name, 'is not a valid field name ([a-z_][a-z0-9_]*, not id)');
        }

        $enum = is_array($field['enum'] ?? null) ? $field['enum'] : [];

        if (array_filter($enum, self::isSafeValue(...)) !== $enum) {
            throw self::unsafe($path, $name, 'has an enum value with |, a comma or a control character');
        }

        foreach (self::BOUNDS as $bound) {
            if (!self::isNumber($field[$bound] ?? 0)) {
                throw self::unsafe($path, $name, sprintf('has a %s that is not a number', $bound));
            }
        }
    }

    private static function isSafeValue(mixed $value): bool
    {
        return is_scalar($value) && preg_match(self::ENUM_VALUE, (string) $value) === 1;
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private static function unsafe(string $path, string $field, string $problem): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf(
            'The field %s of POST %s %s: nothing was written.',
            json_encode($field, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $path,
            $problem,
        ));
    }

    /**
     * @param list<string> $keys
     */
    private static function dig(mixed $value, array $keys): mixed
    {
        foreach ($keys as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }

    /**
     * The routes file with the routes at the end of its function, from the template when the version has none.
     *
     * @throws RuntimeException when the routes file does not end with the `};` of its function
     */
    private static function withRoutes(string $file, int $version, string $use, string $routes): string
    {
        $code = rtrim(self::addUse(Files::read($file) ?? self::ROUTES, $use));

        if (!str_ends_with($code, "\n};")) {
            $message = sprintf('routes/v%d.php must end with the "};" of the function it returns.', $version);

            throw new RuntimeException($message);
        }

        $body = rtrim(substr($code, 0, -3));

        return $body . (str_ends_with($body, '{') ? "\n" : "\n\n") . $routes . "\n};\n";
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
