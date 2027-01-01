<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use Orbel\Application\Caller;
use Orbel\Files\ActionFiles;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\AdmittedRequest;
use Orbel\Http\Server\Body\LargeBodies;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\RequestScope;
use Orbel\Http\Webhooks\ReceivedWebhook;
use Orbel\Http\Webhooks\ReceivedWebhooks;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Http\Webhooks\WebhookVerifier;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Routing\Route;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\Authentication;
use Orbel\Security\Limits\PartitionKey;
use Override;

/**
 * Answers a service: its signature replaces the session (B14).
 *
 * @internal
 */
final readonly class WebhookEndpoint implements Endpoint
{
    /** @param array<string, WebhookAction> $actions by type of webhook */
    public function __construct(
        private Route $route,
        private WebhookVerifier $verifier,
        private array $actions,
        private RouteTransaction $transaction,
        private ReceivedWebhooks $received,
        private ActionFiles $files,
    ) {}

    #[Override]
    public function admit(RequestScope $scope, Authentication $known): AdmittedRequest
    {
        $caller = Caller::system($known->caller->now, $known->caller->address);

        if (!$this->inTurn($scope, $caller, fn(): bool => $this->isSigned($scope, $caller))) {
            throw self::notSigned();
        }

        return new AdmittedRequest(
            $caller,
            fn(IncomingRequest $seen): OutgoingResponse => $this->serve($scope, $seen->caller),
        );
    }

    private function isSigned(RequestScope $scope, Caller $caller): bool
    {
        try {
            return $this->message($scope, $caller) !== null;
        } catch (Problem) {
            // The message is wrong, not its signature: the step that reads it says so.
            return true;
        }
    }

    /** Reads the message again: kept during the middlewares, it would hold its memory out of its turn (M3). */
    private function serve(RequestScope $scope, Caller $caller): OutgoingResponse
    {
        $scope->steps->enter(RequestStep::Input);

        return $this->inTurn($scope, $caller, function () use ($scope, $caller): OutgoingResponse {
            $webhook = $this->message($scope, $caller) ?? throw self::notSigned();
            $action = $this->actions[$webhook->type] ?? null;

            if ($action !== null) {
                $work = $action->receiving($webhook, $caller);
                $scope->steps->enter(RequestStep::Transaction);
                $transaction = fn(): mixed => $this->transaction->run(
                    $this->route,
                    fn(): mixed => $this->isNew($webhook, $caller) ? $scope->inAction($work) : null,
                );
                $this->files->during($action->name, [], $transaction);
            }

            return new OutgoingResponse(204);
        });
    }

    private function isNew(ReceivedWebhook $webhook, Caller $caller): bool
    {
        return $this->received->add($this->route->path, $webhook->id, $caller->now);
    }

    private function message(RequestScope $scope, Caller $caller): ?ReceivedWebhook
    {
        $request = $scope->request;
        $maxBytes = $this->route->maxBytes;
        $body = Body::text($request, $maxBytes);

        return $this->verifier->verify(new WebhookRequest($body, $caller->now, $request->header(...), $maxBytes));
    }

    private static function notSigned(): Problem
    {
        return Problem::unauthenticated('This webhook is not signed as expected.');
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function inTurn(RequestScope $scope, Caller $caller, Closure $work): mixed
    {
        $bodies = new LargeBodies(PartitionKey::ip($caller->address));

        return $bodies->run($scope->request, $this->route->maxBytes, $work);
    }
}
