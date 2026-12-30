<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use LogicException;
use Orbel\Application\Caller;

/** What a middleware sees of a request. */
final readonly class IncomingRequest
{
    private const array SECRETS = ['authorization', 'cookie', 'proxy-authorization'];

    /**
     * @internal
     * @param string $route the address as its route writes it
     * @param Closure(string): string $headers
     */
    public function __construct(public string $route, public Caller $caller, private Closure $headers) {}

    /** Empty when the caller did not send it. */
    public function header(string $name): string
    {
        if (in_array(strtolower($name), self::SECRETS, true)) {
            throw new LogicException("A middleware does not read {$name}, that proves who calls (E20).");
        }

        return ($this->headers)($name);
    }
}
