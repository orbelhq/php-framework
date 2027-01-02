<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;
use RuntimeException;

final readonly class Fail
{
    private const int CALLS = 200;

    public function run(Caller $caller, FailureInput $input): void
    {
        $this->goDown($input->text, self::CALLS);
    }

    private function goDown(string $text, int $callsLeft): void
    {
        if ($callsLeft === 1) {
            throw new RuntimeException('The stock is unreadable.', previous: new RuntimeException('The disk is full.'));
        }

        $this->goDown($text, $callsLeft - 1);
    }
}
