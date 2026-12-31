<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Override;

/**
 * Says to the command `orbel` what the code of the project declares (A2).
 *
 * @internal
 */
final readonly class RoutesCommand implements Command
{
    /** @param Closure(): string $list in JSON */
    public function __construct(private Closure $list) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        if ($words !== ['--json']) {
            throw new InvalidArgumentException(
                'The program only writes routes --json. To read the list, run: orbel routes (A2).',
            );
        }

        $say(($this->list)());
    }
}
