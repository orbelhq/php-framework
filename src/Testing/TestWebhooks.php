<?php

declare(strict_types=1);

namespace Orbel\Testing;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\Json;
use Orbel\Config\Settings;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Http\Webhooks\ReceivedWebhook;
use Orbel\Http\Webhooks\StandardSignature;
use Orbel\Routing\Route;
use Orbel\Routing\WebhookService;

/**
 * Signs a webhook as its service does, with the secret that the project gives to its tests (B14).
 *
 * @internal
 */
final readonly class TestWebhooks
{
    /** @param list<Route> $routes */
    public function __construct(private array $routes, private Settings $settings) {}

    public function request(string $address, ReceivedWebhook $webhook, DateTimeImmutable $now): Request
    {
        $body = Json::text(['type' => $webhook->type, 'data' => $webhook->data]);
        $time = (string) $now->getTimestamp();
        $key = $this->key($address, $webhook->type);

        return new Request('POST', $address, [
            'content-type' => 'application/json',
            'webhook-id' => $webhook->id,
            'webhook-timestamp' => $time,
            'webhook-signature' => StandardSignature::of($key, "{$webhook->id}.{$time}.{$body}"),
        ], IncomingBody::of($body));
    }

    private function key(string $address, string $type): string
    {
        $service = $this->service($address);

        if (!isset($service->actions[$type])) {
            throw new LogicException(
                "{$address} ignores {$type}, and answers 204. Write ->on('{$type}', …) in the routes (B16).",
            );
        }

        if ($service->signature !== null) {
            throw new LogicException(
                "{$address} has its own signature, {$service->signature}, and the core cannot sign as this service. "
                . 'Test the action with ->run(…) (B14).',
            );
        }

        // While a secret changes, the setting holds the new one, a comma, then the old one.
        return StandardSignature::key(trim(explode(',', $this->settings->text($service->secret))[0]));
    }

    private function service(string $address): WebhookService
    {
        $route = array_find(
            $this->routes,
            static fn(Route $route): bool => $route->webhook !== null && $route->path === $address,
        );

        return $route->webhook ?? throw new LogicException(
            "{$address} receives no webhook. Write Webhook::receive('{$address}', …) in the routes (B14).",
        );
    }
}
