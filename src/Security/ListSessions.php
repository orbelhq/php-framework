<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Domain\ListOf;
use Orbel\Persistence\Reads;

/** @internal */
final readonly class ListSessions
{
    private const string OPEN = 'SELECT id, device_name, method, created_at, expires_at, '
        . 'CASE WHEN token_hash = ? THEN 1 ELSE 0 END AS is_current '
        . 'FROM user_sessions WHERE user_id = ? AND ' . SqlSessions::IS_OPEN . ' ORDER BY created_at DESC';

    public function __construct(private Reads $reads) {}

    /** @return Page<SessionView> */
    #[ListOf(SessionView::class)]
    public function run(Caller $caller, ListSessionsInput $input): Page
    {
        $current = BearerToken::in($input->authorization)?->hash;

        $values = [$current, $caller->id, $caller->now];

        return $this->reads->page($input->page)->of(SessionView::class, self::OPEN, ...$values);
    }
}
