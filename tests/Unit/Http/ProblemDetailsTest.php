<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProblemDetailsTest extends TestCase
{
    #[TestWith([402, 'Payment Required'])]
    #[TestWith([410, 'Gone'])]
    #[TestWith([414, 'URI Too Long'])]
    #[TestWith([418, "I'm a teapot"])]
    #[TestWith([423, 'Locked'])]
    #[TestWith([424, 'Failed Dependency'])]
    #[TestWith([425, 'Too Early'])]
    #[TestWith([428, 'Precondition Required'])]
    #[TestWith([431, 'Request Header Fields Too Large'])]
    #[TestWith([451, 'Unavailable For Legal Reasons'])]
    #[TestWith([501, 'Not Implemented'])]
    #[TestWith([505, 'HTTP Version Not Supported'])]
    #[TestWith([506, 'Variant Also Negotiates'])]
    #[TestWith([508, 'Loop Detected'])]
    #[TestWith([510, 'Not Extended'])]
    #[TestWith([511, 'Network Authentication Required'])]
    public function testTheTitleIsTheReasonPhraseOfTheStatus(int $status, string $title): void
    {
        self::assertSame($title, $this->title($status));
    }

    #[TestWith([499, 'Bad Request'])]
    #[TestWith([599, 'Internal Server Error'])]
    #[TestWith([299, 'Internal Server Error'])]
    public function testAStatusWithoutAPhraseTakesTheOneOfItsClass(int $status, string $title): void
    {
        self::assertSame($title, $this->title($status));
    }

    private function title(int $status): mixed
    {
        $body = Json::decode((string) ProblemDetails::response($status, 'Something.')->getBody());

        return $body['title'] ?? null;
    }

    public function testAnUnexpectedErrorTellsItsClassAndMessageInDebug(): void
    {
        $shown = self::problemOf(new RuntimeException('Disk is full'), true);

        self::assertSame(RuntimeException::class, $shown['exception'] ?? null);
        self::assertSame('Disk is full', $shown['detail'] ?? null);
    }

    public function testTheMessageOfASystemThatIsNotUtf8IsStillTold(): void
    {
        $shown = self::problemOf(new RuntimeException("Acc\xE8s refus\xE9"), true);

        self::assertSame("Acc\u{FFFD}s refus\u{FFFD}", $shown['detail'] ?? null);
    }

    public function testAnUnexpectedErrorTellsItsTraceInDebug(): void
    {
        self::assertIsList(self::problemOf(new RuntimeException('Disk is full'), true)['trace'] ?? null);
    }

    public function testAnUnexpectedErrorTellsNothingOutOfDebug(): void
    {
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500],
            self::problemOf(new RuntimeException('Disk is full'), false),
        );
    }

    /**
     * @return array<mixed>
     */
    private static function problemOf(RuntimeException $error, bool $debug): array
    {
        return Json::decode((string) ProblemDetails::fromThrowable($error, $debug)->getBody());
    }
}
