<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class ForgottenDefault
{
    public function __construct(?string $note)
    {
        VisitWrong::when($note === '');
    }
}
