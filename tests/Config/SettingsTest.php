<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\Settings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testGivesTheTextOfASetting(): void
    {
        self::assertSame('/tmp/cache', new Settings(['CACHE_FOLDER' => '/tmp/cache'])->text('CACHE_FOLDER'));
    }

    /** @param array<string, string> $given */
    #[TestWith([[]], 'absent')]
    #[TestWith([['CACHE_FOLDER' => '']], 'empty')]
    public function testNamesTheSettingThatIsMissing(array $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CACHE_FOLDER is missing.');

        new Settings($given)->text('CACHE_FOLDER');
    }

    public function testNeverShowsItsValues(): void
    {
        $shown = new Settings(['CARD_KEY' => 'secret'])->__debugInfo();

        self::assertSame(['given' => '1 settings'], $shown);
    }
}
