<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Override;

/**
 * Gives a test the same answer to every call, and sends nothing. It does not know the settings nor the transaction.
 *
 * @internal
 */
final class FakeClient implements Client
{
    /** @var list<HttpRequest> */
    public private(set) array $sent = [];

    public function __construct(private readonly HttpResponse $answer) {}

    #[Override]
    public function send(HttpRequest $request): HttpResponse
    {
        ServiceAddress::read($request->url);
        $this->sent[] = $request;

        return $this->answer->orThrow("The fake service answered {$this->answer->status}.");
    }
}
