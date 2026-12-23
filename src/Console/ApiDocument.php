<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use JsonException;
use Orbel\Codec\Json;
use Orbel\Filesystem\Files;

/**
 * The resources of an OpenAPI document in JSON, for `make api`: one for each `POST /v1/products` whose JSON body has
 * fields.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiDocument
{
    private const string PATH = '#^/v([1-9]\d*)/([a-z][a-z0-9]*(?:-[a-z0-9]+)*)\z#';

    /** The keywords of a body that its code follows, or that only describe it. */
    private const array BODY = [
        'type', 'properties', 'required', 'additionalProperties', 'title', 'description', 'example', 'examples',
    ];

    private LocalReference $references;

    /**
     * @param array<array-key, mixed> $document
     */
    private function __construct(private array $document)
    {
        $this->references = new LocalReference($document);
    }

    /**
     * @throws InvalidArgumentException when there is no such file, or it holds no OpenAPI document in JSON
     */
    public static function read(string $path): self
    {
        $contents = Files::read($path)
            ?? throw new InvalidArgumentException(sprintf('There is no OpenAPI document at "%s".', $path));

        try {
            $document = Json::decode($contents);
        } catch (JsonException $error) {
            throw new InvalidArgumentException(
                sprintf('"%s" is not an OpenAPI document in JSON: %s.', $path, $error->getMessage()),
            );
        }

        return is_array($document['paths'] ?? null)
            ? new self($document)
            : throw new InvalidArgumentException(sprintf('"%s" is not an OpenAPI document: it has no paths.', $path));
    }

    /**
     * The resource of each path that creates one, or why the code cannot serve it.
     *
     * @return array<string, NewResource|string> by path
     */
    public function resources(): array
    {
        $resources = [];

        foreach ((array) $this->document['paths'] as $path => $operations) {
            $post = LocalReference::at($this->references->resolved($operations), 'post');

            if ($post !== null && preg_match(self::PATH, (string) $path, $match) === 1) {
                $resources[(string) $path] = $this->resource($match, $post);
            }
        }

        return $resources;
    }

    /**
     * @param array{string, string, string} $match the path, its version and its plural
     */
    private function resource(array $match, mixed $post): NewResource|string
    {
        try {
            return NewResource::of(ResourceNames::ofPath($match[2]), $this->properties($post), (int) $match[1]);
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }
    }

    /**
     * @return list<Property>
     */
    private function properties(mixed $post): array
    {
        $body = $this->body($post);
        $required = (array) ($body['required'] ?? []);
        $properties = [];

        foreach (array_diff_key((array) ($body['properties'] ?? []), ['id' => true]) as $name => $schema) {
            $isRequired = in_array($name, $required, true);
            $properties[] = $this->property((string) $name, $schema, $isRequired);
        }

        return $properties;
    }

    /**
     * @throws InvalidArgumentException naming the field, when no code would follow its schema
     */
    private function property(string $name, mixed $schema, bool $isRequired): Property
    {
        try {
            $schema = new PropertySchema((array) $this->references->resolved($schema));
            new Samples($schema);
        } catch (InvalidArgumentException $error) {
            throw new InvalidArgumentException(sprintf('%s: %s', TerminalJson::encode($name), $error->getMessage()));
        }

        return new Property($name, $schema, $isRequired);
    }

    /**
     * The schema of the JSON body, its references followed.
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException when there is none, or it says more than fields
     */
    private function body(mixed $post): array
    {
        $content = LocalReference::at($this->references->resolved(LocalReference::at($post, 'requestBody')), 'content');
        $schema = LocalReference::at(LocalReference::at($content, 'application/json'), 'schema');
        $body = $this->references->resolved($schema);

        if (!is_array($body)) {
            throw new InvalidArgumentException('its POST has no JSON body');
        }

        SchemaKeywords::refuseOthers($body, self::BODY);

        return $body;
    }
}
