<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Testing\TestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class TestCaseTest extends TestCase
{
    /** Alone: PHPStan, which other tests load, brings the packages of its own archive. */
    #[RunInSeparateProcess]
    public function testTheProjectIsTheOneThatInstalledOrbel(): void
    {
        self::assertSame(dirname(__DIR__, 3), realpath($this->folder()));
    }
}
