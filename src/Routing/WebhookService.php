<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * The service that sends webhooks to an address, and what the project does of them.
 *
 * @internal
 */
final class WebhookService
{
    /** @var ?class-string how it signs, when it does not follow Standard Webhooks */
    public ?string $signature = null;

    /** @var array<string, class-string> the actions, by type of webhook */
    public array $actions = [];

    /** @param string $secret the name of the setting that holds it, never the secret itself */
    public function __construct(public readonly string $secret) {}
}
