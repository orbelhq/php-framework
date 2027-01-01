<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Tools;

use Orbel\Application\Caller;
use Orbel\Security\Guard;

/**
 * Asks each guard once about a caller, even when many routes name it.
 *
 * @internal
 */
final class GuardAnswers
{
    /** @var array<string, array<class-string, bool>> by user, then by guard */
    private array $known = [];

    /** @param array<class-string, Guard> $guards */
    public function __construct(private readonly array $guards) {}

    /** @param list<class-string> $names */
    public function allow(array $names, Caller $caller): bool
    {
        return array_all($names, fn(string $name): bool
            => $this->known[$caller->id][$name] ??= ($this->guards[$name] ?? null)?->allows($caller) === true);
    }
}
