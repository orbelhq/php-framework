<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Closure;
use LogicException;
use Orbel\Http\Client\Client;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Override;

/**
 * Refuses each call of a test without `Http::fake()`, and fails the test even when the project hides the refusal (B4).
 *
 * @internal
 */
final class UnexpectedCalls implements Client
{
    private ?LogicException $refusal = null;

    #[Override]
    public function send(HttpRequest $request): HttpResponse
    {
        $this->refusal = new LogicException(
            "The test calls {$request->url}, and a test calls nobody. Write Http::fake() first (B4).",
        );

        throw $this->refusal;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function failOnACallDuring(Closure $work): mixed
    {
        Http::start($this);

        try {
            return $work();
        } finally {
            $this->throwRefusal();
        }
    }

    private function throwRefusal(): void
    {
        $refusal = $this->refusal;
        // Its trace holds the whole project, which must end with its test.
        $this->refusal = null;

        if ($refusal !== null) {
            throw $refusal;
        }
    }
}
