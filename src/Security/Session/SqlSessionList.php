<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Persistence\Reads;
use Override;

/** @internal */
final readonly class SqlSessionList implements SessionList
{
    private const string OPEN = 'SELECT id, device_name, method, created_at, expires_at, '
        . 'CASE WHEN token_hash = ? THEN 1 ELSE 0 END AS is_current '
        . 'FROM user_sessions WHERE user_id = ? AND ' . SqlSessions::IS_OPEN . ' ORDER BY created_at DESC';

    /** @param ?list<string> $openers null when the project asks no second proof */
    public function __construct(private Reads $reads, private ?array $openers) {}

    #[Override]
    public function page(Caller $caller, ListSessionsInput $input): Page
    {
        $values = [BearerToken::in($input->authorization)?->hash, $caller->id, $caller->now, $this->openers];

        return $this->reads->page($input->page)->of(SessionView::class, self::OPEN, ...$values);
    }
}
