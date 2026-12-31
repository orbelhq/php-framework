<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\WebhookService;

/** Receives what another service announces. */
final readonly class Webhook
{
    private function __construct(private string $path, private WebhookService $service) {}

    /** @param string $secret the name of the setting that holds it, such as `PAYMENT_WEBHOOK_SECRET` */
    public static function receive(string $path, string $secret): self
    {
        $service = new WebhookService($secret);
        Route::webhook($path, $service);

        return new self($path, $service);
    }

    /**
     * For a service that does not sign as https://www.standardwebhooks.com says.
     *
     * @param class-string $signature
     */
    public function signedBy(string $signature): self
    {
        $this->service->signature = $signature;

        return $this;
    }

    /**
     * `->on('payment.succeeded', MarkOrderPaid::class)`: the other types are ignored.
     *
     * @param class-string $action
     */
    public function on(string $type, string $action): self
    {
        if (isset($this->service->actions[$type])) {
            throw new LogicException("{$this->path}: {$type} has two actions. Keep one (B16).");
        }

        $this->service->actions[$type] = $action;

        return $this;
    }
}
