<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Override;

/** @internal */
final readonly class ListReader implements ValueReader
{
    private const int MAX_LENGTH = 1_000;

    public function __construct(private ValueReader $item, private Length $length = new Length(0, self::MAX_LENGTH)) {}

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
}
