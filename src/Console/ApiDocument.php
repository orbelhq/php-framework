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
 * The resources of an OpenAPI document in JSON, for `make:api`: each `POST /v1/products` with a JSON body, its
 * rules, and the actions that the document declares on `/v1/products` and on `/v1/products/{id}`.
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
 * }
 */
final readonly class ApiDocument
{
    private const string COLLECTION = '#^/v(\d+)/([a-z][a-z0-9_]*s)\z#';

    /** A path of one member of a collection, whatever the name of its parameter: `/v1/products/{productId}`. */
    private const string MEMBER = '#^/v\d+/[a-z][a-z0-9_]*s/\{[^/{}]+\}\z#';

    private const array COLLECTION_ACTIONS = ['get' => 'index', 'post' => 'store'];

    private const array MEMBER_ACTIONS = ['get' => 'show', 'patch' => 'update', 'delete' => 'destroy'];

    /**
     * @param array<array-key, mixed> $paths the `paths` of the document
     */
    private function __construct(private array $paths) {}

    /**
     * @param string $path the file to read
     * @param string $file the file as the command line names it, for the messages
     *
     * @throws InvalidArgumentException when there is no such file or it holds no JSON
     */
    public static function read(string $path, string $file): self
    {
        $contents = Files::read($path)
            ?? throw new InvalidArgumentException(sprintf('No OpenAPI document at "%s" (JSON).', $file));

        try {
            return new self(self::arrayAt(Json::decode($contents), 'paths'));
        } catch (JsonException $error) {
            throw new InvalidArgumentException(
                sprintf('"%s" is not an OpenAPI document in JSON: %s.', $file, $error->getMessage()),
            );
        }
    }

    /**
     * @return list<ApiResource>
     */
    public function resources(): array
    {
        $members = $this->members();
        $resource = static fn(int|string $path, mixed $operations): array
            => self::resource((string) $path, $operations, $members);

        return array_merge([], ...array_map($resource, array_keys($this->paths), $this->paths));
    }

    /**
     * The actions that the document declares on one member of each collection, in one pass over its paths.
     *
     * @return array<string, list<string>> collection path, such as `/v1/products` => actions
     */
    private function members(): array
    {
        $isMember = static fn(int|string $path): bool => preg_match(self::MEMBER, (string) $path) === 1;
        $members = array_filter($this->paths, $isMember, ARRAY_FILTER_USE_KEY);
        $actions = static fn(mixed $operations): array => self::actionsOf($operations, self::MEMBER_ACTIONS);

        return array_combine(array_map(dirname(...), array_keys($members)), array_map($actions, $members));
    }

    /**
     * The resource of a path whose POST takes a JSON body, none for another path.
     *
     * @param array<string, list<string>> $members
     *
     * @return list<ApiResource>
     */
    private static function resource(string $path, mixed $operations, array $members): array
    {
        $schema = self::dig($operations, ['post', 'requestBody', 'content', 'application/json', 'schema']);
        $matched = preg_match(self::COLLECTION, $path, $match) === 1;
        $actions = self::actions($path, $operations, $members);

        return $matched && is_array($schema) ? [self::described($path, $match, $schema, $actions)] : [];
    }

    /**
     * The actions of the collection, then those of its member.
     *
     * @param array<string, list<string>> $members
     *
     * @return list<string>
     */
    private static function actions(string $path, mixed $operations, array $members): array
    {
        return [...self::actionsOf($operations, self::COLLECTION_ACTIONS), ...$members[$path] ?? []];
    }

    /**
     * @param array<array-key, string> $match the version and the plural of the path
     * @param array<array-key, mixed> $schema
     * @param list<string> $actions
     *
     * @return ApiResource
     */
    private static function described(string $path, array $match, array $schema, array $actions): array
    {
        $name = ClassName::of(
            str_replace(' ', '', ucwords(str_replace('_', ' ', Plural::singular($match[2])))),
            sprintf('rename %s in the document', $path),
        );
        $rules = SchemaRules::of(SafeSchema::checked($path, $schema));

        return [
            'name' => $name,
            'version' => (int) $match[1],
            'path' => '/' . $match[2],
            'rules' => $rules,
            'actions' => $actions,
        ];
    }

    /**
     * The actions of the methods of a path that the map names, in the order of the map.
     *
     * @param array<string, string> $map method => action
     *
     * @return list<string>
     */
    private static function actionsOf(mixed $operations, array $map): array
    {
        return is_array($operations) ? array_values(array_intersect_key($map, $operations)) : [];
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
}
