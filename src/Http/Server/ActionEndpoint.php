<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use LogicException;
use Orbel\ApiKeys\SignedRequests;
use Orbel\Application\Caller;
use Orbel\Application\Json;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\Identifier;
use Orbel\Http\Message\Accept;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\RequestStep;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Security\Authentication;
use Orbel\Security\NewSession;
use Override;

/** @internal */
final readonly class ActionEndpoint implements Endpoint
{
    /**
     * @param Closure(mixed...): (View|Page<View>|null) $action
     * @param class-string $name the one of the action
     */
    private function __construct(
        private Route $route,
        private ArgumentResolver $input,
        private Closure $action,
        private Guards $guards,
        private ActionRunner $runner,
        private BodyReader $body,
        private string $name,
    ) {}

    /** @param Closure(class-string): object $build gives the action and the guards of a route */
    public static function of(Route $route, ActionMethod $call, Closure $build, ActionRunner $runner): self
    {
        $input = ArgumentResolver::of($route, $call);

        return new self(
            $route,
            $input,
            $call->on($build($call->action)),
            Guards::of($route->guards, $build),
            $runner,
            $input->files === []
                ? new JsonBodyReader($route->maxBytes)
                : new FormBodyReader($input->files, $route->maxBytes, new UploadPlaces($route->timeoutSeconds)),
            $call->action,
        );
    }

    #[Override]
    public function admit(RequestScope $scope, Authentication $known): AdmittedRequest
    {
        $caller = $known->caller;

        if ($caller->id === '' && !$this->route->isPublic) {
            throw Problem::notSignedIn();
        }

        if (!$known->isAccepted($this->route->programs)) {
            RefusalLog::forbidden($caller, $this->route->path);

            throw new Problem(403, 'caller_not_accepted', 'A program cannot use this address. Sign in.');
        }

        if ($this->route->asksRecentLogin && !$known->isRecent()) {
            RefusalLog::forbidden($caller, $this->route->path);

            throw new Problem(403, 'recent_login_required', 'Sign in again to do this.');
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
        Accept::check($scope->request->header('Accept'));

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
        $run = fn(): OutgoingResponse => $this->runner->withFiles($this->name, $received->files, $transaction);

        return $scope->limits->protectAccount($known, $input->fields(), $run);
    }

    private function act(RequestScope $scope, Caller $caller, Arguments $input): OutgoingResponse
    {
        $shown = $scope->inAction(fn(): View|Page|null => ($this->action)($caller, ...$input->all()));
        $scope->steps->enter(RequestStep::Response);

        return $this->response($scope->request, $shown);
    }

    /** @param View|Page<View>|null $shown */
    private function response(Request $request, View|Page|null $shown): OutgoingResponse
    {
        if ($shown === null) {
            return new OutgoingResponse(204);
        }

        $headers = ['Content-Type' => 'application/json'];

        if ($this->route->etag !== null) {
            $headers['ETag'] = self::version($shown, $this->route->etag);
        }

        if ($this->route->status === 201) {
            $headers['Location'] = $shown instanceof NewSession
                ? NewSession::LOCATION
                : $request->path . '/' . rawurlencode(self::id($shown));
        }

        return new OutgoingResponse($this->route->status, Json::write($shown), $headers);
    }

    private static function version(object $view, string $field): string
    {
        $version = get_object_vars($view)[$field] ?? null;

        return is_int($version) ? "\"{$version}\"" : throw new LogicException("\${$field} is not checked (E11).");
    }

    private static function id(object $view): string
    {
        $id = get_object_vars($view)['id'] ?? null;

        return $id instanceof Identifier ? $id->value : throw new LogicException('The id is not checked (E11).');
    }
}
