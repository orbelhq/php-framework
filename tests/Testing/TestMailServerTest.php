<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Notifications\EmailMessage;
use Orbel\Testing\TestMailServer;
use PHPUnit\Framework\TestCase;

final class TestMailServerTest extends TestCase
{
    public function testKeepsTheEmailsInTheirOrder(): void
    {
        $server = new TestMailServer();
        $emails = [
            new EmailMessage('ann@example.com', 'First', 'Hello.'),
            new EmailMessage('tom@example.com', 'Second', 'Hello.'),
        ];

        array_walk($emails, $server->send(...));

        self::assertSame($emails, $server->emails);
    }

    public function testRefusesWhatARealServerNeverReceives(): void
    {
        $this->expectExceptionMessage('The subject of an e-mail has a line break (B13).');

        new TestMailServer()->send(new EmailMessage('ann@example.com', "Hello\nBcc: tom@example.com", 'Hello.'));
    }
}
