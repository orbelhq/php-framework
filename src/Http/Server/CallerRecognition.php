<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\ApiKeys\ApiKeyCallers;
use Orbel\Routing\Route;
use Orbel\Security\Authentication;
use Orbel\Security\CallerCheck;

/**
 * Says who calls: a session first, then a program.
 *
 * @internal
 */
final readonly class CallerRecognition
{
    /** @param ?ApiKeyCallers $apiKeys null when no route accepts a key */
    public function __construct(private CallerCheck $sessions, private ?ApiKeyCallers $apiKeys) {}

    public function of(Route $route, string $authorization, string $address): Authentication
    {
        $known = $this->sessions->authenticate($authorization, $address);

        // A key opens no session, so a public route does not look at it (J11).
        if ($known->caller->id !== '' || $route->isPublic) {
            return $known;
        }

        return $this->apiKeys?->authenticate($authorization, $known->caller) ?? $known;
    }

    /** Once the request is admitted: a refused one is not a use. */
    public function noteUse(Authentication $known): void
    {
        if ($known->program !== null) {
            $this->apiKeys?->noteUse($known->program, $known->caller->now);
        }
    }
}
