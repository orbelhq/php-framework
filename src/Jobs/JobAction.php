<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Closure;
use Orbel\Application\Caller;
use Orbel\Routing\ActionMethod;

/**
 * An action that is ready to do its jobs.
 *
 * @internal
 */
final readonly class JobAction
{
    /** @param Closure(mixed...): mixed $action */
    private function __construct(public DeclaredJob $declared, private EventReader $fields, private Closure $action) {}

    /** @param Closure(class-string): object $build gives the action */
    public static function of(DeclaredJob $declared, Closure $build): self
    {
        $method = ActionMethod::of($declared->action, 'run');

        return new self($declared, EventReader::of($method), $method->on($build($declared->action)));
    }

    public function run(Caller $caller, string $payload): void
    {
        ($this->action)($caller, ...$this->fields->read($payload));
    }
}
