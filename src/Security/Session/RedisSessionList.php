<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Persistence\Statement\InvalidCursor;
use Override;

/** @internal */
final readonly class RedisSessionList implements SessionList
{
    public function __construct(private RedisSessions $sessions) {}

    #[Override]
    public function page(Caller $caller, ListSessionsInput $input): Page
    {
        $current = BearerToken::in($input->authorization)?->hash;
        $sessions = $this->after($caller, $input->page->cursor);
        $shown = array_slice($sessions, 0, $input->page->limit);
        $views = array_map(
            static fn(string $hash, StoredSession $one): SessionView => $one->view($hash === $current),
            array_keys($shown),
            array_values($shown),
        );

        return new Page($views, count($sessions) > count($shown) ? array_last($shown)?->position() : null);
    }

    /** @return array<string, StoredSession> the last opened first, by the hash of their token */
    private function after(Caller $caller, string $cursor): array
    {
        if ($cursor !== '' && preg_match('/\A\d{13}_[\da-f-]{36}\z/', $cursor) !== 1) {
            throw new InvalidCursor();
        }

        $sessions = $this->sessions->of($caller->id, $caller->now);
        uasort(
            $sessions,
            static fn(StoredSession $one, StoredSession $other): int => $other->position() <=> $one->position(),
        );

        return $cursor === ''
            ? $sessions
            : array_filter($sessions, static fn(StoredSession $one): bool => $one->position() < $cursor);
    }
}
