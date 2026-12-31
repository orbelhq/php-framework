<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

use InvalidArgumentException;

/** @internal */
final readonly class HiddenFields
{
    private const array ALWAYS = [
        'password', 'secret', 'token', 'authorization', 'cookie', 'credential', 'api_key', 'private_key',
        'email', 'phone', 'iban', 'card_number', 'pin', 'otp',
    ];

    private string $pattern;

    /** @param string $more the names that a project adds, with commas between them */
    public function __construct(string $more = '')
    {
        $added = $more === '' ? [] : array_map(self::added(...), explode(',', $more));

        $this->pattern = '/_(?:' . implode('|', array_map(self::pattern(...), [...self::ALWAYS, ...$added])) . ')_/';
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function hide(array $fields): array
    {
        $shown = [];

        foreach ($fields as $name => $value) {
            $isHidden = preg_match($this->pattern, '_' . self::words((string) $name) . '_') === 1;
            $shown[$name] = $isHidden ? JsonLine::HIDDEN : $value;
        }

        return $shown;
    }

    private static function added(string $name): string
    {
        $field = trim($name);

        if (preg_match('/\A[a-z0-9]+(?:[_.-][a-z0-9]+)*\z/i', $field) !== 1) {
            throw new InvalidArgumentException(
                "LOG_HIDDEN_FIELDS holds \"{$name}\". "
                . 'Write names of fields with commas between them, such as birth_date,address (O29).',
            );
        }

        return self::words($field);
    }

    /** `passWord` is read as `pass_word`, and stays the word `password`. */
    private static function pattern(string $words): string
    {
        return implode('_?', str_split($words));
    }

    /** `customerPhone`, `customer.phone` and `Customer-Phone` are the same words. */
    private static function words(string $name): string
    {
        $apart = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $name);

        return strtolower((string) preg_replace('/[^a-z0-9\x80-\xff]+/i', '_', $apart));
    }
}
