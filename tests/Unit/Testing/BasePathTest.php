<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Testing\TestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class BasePathTest extends TestCase
{
    /**
     * In its own process: the PHPStan rule tests load the Composer data of the PHPStan archive beside the project.
     */
    #[RunInSeparateProcess]
    public function testTheProjectIsTheRootPackageOfComposer(): void
    {
        self::assertSame(realpath(dirname(__DIR__, 3)), realpath($this->basePath()));
    }
}
