<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

/** An event of the core: this target answered 410, and does not want the webhooks any more. */
final readonly class WebhookGone
{
    /** @internal */
    public function __construct(public string $targetId) {}
}
