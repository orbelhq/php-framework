<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Closure;
use Orbel\Application\Caller;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Events\EventReader;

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
        $method = $declared->actionMethod();

        return new self($declared, EventReader::of($method), $method->on($build($declared->action)));
    }

    /** @param Closure(mixed): void $use receives what the action gives back */
    public function then(Closure $use): self
    {
        $action = $this->action;

        return new self($this->declared, $this->fields, static fn(mixed ...$given) => $use($action(...$given)));
    }

    public function run(Caller $caller, string $payload): void
    {
        ($this->action)($caller, ...$this->fields->read($payload));
    }
}
