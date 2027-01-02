<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use Orbel\Application\ActionMethod;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\FileId;
use Orbel\Http\Message\Accept;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\AdmittedRequest;
use Orbel\Http\Server\Body\BodyReader;
use Orbel\Http\Server\Body\FormBodyReader;
use Orbel\Http\Server\Body\JsonBodyReader;
use Orbel\Http\Server\Body\UploadPlaces;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\RefusalLog;
use Orbel\Http\Server\RequestScope;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\SignedRequests;
use Orbel\Security\Authentication;
use Override;

/** @internal */
final readonly class ActionEndpoint implements Endpoint
{
    private function __construct(
        private Route $route,
        private ArgumentResolver $input,
        private NamedAction $action,
        private Guards $guards,
        private ActionRunner $runner,
        private BodyReader $body,
        private ActionAnswer $answer,
    ) {}

    /** @param Closure(class-string): object $build gives the action and the guards of a route */
    public static function of(
        Route $route,
        ActionMethod $call,
        Closure $build,
        ActionRunner $runner,
        ActionAnswer $answer,
    ): self {
        $input = ArgumentResolver::of($route, $call);
        $action = $build($call->action);
        $places = new UploadPlaces(RouteTime::mostSecondsOf($route));

        return new self(
            $route,
            $input,
            new NamedAction($call->action, $route->sendsFile ? $call->fileOn($action) : $call->on($action)),
            Guards::of($route->guards, $build),
            $runner,
            $input->files === []
                ? new JsonBodyReader($route->maxBytes)
                : new FormBodyReader($input->files, $route->maxBytes, $places),
            $answer,
        );
    }

    #[Override]
    public function admit(RequestScope $scope, Authentication $known): AdmittedRequest
    {
        $caller = $known->caller;

        if ($caller->id === '' && !$this->route->isPublic) {
            throw Problem::notSignedIn($known->refusal);
        }

        if (!$known->isAccepted($this->route->programs)) {
            RefusalLog::forbidden($caller, $this->route->path);

            throw new Problem(403, 'caller_not_accepted', 'This address does not accept this kind of caller. Sign in.');
        }

        if ($this->route->asksRecentLogin && !$known->isRecent()) {
            RefusalLog::forbidden($caller, $this->route->path);

            throw new Problem(403, 'recent_login_required', $known->isByPinAlone()
                ? 'A PIN is not enough to do this. Sign in another way.'
                : 'Sign in again to do this.');
        }

        return new AdmittedRequest(
            $caller,
            fn(IncomingRequest $seen): OutgoingResponse => $this->serve($scope, $seen, $known),
        );
    }

    private function serve(RequestScope $scope, IncomingRequest $seen, Authentication $known): OutgoingResponse
    {
        $scope->steps->enter(RequestStep::Guards);
        $this->guards->check($seen);
        $scope->steps->enter(RequestStep::Input);

        if (!$this->route->sendsFile) {
            Accept::check($scope->request->header('Accept'));
        }

        return $this->body->inTurn(
            $scope->request,
            $known->caller,
            fn(): OutgoingResponse => $this->serveInput($scope, $known),
        );
    }

    private function serveInput(RequestScope $scope, Authentication $known): OutgoingResponse
    {
        $caller = $known->caller;

        if ($known->program?->kind === SignedRequests::class) {
            SignedRequests::checkBody($scope->request, $this->body->maxBytes, $caller);
        }

        $received = $this->body->read($scope->request);
        $input = $this->input->read($scope->request, $scope->match->values, $received->fields);
        $preconditions = $this->runner->readPreconditions($scope, $caller, $received->content);
        $scope->steps->enter(RequestStep::RouteLimits);
        $scope->limits->countForThisRoute($known, $input->fields());
        $transaction = function () use ($scope, $caller, $preconditions, $input): OutgoingResponse {
            $scope->steps->enter(RequestStep::Transaction);

            return $this->runner->run($this->route, $preconditions, fn() => $this->act($scope, $caller, $input));
        };
        $run = fn(): OutgoingResponse => $this->runner->withFiles($this->action->name, $received->files, $transaction);

        return $scope->limits->protectAccount($known, $input->fields(), $run);
    }

    private function act(RequestScope $scope, Caller $caller, Arguments $input): OutgoingResponse
    {
        $shown = $scope->inAction(fn(): View|Page|FileId|null => ($this->action->run)($caller, ...$input->all()));
        $scope->steps->enter(RequestStep::Response);

        return $this->answer->to($scope->request, $shown);
    }
}
