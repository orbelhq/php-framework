<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Logging;

use Orbel\Observability\Logging\FatalErrorFields;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FatalErrorFieldsTest extends TestCase
{
    #[TestWith([E_ERROR], 'too much memory')]
    #[TestWith([E_CORE_ERROR], 'an extension that fails')]
    #[TestWith([E_COMPILE_ERROR], 'a file that PHP cannot read')]
    public function testSaysWhereItStopped(int $type): void
    {
        $last = ['type' => $type, 'message' => 'It stopped', 'file' => '/a.php', 'line' => 7];

        self::assertSame([
            'exception.type' => 'fatal',
            'exception.message' => 'It stopped',
            'exception.stacktrace' => '/a.php:7',
        ], FatalErrorFields::of($last));
    }

    /** @param ?array{type: int, message: string, file: string, line: int} $last */
    #[TestWith([null], 'no error')]
    #[TestWith([['type' => E_WARNING, 'message' => 'Undefined key', 'file' => '/a.php', 'line' => 7]], 'a warning')]
    public function testSaysThatTheCodeStoppedByItself(?array $last): void
    {
        $fields = FatalErrorFields::of($last);

        self::assertSame('exit', $fields['exception.type'] ?? '');
        self::assertStringNotContainsString('Undefined key', implode('', $fields));
    }

    public function testKeepsNoValueOfTheCalls(): void
    {
        $text = "Uncaught RuntimeException: No stock in /app/a.php:7\nStack trace:\n#0 pay('secret')";

        $fields = FatalErrorFields::of(['type' => E_ERROR, 'message' => $text, 'file' => '/app/a.php', 'line' => 7]);

        self::assertSame('Uncaught RuntimeException: No stock in /app/a.php:7', $fields['exception.message']);
    }
}
