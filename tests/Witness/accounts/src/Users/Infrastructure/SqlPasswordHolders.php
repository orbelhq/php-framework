<?php

declare(strict_types=1);

namespace Accounts\Users\Infrastructure;

use Accounts\Users\Application\PasswordHolder;
use Accounts\Users\Application\PasswordHolders;
use Accounts\Users\Domain\EmailAddress;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlPasswordHolders implements PasswordHolders
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function find(EmailAddress $email): ?PasswordHolder
    {
        $rows = $this->reads->rows('SELECT id, password_hash FROM users WHERE email = ?', $email);

        return $rows === [] ? null : new PasswordHolder($rows[0]->text('id'), $rows[0]->text('password_hash'));
    }
}
