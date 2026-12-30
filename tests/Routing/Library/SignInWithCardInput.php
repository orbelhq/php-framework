<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

final class SignInWithCardInput
{
    public string $card;

    public string $code = 'right';
}
