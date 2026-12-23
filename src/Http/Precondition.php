<?php

declare(strict_types=1);

namespace Orbel\Http;

use Closure;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The condition of a write: `If-Match` names the version of the resource that the client read, so that it never
 * overwrites a change it has not seen (RFC 9110 §13.1). A controller names it by its type, and the table checks it on
 * the row that it holds:
 *
 * ```php
 * public function update(int $id, UpdateParams $params, Precondition $condition): UserResponse
 * {
 *     return UserResponse::of($this->users->update($id, $params, $condition->on(UserResponse::of(...))));
 * }
 * ```
 */
final readonly class Precondition
{
    public function __construct(private ServerRequestInterface $request) {}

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
                $check(ETag::of(Json::ok($response($model))));
            }
        };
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
        $expected = $this->request->getHeaderLine('If-Match');
        $unexpected = $this->request->getHeaderLine('If-None-Match');

        if ($expected !== '' && !ETag::match($expected, $tag)) {
            throw new HttpException(412, 'If-Match does not name the current version of the resource: read it again, '
                . 'then retry.');
        }

        if ($unexpected !== '' && ETag::noneMatch($unexpected, $tag)) {
            throw new HttpException(412, 'If-None-Match names the current version of the resource: it was not '
                . 'changed.');
        }
    }
}
