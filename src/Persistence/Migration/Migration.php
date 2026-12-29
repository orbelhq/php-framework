<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

/** @internal */
final readonly class Migration
{
    /** @param list<string> $steps the statements that are done one by one */
    public function __construct(public string $name, public array $steps) {}
}
