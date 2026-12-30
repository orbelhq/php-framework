<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\EntryPoints;

use LogicException;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Next;
use Override;
use RequestOrder\Checkpoints\Application\Checkpoint;

final readonly class HeaderMiddleware implements Middleware
{
    #[Override]
    public function handle(IncomingRequest $request, Next $next): OutgoingResponse
    {
        $names = ['X-App-Version', 'Authorization', 'Cookie', 'Proxy-Authorization'];
        $read = array_map(static fn(string $name): string => "{$name}=" . self::read($request, $name), $names);
        Checkpoint::pass('HeaderMiddleware reads ' . implode(' ', $read));
        $response = $next->handle($request)->withHeader('X-Added', 'yes');

        foreach (['Content-Type', 'Cache-Control', 'X-Request-Id', 'X-Content-Type-Options'] as $name) {
            $response = self::replace($response, $name);
        }

        return $response;
    }

    private static function read(IncomingRequest $request, string $name): string
    {
        try {
            return $request->header($name);
        } catch (LogicException) {
            return '';
        }
    }

    private static function replace(OutgoingResponse $response, string $name): OutgoingResponse
    {
        try {
            return $response->withHeader($name, 'replaced');
        } catch (LogicException) {
            return $response;
        }
    }
}
