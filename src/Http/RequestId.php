<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The id of a request: the `X-Request-Id` header of the client when it is a safe token, a new random id otherwise.
 * Every response carries it in `X-Request-Id`, and a controller receives it as a `RequestId` argument.
 */
final readonly class RequestId
{
    public const HEADER = 'X-Request-Id';

    private const SAFE = '/^[A-Za-z0-9._-]{1,64}\z/';

    public function __construct(public string $value) {}

    public static function from(ServerRequestInterface $request): self
    {
        $given = $request->getHeaderLine(self::HEADER);

        return new self(preg_match(self::SAFE, $given) === 1 ? $given : bin2hex(random_bytes(8)));
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
