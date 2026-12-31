<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use Orbel\Application\ActionMethod;
use Orbel\Files\File;
use Orbel\Http\Server\Endpoint\ArgumentResolver;
use Orbel\Routing\Route;
use Orbel\Validation\Field;
use Orbel\Validation\Reader\ObjectReader;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;

/**
 * Describes what a caller sends to one address, and where each field goes.
 *
 * @internal
 */
final readonly class SentFields
{
    private const string REPEAT = 'Send the same key again after a lost answer: the API does the work once.';

    private const string VERSION = 'The ETag that you read, so that nobody loses a change.';

    private ArgumentResolver $input;

    /** @param string $path the address of the document: another route can name its parts first */
    public function __construct(
        private Route $route,
        ActionMethod $call,
        private Service $service,
        private NamedSchemas $named,
        private string $path,
    ) {
        $this->input = ArgumentResolver::of($route, $call);
    }

    /** @return list<array<string, mixed>> */
    public function parameters(): array
    {
        $headers = array_intersect_key($this->input->input->fields, array_flip($this->route->headers));
        $query = ArgumentResolver::readsQuery($this->route) ? $this->others()->allFields() : [];

        return [
            ...$this->each('path', $this->address()),
            ...$this->each('header', $headers),
            ...$this->each('query', $query),
            ...$this->headersOfTheCore(),
        ];
    }

    /** @return array<string, Field> by the name of the document */
    private function address(): array
    {
        $fields = $this->input->address + $this->input->input->fields;
        $names = self::partsOf($this->path);
        $address = [];

        foreach (self::partsOf($this->route->path) as $position => $name) {
            if (isset($names[$position], $fields[$name])) {
                $address[$names[$position]] = $fields[$name];
            }
        }

        return $address;
    }

    /** @return array<string, int> */
    private function inAddress(): array
    {
        return array_flip(self::partsOf($this->route->path));
    }

    /** @return list<string> such as `orderId` for `/v1/orders/{orderId}` */
    private static function partsOf(string $path): array
    {
        preg_match_all('/\{(\w+)\}/', $path, $found);

        return $found[1];
    }

    private function others(): ObjectReader
    {
        $elsewhere = [...array_keys($this->inAddress()), ...array_values($this->route->headers)];

        return $this->input->input->without($elsewhere);
    }

    /**
     * @param array<string, Field> $fields
     * @return list<array<string, mixed>>
     */
    private function each(string $place, array $fields): array
    {
        $parameters = [];

        foreach ($fields as $name => $field) {
            $parameters[] = [
                'name' => $name,
                'in' => $place,
                'required' => $place === 'path' || $field->isRequired,
                'schema' => $field->schema($this->named),
            ];
        }

        return $parameters;
    }

    /** @return list<array<string, mixed>> */
    private function headersOfTheCore(): array
    {
        $repeats = $this->route->method === 'POST' && $this->route->canRepeatItsAnswer();
        $key = new Schema(['type' => 'string', 'minLength' => 32, 'maxLength' => 255]);

        return [
            ...($this->route->needsVersion()
                ? [self::header('If-Match', self::VERSION, new Schema(['type' => 'string']))]
                : []),
            ...($repeats && $this->service->acceptsIdempotencyKeys
                ? [self::header('Idempotency-Key', self::REPEAT, $key)]
                : []),
        ];
    }

    /** @return array<string, mixed> */
    private static function header(string $name, string $sentence, Schema $schema): array
    {
        return [
            'name' => $name,
            'in' => 'header',
            'description' => $sentence,
            'required' => $name === 'If-Match',
            'schema' => $schema,
        ];
    }

    /** @return ?array<string, mixed> null when the address receives no body */
    public function body(): ?array
    {
        $fields = $this->others()->allFields();

        if (ArgumentResolver::readsQuery($this->route) || $fields === []) {
            return null;
        }

        $schema = ['schema' => $this->others()->schema($this->named)];
        $isRequired = array_any($fields, static fn(Field $field): bool => $field->isRequired);

        return $this->input->files === []
            ? ['required' => $isRequired, 'content' => ['application/json' => $schema]]
            : [
                'description' => $this->sizes(),
                'required' => $isRequired,
                'content' => ['multipart/form-data' => $schema + ['encoding' => $this->types()]],
            ];
    }

    /** @return string such as `photo: 5 MB at most` */
    private function sizes(): string
    {
        $sizes = [];

        foreach ($this->input->files as $name => $file) {
            $sizes[] = "{$name}: {$file->maxMegabytes} MB at most";
        }

        return implode(', ', $sizes);
    }

    /** @return array<string, array<string, string>> by field */
    private function types(): array
    {
        return array_map(
            static fn(File $file): array => ['contentType' => implode(', ', $file->types)],
            $this->input->files,
        );
    }
}
