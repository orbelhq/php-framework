<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Config\Settings;
use Orbel\Routing\WebhookService;

/**
 * Checks what one service signs, with the secrets of this service only (B14).
 *
 * @internal
 */
final readonly class WebhookVerifier
{
    private const int MOST_SECRETS = 2;

    /** @param list<string> $secrets the new one, then the old one while it changes */
    private function __construct(private WebhookSignature $signature, private array $secrets) {}

    /** @param Closure(class-string): object $build gives the signature that a project writes */
    public static function of(WebhookService $service, Settings $settings, Closure $build): self
    {
        $signature = $service->signature === null ? new StandardSignature() : $build($service->signature);

        if (!$signature instanceof WebhookSignature) {
            throw new LogicException(
                "{$service->signature} does not check a signature. Write: implements WebhookSignature (B14).",
            );
        }

        $secrets = array_map(trim(...), explode(',', $settings->text($service->secret)));

        if (count($secrets) > self::MOST_SECRETS || in_array('', $secrets, true)) {
            throw new InvalidArgumentException(
                "{$service->secret} is wrong. Write one secret, or the new one, a comma, then the old one (B14).",
            );
        }

        if ($signature instanceof StandardSignature) {
            self::refuseWrongKeys($service->secret, $secrets);
        }

        return new self($signature, $secrets);
    }

    /** @param list<string> $secrets */
    private static function refuseWrongKeys(string $setting, array $secrets): void
    {
        try {
            array_walk($secrets, static fn(string $secret): string => StandardSignature::key($secret));
        } catch (InvalidArgumentException $mistake) {
            throw new InvalidArgumentException("{$setting} is wrong. {$mistake->getMessage()} (B14).");
        }
    }

    /** @return ?ReceivedWebhook null when no secret of the service signed it */
    public function verify(WebhookRequest $request): ?ReceivedWebhook
    {
        foreach ($this->secrets as $secret) {
            $webhook = $this->signature->verify($request, $secret);

            if ($webhook !== null) {
                return $webhook;
            }
        }

        return null;
    }
}
