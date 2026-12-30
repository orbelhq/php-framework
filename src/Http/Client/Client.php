<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

/** @internal */
interface Client
{
    /** @throws ServiceFailed|ServiceUnavailable when the answer is not a success */
    public function send(HttpRequest $request): HttpResponse;
}
