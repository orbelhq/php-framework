<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * The elements of the lists of a body, with each of their fields under its path, such as `lines.0.quantity`: a field
 * of an element is then checked, and named in an error, like any other field.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ListElements
{
    /**
     * @param array<string, mixed> $fields
     * @param array<string, array<string, list<Rule>>> $lists list => field of its elements => rules
     */
    public function __construct(private array $fields, private array $lists) {}

    /**
     * Whether an element is a JSON object, which PHP decodes as an array: `{}` gives the same one as `[]`.
     *
     * @phpstan-assert-if-true array<array-key, mixed> $element
     */
    public static function isObject(mixed $element): bool
    {
        return is_array($element) && ($element === [] || !array_is_list($element));
    }

    /**
     * The value of each field that an element holds, by its path.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return self::flat(self::flat($this->objects()));
    }

    /**
     * The rules of each field that an element may hold, by its path.
     *
     * @return array<string, list<Rule>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->objects() as $list => $objects) {
            $rules[$list] = array_map(fn(): array => $this->lists[$list], $objects);
        }

        return self::flat(self::flat($rules));
    }

    /**
     * The messages of each list that is a JSON object, and of each element that is none.
     *
     * @return array<string, list<string>>
     */
    public function misshapen(): array
    {
        $errors = array_map($this->shapeErrors(...), array_keys($this->lists));

        return array_merge([], ...$errors);
    }

    /**
     * @return array<string, list<string>>
     */
    private function shapeErrors(string $list): array
    {
        $elements = $this->elements($list);
        $foreign = array_keys(array_filter($elements, static fn(mixed $element): bool => !self::isObject($element)));
        $paths = array_map(static fn(int|string $index): string => $list . '.' . $index, $foreign);
        $error = static fn(string $path): array => FieldCheck::messages($path, ['must be an object']);

        return array_is_list($elements)
            ? array_combine($paths, array_map($error, $paths))
            : [$list => FieldCheck::messages($list, ['must be a list'])];
    }

    /**
     * The elements of each list that are objects, by their index.
     *
     * @return array<string, array<array-key, array<array-key, mixed>>>
     */
    private function objects(): array
    {
        $objects = [];

        foreach (array_keys($this->lists) as $list) {
            $objects[$list] = array_filter($this->elements($list), self::isObject(...));
        }

        return $objects;
    }

    /**
     * One level less, each key after that of its parent: `lines.0` of `['lines' => [0 => ...]]`.
     *
     * @template T
     *
     * @param array<array-key, array<array-key, T>> $nested
     *
     * @return array<string, T>
     */
    private static function flat(array $nested): array
    {
        $flat = [];

        foreach ($nested as $parent => $children) {
            $paths = array_map(static fn(int|string $key): string => $parent . '.' . $key, array_keys($children));
            $flat[] = array_combine($paths, $children);
        }

        return array_merge([], ...$flat);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function elements(string $list): array
    {
        $value = $this->fields[$list] ?? null;

        return is_array($value) ? $value : [];
    }
}
