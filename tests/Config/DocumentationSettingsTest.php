<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\CoreSettings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DocumentationSettingsTest extends TestCase
{
    public function testStaysClosedByDefault(): void
    {
        self::assertFalse(new CoreSettings([])->documentation->isPublic());
    }

    #[TestWith(['public', true])]
    #[TestWith(['off', false])]
    public function testOpensWhenTheProjectSaysSo(string $given, bool $isPublic): void
    {
        self::assertSame($isPublic, new CoreSettings(['OPENAPI' => $given])->documentation->isPublic());
    }

    public function testRefusesAnotherWordAtTheStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('OPENAPI is wrong. Write off or public (P2).');

        new CoreSettings(['OPENAPI' => 'on'])->check();
    }
}
