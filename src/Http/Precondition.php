<?php

declare(strict_types=1);

namespace Orbel\Http;

use Closure;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The condition of a write: `If-Match` names the version of the resource that the client read, so that it never
 * overwrites a change it has not seen (RFC 9110 §13.1). A controller names it by its type, and the service checks it
 * on the row that it holds:
 *
 * ```php
 * public function update(int $id, UpdateUserParams $params, Precondition $condition): UserResponse
 * {
 *     return UserResponse::of($this->users->update($id, $params, $condition->on(UserResponse::of(...))));
 * }
 * ```
 *
 * A model that has a version of its own, such as an aggregate, gives it instead, once it is read:
 * `$condition->version($order->version)`. Its response then names the same one, {@see Response::etag()}. An
 * `If-Match` that no handler compared is an error of the code: a logged `500`.
 */
final class Precondition
{
    private bool $isCompared = false;

    public function __construct(private readonly ServerRequestInterface $request) {}

    /**
     * What refuses with `412` a model that `If-Match` does not name, as a `GET` shows it, or that `If-None-Match`
     * does.
     *
     * @template T of object
     *
     * @param Closure(T): Response<T> $response how the API shows the model
     *
     * @return Closure(T): void
     */
    public function on(Closure $response): Closure
    {
        $check = $this->check(...);
        $isGiven = $this->isGiven();

        return static function (object $model) use ($response, $check, $isGiven): void {
            /** @var T $model */
            if ($isGiven) {
                $check(ETag::shown($response($model)));
            }
        };
    }

    /**
     * Refuses a version that `If-Match` does not name, by the strong comparison, or that `If-None-Match` does. The
     * write that follows still has to refuse a version that changed in the meantime, as `UPDATE ... WHERE version = ?`.
     *
     * @throws HttpException 412
     */
    public function version(int|string $version): void
    {
        $this->check(ETag::version($version));
    }

    /**
     * The number that `If-Match` names, for a use case that compares it itself and refuses with an error of its own
     * domain; null without `If-Match`, and for `*`, which any version matches.
     *
     * @throws HttpException 412 for a tag that no number has, 400 for several ones
     */
    public function expectedInt(): ?int
    {
        $version = $this->expectedString();

        if ($version === null) {
            return null;
        }

        return (string) (int) $version === $version ? (int) $version : throw self::outdated();
    }

    /**
     * The version that `If-Match` names, when it is a text: {@see expectedInt()}.
     *
     * @throws HttpException 412 for a weak tag, 400 for several ones
     */
    public function expectedString(): ?string
    {
        $this->isCompared = true;
        $header = $this->request->getHeaderLine('If-Match');

        if (!$this->request->hasHeader('If-Match') || trim($header) === '*') {
            return null;
        }

        $versions = ETag::versions($header);

        return count($versions) > 1
            ? throw new HttpException(400, 'Send one ETag in If-Match: this route compares one version.')
            : $versions[0] ?? throw self::outdated();
    }

    /**
     * @internal
     *
     * @throws LogicException when `If-Match` was sent and nothing compared it: its client would believe that nobody
     *     changed the resource
     */
    public function requireCompared(): void
    {
        if ($this->request->hasHeader('If-Match') && !$this->isCompared) {
            throw new LogicException('The handler takes a Precondition, and never compared the If-Match sent.');
        }
    }

    private static function outdated(): HttpException
    {
        return new HttpException(412, 'If-Match does not name the current version of the resource: read it again, '
            . 'then retry.');
    }

    private function isGiven(): bool
    {
        return $this->request->hasHeader('If-Match') || $this->request->hasHeader('If-None-Match');
    }

    /**
     * @throws HttpException 412 when the condition is false
     */
    private function check(string $tag): void
    {
        $this->isCompared = true;
        $expected = $this->request->getHeaderLine('If-Match');
        $unexpected = $this->request->getHeaderLine('If-None-Match');

        if ($this->request->hasHeader('If-Match') && !ETag::match($expected, $tag)) {
            throw self::outdated();
        }

        if ($unexpected !== '' && ETag::noneMatch($unexpected, $tag)) {
            throw new HttpException(412, 'If-None-Match names the current version of the resource: it was not '
                . 'changed.');
        }
    }
}
