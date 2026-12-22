<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use JsonException;
use Orbel\Data\Plural;
use Orbel\Filesystem\Files;
use Orbel\Http\Json;
use Orbel\Routing\SchemaRules;

/**
 * The resources of an OpenAPI document in JSON, for `make:api`: each `POST /v1/products` whose JSON body has
 * properties, its rules, and the actions that the document declares on `/v1/products` and on `/v1/products/{id}`.
 * The references inside the document are followed to each path, its body, its schema and each of its properties.
 *
 * A resource has its path as the document writes it, without its version: `/order_lines`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 *
 * @phpstan-type ApiResource array{
 *     name: string,
 *     version: int,
 *     path: string,
 *     rules: array<string, string>,
 *     actions: list<string>,
 *     operations: list<string>,
 * }
 */
final readonly class ApiDocument
{
    private const string COLLECTION = '#^/v(\d+)/([a-z][a-z0-9_-]*s)\z#';

    /** A path of one member of a collection, whatever the name of its parameter: `/v1/products/{productId}`. */
    private const string MEMBER = '#^/v\d+/[a-z][a-z0-9_-]*s/\{[^/{}]+\}\z#';

    /** The operations of a path in OpenAPI. */
    private const array METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

    private const array COLLECTION_ACTIONS = ['get' => 'index', 'post' => 'store'];

    private const array MEMBER_ACTIONS = ['get' => 'show', 'patch' => 'update', 'delete' => 'destroy'];

    /**
     * @param array<array-key, mixed> $paths the `paths` of the document
     */
    private function __construct(private array $paths, private LocalReference $references) {}

    /**
     * @param string $path the file to read
     * @param string $file the file as the command line names it, for the messages
     *
     * @throws InvalidArgumentException when there is no such file, it holds no JSON, or a reference of a path cannot be
     *     followed
     */
    public static function read(string $path, string $file): self
    {
        $contents = Files::read($path)
            ?? throw new InvalidArgumentException(sprintf('No OpenAPI document at "%s" (JSON).', $file));

        try {
            $document = Json::decode($contents);
        } catch (JsonException $error) {
            throw new InvalidArgumentException(
                sprintf('"%s" is not an OpenAPI document in JSON: %s.', $file, $error->getMessage()),
            );
        }

        $references = new LocalReference($document);
        $paths = array_map($references->resolved(...), self::arrayAt($document, 'paths'));

        return new self($paths, $references);
    }

    /**
     * @return list<ApiResource>
     *
     * @throws InvalidArgumentException when a reference cannot be followed, or a name or a schema cannot be code
     */
    public function resources(): array
    {
        $members = $this->members();
        $resource = fn(int|string $path): array => $this->resource((string) $path, $members);

        return array_merge([], ...array_map($resource, array_keys($this->paths)));
    }

    /**
     * Every operation of the document that was not written, such as `GET /v1/ping`.
     *
     * @param list<string> $written the operations of the resources written
     *
     * @return list<string>
     */
    public function ignored(array $written): array
    {
        $all = array_merge([], ...array_map(self::operationsOf(...), array_keys($this->paths), $this->paths));

        return array_values(array_diff($all, $written));
    }

    /**
     * @return array<string>
     */
    private static function operationsOf(int|string $path, mixed $operations): array
    {
        $methods = is_array($operations) ? array_intersect(self::METHODS, array_keys($operations)) : [];

        $operation = static fn(string $method): string => self::operation($method, (string) $path);

        return array_map($operation, $methods);
    }

    private static function operation(string $method, string $path): string
    {
        return strtoupper($method) . ' ' . $path;
    }

    /**
     * The path of one member of each collection, in one pass over the paths.
     *
     * @return array<string, string> collection path, such as `/v1/products` => member path
     */
    private function members(): array
    {
        $isMember = static fn(int|string $path): bool => is_string($path) && preg_match(self::MEMBER, $path) === 1;
        $members = array_filter(array_keys($this->paths), $isMember);

        return array_combine(array_map(dirname(...), $members), $members);
    }

    /**
     * The resource of a path whose POST takes a JSON body with properties, none for another path.
     *
     * @param array<string, string> $members
     *
     * @return list<ApiResource>
     */
    private function resource(string $path, array $members): array
    {
        $matched = preg_match(self::COLLECTION, $path, $match) === 1;
        $schema = $matched ? $this->schema($this->paths[$path]) : null;
        $declared = [...$this->declared($path, self::COLLECTION_ACTIONS), ...$this->memberOperations($path, $members)];

        return $schema === null ? [] : [self::described($path, $match, $schema, $declared)];
    }

    /**
     * The schema of the JSON body of the POST, its references followed, when it has properties.
     *
     * @return ?array<array-key, mixed>
     */
    private function schema(mixed $operations): ?array
    {
        $body = $this->references->resolved(self::dig($operations, ['post', 'requestBody']));
        $schema = $this->references->resolved(self::dig($body, ['content', 'application/json', 'schema']));
        $properties = array_map($this->references->resolved(...), self::arrayAt($schema, 'properties'));

        $hasProperties = is_array($schema) && $properties !== [];

        return $hasProperties ? ['properties' => $properties] + $schema : null;
    }

    /**
     * @param array<string, string> $members
     *
     * @return array<string, string> operation => action
     */
    private function memberOperations(string $path, array $members): array
    {
        $member = $members[$path] ?? null;

        return $member === null ? [] : $this->declared($member, self::MEMBER_ACTIONS);
    }

    /**
     * The operations of a path that the map names, in the order of the map, with their actions.
     *
     * @param array<string, string> $map method => action
     *
     * @return array<string, string> operation, such as `GET /v1/products` => action
     */
    private function declared(string $path, array $map): array
    {
        $operations = $this->paths[$path] ?? null;
        $methods = is_array($operations) ? array_intersect_key($map, $operations) : [];
        $operation = static fn(string $method): string => self::operation($method, $path);

        return array_combine(array_map($operation, array_keys($methods)), $methods);
    }

    /**
     * @param array<array-key, string> $match the version and the plural of the path
     * @param array<array-key, mixed> $schema
     * @param array<string, string> $declared operation => action
     *
     * @return ApiResource
     */
    private static function described(string $path, array $match, array $schema, array $declared): array
    {
        $name = ClassName::of(
            str_replace(' ', '', ucwords(strtr(Plural::singular($match[2]), '-_', '  '))),
            sprintf('rename %s in the document', $path),
        );

        return [
            'name' => $name,
            'version' => (int) $match[1],
            'path' => '/' . $match[2],
            'rules' => SchemaRules::of(SafeSchema::checked($path, $schema)),
            'actions' => array_values($declared),
            'operations' => array_keys($declared),
        ];
    }

    /**
     * @param list<string> $keys
     */
    private static function dig(mixed $value, array $keys): mixed
    {
        return array_reduce($keys, LocalReference::at(...), $value);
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
}
