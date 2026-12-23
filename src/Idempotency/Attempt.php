<?php

declare(strict_types=1);

namespace Orbel\Idempotency;

use Orbel\Filesystem\Blocks;
use Orbel\Http\Actor;
use Orbel\Http\HttpException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

/**
 * A request with its `Idempotency-Key`: the row that keeps its answer, what it asks for, and a mark of its own, which
 * tells it from another request with the same key.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Attempt
{
    /** The text of the draft, `"8e03978e-…"`, or the same without its quotes, as most clients send it. */
    private const string KEY = '/^("?)([\x21\x23-\x5B\x5D-\x7E]{1,255})\1\z/';

    private function __construct(public string $id, public string $fingerprint, public string $owner) {}

    /**
     * @throws HttpException 400 when the request has no valid key
     */
    public static function of(ServerRequestInterface $request): self
    {
        if (preg_match(self::KEY, $request->getHeaderLine('Idempotency-Key'), $match) !== 1) {
            throw new HttpException(400, 'Send an Idempotency-Key, such as a new UUID, and the same one to try again.');
        }

        $place = [$request->getMethod(), $request->getUri()->getPath(), $match[2]];

        return new self(
            self::digest([self::actor($request), ...$place]),
            self::digest(self::asked($request)),
            bin2hex(random_bytes(16)),
        );
    }

    /**
     * Whose key it is: that of the {@see Actor} of the request, or else of its `Authorization`. Without either, every
     * client shares the keys, which only a random one tells apart.
     */
    private static function actor(ServerRequestInterface $request): string
    {
        $actor = $request->getAttribute(Actor::class);

        return $actor instanceof Actor
            ? 'actor ' . $actor->id
            : 'header ' . $request->getHeaderLine('Authorization');
    }

    /**
     * What the request asks for. PHP reads a form itself, and leaves its body empty.
     *
     * @return list<string>
     */
    private static function asked(ServerRequestInterface $request): array
    {
        $files = $request->getUploadedFiles();
        array_walk_recursive($files, static function (mixed &$file): void {
            $file = $file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK
                ? Blocks::hash($file->getStream())
                : '';
        });

        return [
            $request->getUri()->getQuery(),
            $request->getHeaderLine('Accept-Version'),
            Blocks::hash($request->getBody()),
            serialize([$request->getParsedBody(), $files]),
        ];
    }

    /**
     * @param list<string> $parts
     */
    private static function digest(array $parts): string
    {
        return hash('sha256', serialize($parts));
    }
}
