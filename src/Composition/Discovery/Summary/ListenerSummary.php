<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

/** @internal */
final readonly class ListenerSummary
{
    /**
     * @param ?string $domain null for a listener of a package
     * @param class-string $event
     * @param class-string $action
     */
    public function __construct(public ?string $domain, public string $event, public string $action) {}
}
