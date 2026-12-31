<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

/** Carries a channel that this project adds. */
final class LetterPost
{
    /** @var list<Letter> */
    public private(set) array $sent = [];

    public function send(Letter $letter): void
    {
        $this->sent[] = $letter;
    }
}
