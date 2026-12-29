<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;

/** @internal */
interface Command
{
    /**
     * @param list<string> $words what the person wrote after its name
     * @param Closure(string): void $say shows a sentence to this person
     */
    public function run(array $words, Closure $say): void;
}
