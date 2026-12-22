<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;
use Orbel\Http\MimeType;
use Psr\Http\Message\UploadedFileInterface;

/**
 * One parsed rule such as `max:80`. Each check returns an error message, or null when the value passes.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Rule
{
    private const array NAMES = [
        'required', 'nullable', 'string', 'integer', 'numeric', 'boolean', 'array', 'email', 'url', 'date', 'datetime',
        'uuid', 'min', 'max', 'in', 'unique', 'exists', 'file', 'image', 'lowercase',
    ];

    private const array IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /** The end of the message of a rule that fails, when it is not "must be a <name>". */
    private const array MESSAGES = [
        'array' => 'must be an array',
        'integer' => 'must be an integer',
        'numeric' => 'must be a number',
        'email' => 'must be a valid email address',
        'url' => 'must be a valid http or https URL',
        'date' => 'must be a date such as 2026-12-31',
        'datetime' => 'must be a date and time such as 2026-12-31T20:00:00Z',
        'uuid' => 'must be a UUID',
        'file' => 'must be an uploaded file',
        'image' => 'must be a JPEG, PNG, GIF or WebP image',
    ];

    /**
     * @param list<string> $arguments
     */
    public function __construct(public string $name, public array $arguments = [])
    {
        if (!in_array($name, self::NAMES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown validation rule "%s".', $name));
        }
    }

    /**
     * @return list<self> none for an empty text, such as the rules of a field that was only `required`
     */
    public static function parse(string $rules): array
    {
        return trim($rules) === '' ? [] : array_map(self::one(...), explode('|', $rules));
    }

    private static function one(string $rule): self
    {
        [$name, $arguments] = array_pad(explode(':', trim($rule), 2), 2, '');

        return new self($name, $arguments === '' ? [] : array_map(trim(...), explode(',', $arguments)));
    }

    /**
     * Whether a field of the rules takes an uploaded file (`file` or `image`): the body is then a form.
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     */
    public static function takeFiles(array $rules): bool
    {
        return array_any($rules, static fn(string $rule): bool => self::hasAny($rule, ['file', 'image']));
    }

    /**
     * The rules of a partial update: every field becomes optional. A list that is sent replaces the stored one, so
     * its elements keep their required fields.
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @return array<string, string>
     */
    public static function optional(array $rules): array
    {
        $optional = static fn(string $rule): string => implode('|', array_diff(explode('|', $rule), ['required']));

        return array_replace($rules, array_map($optional, ListRules::top($rules)));
    }

    /**
     * The query rules of a list: each field is an optional filter, and `sort` takes `id` or any field, `-` first
     * for descending. A list, a file or an image is neither a filter nor a sort: a query string cannot match it.
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @return array<string, string>
     */
    public static function filters(array $rules): array
    {
        $queryable = static fn(string $rule): bool => !self::hasAny($rule, ['array', 'file', 'image']);
        $rules = array_filter(ListRules::top($rules), $queryable);
        $columns = ['id', ...array_keys($rules)];
        $sorts = [...$columns, ...array_map(static fn(string $column): string => '-' . $column, $columns)];

        $filter = static fn(string $rule): string => implode('|', array_filter(
            explode('|', $rule),
            static fn(string $part): bool => !str_starts_with($part, 'unique:') && !str_starts_with($part, 'exists:'),
        ));

        return [...array_map($filter, self::optional($rules)), 'sort' => 'in:' . implode(',', $sorts)];
    }

    /**
     * Turns the values of `integer`, `numeric` and `boolean` fields into their types, since a query string or a form
     * only holds text: `?user_id=3` gives `3`, `?active=true` gives `true`. Other values stay as they are.
     *
     * @param array<mixed> $query
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    public static function query(array $query, array $rules): array
    {
        $texts = array_filter($query, is_string(...));

        foreach (array_intersect_key($rules, $texts) as $field => $rule) {
            $query[$field] = self::cast($texts[$field], explode('|', $rule));
        }

        return $query;
    }

    /**
     * The fields that have the rule `unique:<table>`: the columns of that table that never hold a value twice.
     *
     * @param array<string, string> $rules field => "required|email|unique:users"
     *
     * @return list<string>
     */
    public static function unique(array $rules, string $table): array
    {
        $unique = static fn(string $rules): bool => array_any(
            self::parse($rules),
            static fn(self $rule): bool => $rule->name === 'unique' && ($rule->arguments[0] ?? '') === $table,
        );

        return array_keys(array_filter($rules, $unique));
    }

    /**
     * Whether the rules of a field, such as `required|image`, hold one of these rules without argument.
     *
     * @param list<string> $names
     */
    private static function hasAny(string $rules, array $names): bool
    {
        return array_intersect(explode('|', $rules), $names) !== [];
    }

    /**
     * @param list<string> $names
     */
    private static function cast(string $value, array $names): int|float|bool|string
    {
        $typed = [self::integer($value, $names), self::number($value, $names), self::boolean($value, $names)];

        return array_find($typed, static fn(int|float|bool|null $cast): bool => $cast !== null)
            ?? self::normalize($value, $names);
    }

    /**
     * @param list<string> $names
     */
    private static function integer(string $value, array $names): ?int
    {
        return in_array('integer', $names, true) ? Formats::integer($value) : null;
    }

    /**
     * @param list<string> $names
     */
    private static function number(string $value, array $names): int|float|null
    {
        return in_array('numeric', $names, true) && is_numeric($value) ? 0 + $value : null;
    }

    /**
     * @param list<string> $names
     */
    private static function boolean(string $value, array $names): ?bool
    {
        $written = in_array($value, ['true', 'false'], true);

        return in_array('boolean', $names, true) && $written ? $value === 'true' : null;
    }

    /**
     * `lowercase` stores, compares and filters a text in lowercase: `Ada@Example.com` is `ada@example.com`, so
     * `unique` sees one address whatever its case. Other values stay as they are.
     *
     * @template T
     *
     * @param T $value
     * @param list<string> $names
     *
     * @return T|string
     */
    public static function normalize(mixed $value, array $names): mixed
    {
        return is_string($value) && in_array('lowercase', $names, true) ? mb_strtolower($value) : $value;
    }

    public function check(mixed $value): ?string
    {
        return in_array($this->name, Size::RULES, true) ? $this->checkSize($value) : $this->checkKind($value);
    }

    private function checkKind(mixed $value): ?string
    {
        return $this->passes($value) ? null : $this->message();
    }

    /**
     * Whether the value is of the kind the rule asks for. A rule that checks no kind, such as `required`, passes.
     */
    private function passes(mixed $value): bool
    {
        $format = $this->hasFormat(...);
        $upload = $this->isUpload(...);
        $checks = [
            'string' => Formats::isText(...), 'integer' => is_int(...), 'numeric' => Formats::isNumber(...),
            'boolean' => is_bool(...), 'array' => is_array(...), 'in' => $this->isListed(...),
            'email' => $format, 'url' => $format, 'date' => $format, 'datetime' => $format, 'uuid' => $format,
            'file' => $upload, 'image' => $upload,
        ];

        return ($checks[$this->name] ?? static fn(mixed $value): bool => true)($value);
    }

    /** Whether the value is an uploaded file and, for `image`, an image. */
    private function isUpload(mixed $value): bool
    {
        return self::isFile($value) && ($this->name === 'file' || in_array(MimeType::of($value), self::IMAGES, true));
    }

    /**
     * Whether the value is one of the arguments of `in`, written as text: `integer|in:1,2` lists the integer 2, and
     * the float `1.0`, written `1`, is listed by `in:1`, not by `in:1.0`.
     */
    private function isListed(mixed $value): bool
    {
        return !is_bool($value) && is_scalar($value) && in_array((string) $value, $this->arguments, true);
    }

    private function message(): string
    {
        return $this->name === 'in'
            ? 'must be one of: ' . implode(', ', $this->arguments)
            : self::MESSAGES[$this->name] ?? 'must be a ' . $this->name;
    }

    private function hasFormat(mixed $value): bool
    {
        return is_string($value) && Formats::matches($this->name, $value);
    }

    /**
     * @phpstan-assert-if-true UploadedFileInterface $value
     */
    private static function isFile(mixed $value): bool
    {
        return $value instanceof UploadedFileInterface && $value->getError() === UPLOAD_ERR_OK;
    }

    /**
     * `min` and `max` compare the length of a text, the value of a number, the count of an array or the kilobytes of a
     * file; any other value passes.
     */
    private function checkSize(mixed $value): ?string
    {
        $size = Size::of($value);

        return $size === null || $this->fits($size) ? null : $this->sizeMessage($value);
    }

    private function fits(int|float $size): bool
    {
        $limit = (float) ($this->arguments[0] ?? 0);

        return $this->name === 'min' ? $size >= $limit : $size <= $limit;
    }

    private function sizeMessage(mixed $value): string
    {
        $bound = $this->name === 'min' ? 'at least' : 'at most';

        return rtrim(sprintf('must be %s %s %s', $bound, $this->arguments[0] ?? '0', Size::unit($value)));
    }
}
