<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;

/** @internal */
final readonly class Feature
{
    /** @param ?class-string $otherwise the action that answers while the feature is closed */
    public function __construct(string $name, private ?string $otherwise)
    {
        if (preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/', $name) !== 1) {
            throw new LogicException("->feature('{$name}'): write a name such as 'instant-refund' (E13).");
        }
    }

    public function otherwise(): ?ActionMethod
    {
        return $this->otherwise === null ? null : ActionMethod::of($this->otherwise, 'run');
    }
}
