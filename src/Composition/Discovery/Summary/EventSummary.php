<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Jobs\Events\EventFields;

/** @internal */
final readonly class EventSummary
{
    public ?string $domain;

    /** @var class-string */
    public string $event;

    /** @var list<FieldSummary> */
    public array $fields;

    /** @param class-string $event */
    public function __construct(string $event, ProjectFolder $project)
    {
        $this->domain = $project->domainOf($event);
        $this->event = $event;
        $this->fields = array_map(
            static fn(string $field): FieldSummary => FieldSummary::of($event, $field),
            EventFields::of($event),
        );
    }
}
