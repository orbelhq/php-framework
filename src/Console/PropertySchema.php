<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * The JSON Schema of a field, as the code of a resource writes it: its type and its rules.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PropertySchema
{
    /** The type of PHP of each type of JSON Schema. */
    private const array TYPES = [
        'string' => 'string', 'integer' => 'int', 'number' => 'float', 'boolean' => 'bool', 'array' => 'array',
    ];

    /** The rule of each format; a date with its time is a type instead. */
    private const array FORMATS = ['email' => 'Email', 'uri' => 'Url', 'uuid' => 'Uuid', 'date' => 'Date'];

    /** The type of the property in PHP: `string`, `int`, `float`, `bool`, `array` or `DateTimeImmutable`. */
    public string $type;

    /** The type of the elements of a list, null for any other field. */
    public ?string $element;

    public string $format;

    /** @var list<mixed> the only values that it takes, none when it takes any */
    public array $values;

    public bool $isNullable;

    /** @var array{type: mixed, enum: list<mixed>, nullable: bool, ...<array-key, mixed>} */
    private array $keywords;

    /**
     * @param array<array-key, mixed> $schema with its references followed
     *
     * @throws InvalidArgumentException naming what no code would follow
     */
    public function __construct(array $schema)
    {
        $this->keywords = SchemaKeywords::of($schema);
        $this->isNullable = $this->keywords['nullable'];
        $this->format = $this->text('format');
        $this->values = $this->keywords['enum'];
        $this->type = $this->format === 'date-time' ? 'DateTimeImmutable' : self::TYPES[$this->text('type')] ?? '';
        $this->element = $this->type === 'array' ? self::elementOf($this->keywords['items'] ?? null) : null;
    }

    /**
     * The attributes of the property, as code: `['Email', 'Max(254)']`.
     *
     * @return list<string>
     */
    public function rules(): array
    {
        $rules = [
            $this->element === null ? '' : sprintf("ListOf('%s')", $this->element),
            self::FORMATS[$this->format] ?? '',
            $this->values === [] ? '' : sprintf('OneOf(%s)', implode(', ', array_map(self::code(...), $this->values))),
            self::limit('Min', $this->bound('min')),
            self::limit('Max', $this->bound('max')),
        ];

        return array_values(array_filter($rules, static fn(string $rule): bool => $rule !== ''));
    }

    /**
     * The smallest or the largest length, value or number of elements.
     *
     * @param 'min'|'max' $side
     */
    public function bound(string $side): int|float|null
    {
        $limits = array_map(fn(string $of): mixed => $this->keywords[$side . $of] ?? null, ['Length', 'imum', 'Items']);
        $limit = array_find($limits, static fn(mixed $limit): bool => $limit !== null);

        return is_int($limit) || is_float($limit) ? $limit : null;
    }

    /**
     * A value of the document as code. A text is quoted: what a document says never becomes code.
     */
    public static function code(mixed $value): string
    {
        return var_export($value, true);
    }

    private static function limit(string $rule, int|float|null $limit): string
    {
        return $limit === null ? '' : sprintf('%s(%s)', $rule, self::code($limit));
    }

    private function text(string $keyword): string
    {
        $value = $this->keywords[$keyword] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * @throws InvalidArgumentException when the elements have a rule: `#[ListOf]` says their type only
     */
    private static function elementOf(mixed $element): string
    {
        SchemaKeywords::refuseOthers($element, ['type', 'description']);
        $type = is_array($element) && is_string($element['type'] ?? null) ? $element['type'] : '';

        return array_diff_key(self::TYPES, ['array' => true])[$type]
            ?? throw SchemaKeywords::refused('items', $element);
    }
}
