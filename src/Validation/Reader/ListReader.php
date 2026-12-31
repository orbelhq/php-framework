<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Validation\FieldPath;
use Orbel\Validation\Length;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;

/** @internal */
final readonly class ListReader implements ValueReader
{
    public function __construct(private ValueReader $item, private Length $length) {}

    /** @return ?list<mixed> */
    #[Override]
    public function read(mixed $sent, FieldPath $path): ?array
    {
        if (!is_array($sent) || !array_is_list($sent)) {
            $path->refuse('wrong_type', 'must be a list');

            return null;
        }

        if (!$this->length->check(count($sent), 'items', $path)) {
            return null;
        }

        $items = [];

        foreach ($sent as $position => $item) {
            $items[] = $this->item->read($item, $path->in($position));
        }

        return $path->isRefused() ? null : $items;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return new Schema([
            'type' => 'array',
            'items' => $this->item->schema($named),
            ...($this->length->min === 0 ? [] : ['minItems' => $this->length->min]),
            'maxItems' => $this->length->max,
        ]);
    }
}
