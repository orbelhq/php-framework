<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Notifications\PushMessage;
use Orbel\Notifications\PushProvider;
use Override;
use Throwable;

final class AlphaPush implements PushProvider
{
    /** @var list<PushMessage> */
    public private(set) array $sent = [];

    /** @param array<string, Throwable> $errors by device */
    public function __construct(private array $errors = []) {}

    #[Override]
    public function send(PushMessage $push): void
    {
        $this->sent[] = $push;
        $error = $this->errors[(string) $push->to] ?? null;

        if ($error !== null) {
            throw $error;
        }
    }

    public function repair(): void
    {
        $this->errors = [];
    }
}
