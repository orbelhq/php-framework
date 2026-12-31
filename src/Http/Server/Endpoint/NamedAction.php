<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\FileId;

/** @internal */
final readonly class NamedAction
{
    /**
     * @param class-string $name
     * @param Closure(mixed...): (View|Page<View>|FileId|null) $run
     */
    public function __construct(public string $name, public Closure $run) {}
}
