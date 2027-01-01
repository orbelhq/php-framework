<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Request;
use Orbel\Security\ApiKeys\ApiKeyCallers;
use Orbel\Security\ApiKeys\SignedRequests;
use Orbel\Security\Authentication;
use Orbel\Security\CallerCheck;

/**
 * Says who calls: a signature, a session, a key, or what the project recognizes.
 *
 * @internal
 */
final readonly class CallerRecognition
{
    /**
     * @param ?ApiKeyCallers $apiKeys null when no route accepts a program
     * @param ?SignedRequests $signedRequests null when no route accepts them
     */
    public function __construct(
        private CallerCheck $sessions,
        private ?ApiKeyCallers $apiKeys,
        private ?SignedRequests $signedRequests,
        private ProjectCallers $ofTheProject,
    ) {}

    public function of(RequestScope $scope): Authentication
    {
        [$route, $request] = [$scope->match->route, $scope->request];

        if (!$route->isPublic && $this->signedRequests !== null && SignedRequests::isIn($request)) {
            // Nobody else is looked for: a request has one caller (J62).
            $visitor = $this->sessions->authenticate('', $request->clientIp);

            return $this->signedRequests->authenticate($request, $visitor->caller, array_values($route->headers))
                ?? $visitor;
        }

        $known = $this->sessions->authenticate($scope->authorization(), $request->clientIp);

        // Only a session is looked at on a public route (J11).
        if ($known->caller->id !== '' || $route->isPublic) {
            return $known;
        }

        return $this->program(
            new IncomingRequest($route->path, $known->caller, $request->header(...)),
            $route->programs,
        ) ?? $known;
    }

    /**
     * For an address that is not a route. A signature opens nothing there: it covers this address, and not the ones
     * of the routes that it leads to.
     *
     * @param list<class-string> $programs
     */
    public function withoutRoute(Request $request, string $address, array $programs): Authentication
    {
        $known = $this->sessions->authenticate($request->header('Authorization'), $request->clientIp);

        return $known->caller->id === ''
            ? $this->program(new IncomingRequest($address, $known->caller, $request->header(...)), $programs) ?? $known
            : $known;
    }

    /** @param list<class-string> $programs the ones that the address accepts */
    private function program(IncomingRequest $request, array $programs): ?Authentication
    {
        return $this->apiKeys?->authenticate($request->header('Authorization'), $request->caller)
            ?? $this->ofTheProject->authenticate($request, $programs);
    }

    /** Once the request is admitted: a refused one uses nothing. */
    public function noteUse(RequestScope $scope, Authentication $known): void
    {
        if ($known->program?->id === null) {
            return;
        }

        if ($known->program->kind === SignedRequests::class && !$scope->match->route->isRead) {
            $this->signedRequests?->spendNonce($scope->request, $known->caller);
        }

        $this->apiKeys?->noteUse($known->program, $known->caller->now);
    }
}
