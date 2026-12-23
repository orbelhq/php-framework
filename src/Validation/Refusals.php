<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * What is wrong with an input, by field.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Refusals
{
    /** @var array<string, list<string>> */
    public private(set) array $messages = [];

    public function add(string $field, string $message): void
    {
        $this->messages[$field][] = $message;
    }
}
