<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;
use Orbel\Http\Date;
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

    /** A `max` or `min` of a file counts kilobytes. */
    private const int BYTES_PER_KILOBYTE = 1024;

    /** The end of the message of a rule that fails, when it is not "must be a <name>". */
    private const array MESSAGES = [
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

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    /** A date and time of RFC 3339 with its offset: `2026-12-31T20:00:00Z`, `2026-12-31T20:00:00.5+01:00`. */
    private const string DATETIME = '/^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3])(:[0-5]\d){2}(\.\d+)?'
        . '(Z|[+-]([01]\d|2[0-3]):[0-5]\d)\z/i';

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
     * @return list<self>
     */
    public static function parse(string $rules): array
    {
        $parsed = [];

        foreach (explode('|', $rules) as $rule) {
            [$name, $arguments] = array_pad(explode(':', trim($rule), 2), 2, '');
            $parsed[] = new self($name, $arguments === '' ? [] : explode(',', $arguments));
        }

        return $parsed;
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
     * The rules of a partial update: every field becomes optional.
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @return array<string, string>
     */
    public static function optional(array $rules): array
    {
        $optional = static fn(string $rule): string => implode('|', array_diff(explode('|', $rule), ['required']));

        return array_map($optional, $rules);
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
        $rules = array_filter($rules, $queryable);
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
        foreach ($rules as $field => $rule) {
            if (isset($query[$field]) && is_string($query[$field])) {
                $query[$field] = self::cast($query[$field], explode('|', $rule));
            }
        }

        return $query;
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
        return match (true) {
            in_array('integer', $names, true) && preg_match('/^-?[0-9]+\z/', $value) === 1 => (int) $value,
            in_array('numeric', $names, true) && is_numeric($value) => 0 + $value,
            in_array('boolean', $names, true) && in_array($value, ['true', 'false'], true) => $value === 'true',
            default => self::normalize($value, $names),
        };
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
        if ($this->name === 'min' || $this->name === 'max') {
            return $this->checkSize($value);
        }

        return $this->passes($value) ? null : $this->message();
    }

    private function passes(mixed $value): bool
    {
        return match ($this->name) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'numeric' => self::isNumber($value),
            'boolean' => is_bool($value),
            'array' => is_array($value),
            'email', 'url', 'date', 'datetime', 'uuid' => $this->hasFormat($value),
            'file', 'image' => $this->isUpload($value),
            'in' => $this->isListed($value),
            default => true,
        };
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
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
        return match ($this->name) {
            'in' => 'must be one of: ' . implode(', ', $this->arguments),
            'array' => 'must be an array',
            default => self::MESSAGES[$this->name] ?? 'must be a ' . $this->name,
        };
    }

    private function hasFormat(mixed $value): bool
    {
        return is_string($value) && $this->isFormatted($value);
    }

    private function isFormatted(string $value): bool
    {
        return match ($this->name) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'date' => Date::parse($value) !== null,
            'datetime' => preg_match(self::DATETIME, $value, $match) === 1 && Date::parse($match[1]) !== null,
            default => preg_match(self::UUID, $value) === 1,
        };
    }

    /**
     * @phpstan-assert-if-true UploadedFileInterface $value
     */
    private static function isFile(mixed $value): bool
    {
        return $value instanceof UploadedFileInterface && $value->getError() === UPLOAD_ERR_OK;
    }

    private function checkSize(mixed $value): ?string
    {
        $limit = (float) ($this->arguments[0] ?? 0);
        $size = self::size($value);

        if ($size === null) {
            return null;
        }

        $passes = $this->name === 'min' ? $size >= $limit : $size <= $limit;

        if ($passes) {
            return null;
        }

        $bound = $this->name === 'min' ? 'at least' : 'at most';

        return rtrim(sprintf('must be %s %s %s', $bound, $this->arguments[0] ?? '0', self::unit($value)));
    }

    /**
     * The size compared by `min` and `max`: string length, number value or array count.
     */
    private static function size(mixed $value): int|float|null
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_int($value), is_float($value) => $value,
            is_array($value) => count($value),
            $value instanceof UploadedFileInterface => (int) ceil(($value->getSize() ?? 0) / self::BYTES_PER_KILOBYTE),
            default => null,
        };
    }

    private static function unit(mixed $value): string
    {
        return match (true) {
            is_string($value) => 'characters',
            is_array($value) => 'items',
            $value instanceof UploadedFileInterface => 'KB',
            default => '',
        };
    }
}
