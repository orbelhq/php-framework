<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Orbel\Http\Client\ServiceFailed;
use Orbel\Notifications\EmailMessage;
use Orbel\Tests\Http\Client\Answers;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EmailMessageTest extends TestCase
{
    #[TestWith(["ada@example.com\r\nBcc: eve@example.com", 'Bread'], 'a line break in the address')]
    #[TestWith(['ada@example.com>, <eve@example.com', 'Bread'], 'two addresses')]
    #[TestWith(['ada@example.com> NOTIFY=SUCCESS', 'Bread'], 'an order for the server')]
    #[TestWith(["ada@example.com\0", 'Bread'], 'a zero byte')]
    #[TestWith(['', 'Bread'], 'no address')]
    #[TestWith(['ada@example.com', "Bread\nBcc: eve@example.com"], 'a line break in the subject')]
    #[TestWith(['ada@example.com', "Bread\rBcc: eve@example.com"], 'a line break of an old system')]
    #[TestWith(['ada@example.com', "Bread \x80"], 'a subject that is not in UTF-8')]
    public function testRefusesAWrongPartForGood(string $to, string $subject): void
    {
        $email = new EmailMessage($to, $subject, 'Hello');

        $error = Answers::failureOf($email->refuseWrongParts(...));

        self::assertTrue($error instanceof ServiceFailed && $error->isForGood);
        self::assertDoesNotMatchRegularExpression('/ada|eve/', $error->getMessage());
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsLineBreaksInTheText(): void
    {
        new EmailMessage('ada@example.com', 'Bread', "Hello\r\nAda", "<p>Noël</p>\n")->refuseWrongParts();
    }
}
