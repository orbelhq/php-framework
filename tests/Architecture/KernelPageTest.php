<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class KernelPageTest extends TestCase
{
    public function testSaysWhatTheCodeGives(): void
    {
        $howToWriteIt = 'Run `php tests/Architecture/write-ai-texts.php`, then read what changed.';

        self::assertStringEqualsFile(KernelPage::FILE, KernelPage::text(), $howToWriteIt);
    }
}
