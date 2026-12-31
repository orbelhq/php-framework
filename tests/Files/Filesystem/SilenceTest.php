<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\Filesystem\Silence;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class SilenceTest extends TestCase
{
    private const int SECOND = 1_000_000_000;

    #[DoesNotPerformAssertions]
    public function testWaitsAlmostTenSeconds(): void
    {
        new Silence(4, start: 0, mostSeconds: 10)->refuseWhenTooLong(4, 10 * self::SECOND - 1);
    }

    public function testStopsAfterTenSecondsWithoutAByte(): void
    {
        $this->expectExceptionObject(new FileStoreUnavailable('S3 moved no byte for 10 seconds.'));

        new Silence(4, start: 0, mostSeconds: 10)->refuseWhenTooLong(4, 10 * self::SECOND);
    }

    #[DoesNotPerformAssertions]
    public function testCountsAgainFromTheLastByte(): void
    {
        $silence = new Silence(4, start: 0, mostSeconds: 10);

        $silence->refuseWhenTooLong(5, 9 * self::SECOND);
        $silence->refuseWhenTooLong(5, 18 * self::SECOND);
    }
}
