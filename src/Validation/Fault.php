<?php

declare(strict_types=1);

namespace Orbel\Validation;

/** @internal */
final readonly class Fault
{
    public const string UNKNOWN_FIELD = 'unknown_field';

    /** @param array<string, int|list<int|string>> $limits */
    public function __construct(
        public string $field,
        public string $code,
        public string $message,
        public array $limits = [],
    ) {}

    public function isUnknownField(): bool
    {
        return $this->code === self::UNKNOWN_FIELD;
    }
}
