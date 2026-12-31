<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\FieldPath;
use Orbel\Validation\Length;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/** @internal */
final readonly class TextReader implements ValueReader
{
    private const int MAX_LENGTH = 10_000;

    public function __construct(private Length $length = new Length(0, self::MAX_LENGTH)) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): ?string
    {
        if (!is_string($sent)) {
            $path->refuse('wrong_type', 'must be a text');

            return null;
        }

        // A database cannot keep a zero byte.
        if (!mb_check_encoding($sent, 'UTF-8') || str_contains($sent, "\0")) {
            $path->refuse('wrong_format', 'must be a text in UTF-8, without a zero byte');

            return null;
        }

        return $this->length->check(mb_strlen($sent, 'UTF-8'), 'characters', $path) ? $sent : null;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return new Schema([
            'type' => 'string',
            ...($this->length->min === 0 ? [] : ['minLength' => $this->length->min]),
            'maxLength' => $this->length->max,
        ]);
    }
}
