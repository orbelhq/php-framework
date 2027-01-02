<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use BackedEnum;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/** @internal */
final readonly class ChoiceReader implements ValueReader
{
    /** @param list<BackedEnum|string> $choices */
    public function __construct(private array $choices) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): BackedEnum|string|null
    {
        if (get_debug_type($sent) !== $this->type()) {
            $path->refuse('wrong_type', $this->type() === 'int' ? 'must be a whole number' : 'must be a text');

            return null;
        }

        $choice = array_find($this->choices, static fn(BackedEnum|string $one): bool => self::written($one) === $sent);

        if ($choice === null) {
            $written = array_map(self::written(...), $this->choices);
            $path->refuse('unknown_choice', 'must be one of: ' . implode(', ', $written), ['choices' => $written]);
        }

        return $choice;
    }

    /** @return 'int'|'string' the choices all have the same one */
    private function type(): string
    {
        $first = array_first($this->choices);

        return $first instanceof BackedEnum && is_int($first->value) ? 'int' : 'string';
    }

    private static function written(BackedEnum|string $choice): int|string
    {
        return $choice instanceof BackedEnum ? $choice->value : $choice;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        $written = array_map(self::written(...), $this->choices);

        return new Schema(['type' => $this->type() === 'int' ? 'integer' : 'string', 'enum' => $written]);
    }
}
