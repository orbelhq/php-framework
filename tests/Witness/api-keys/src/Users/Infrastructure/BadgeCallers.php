<?php

declare(strict_types=1);

namespace Payments\Users\Infrastructure;

use Orbel\Http\Server\Callers;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Persistence\Reads;
use Override;

final readonly class BadgeCallers implements Callers
{
    private const string START = 'Badge ';

    public function __construct(private Reads $reads) {}

    #[Override]
    public function findUserId(IncomingRequest $request): ?string
    {
        $proof = $request->header('Authorization');

        if (!str_starts_with($proof, self::START)) {
            return null;
        }

        $rows = $this->reads->rows('SELECT id FROM users WHERE id = ?', substr($proof, strlen(self::START)));

        return $rows === [] ? null : $rows[0]->text('id');
    }
}
