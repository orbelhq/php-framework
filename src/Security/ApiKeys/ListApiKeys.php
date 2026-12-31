<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Domain\ListOf;
use Orbel\Persistence\Reads;

/** @internal */
final readonly class ListApiKeys
{
    private const string ACTIVE = 'FROM api_keys WHERE user_id = ? AND expires_at > ? ORDER BY created_at DESC';

    public function __construct(private Reads $reads) {}

    /** @return Page<ApiKeyView> */
    #[ListOf(ApiKeyView::class)]
    public function run(Caller $caller, PageRequest $page): Page
    {
        return $this->reads->page($page)->of(ApiKeyView::class, self::ACTIVE, $caller->id, $caller->now);
    }
}
