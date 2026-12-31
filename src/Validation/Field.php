<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Validation\Reader\ValueReader;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;

/** @internal */
final readonly class Field
{
    /**
     * @param string $property where the value goes: the caller can know it under another name, such as `X-Shop`
     * @param array<string, mixed> $notes what the documentation adds, with the words of JSON Schema
     * @param mixed $whenMissing what the class cannot know, such as the limit of one route. `null` lets it decide
     */
    public function __construct(
        public string $property,
        public ValueReader $value,
        public bool $isRequired,
        private array $notes = [],
        public mixed $whenMissing = null,
    ) {}

    public function schema(NamedSchemas $named): Schema
    {
        $schema = $this->value->schema($named);

        foreach ($this->notes as $keyword => $note) {
            $schema = $schema->with($keyword, $note);
        }

        return $schema;
    }
}
