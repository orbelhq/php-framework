<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Notifications\EmailMessage;
use Orbel\Tests\Http\Client\Answers;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Notifications\Mail\MailServer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Throwable;

final class SmtpEmailTest extends TestCase
{
    /** `p@ss` in base64, after the name and between two zeros, as PLAIN writes it. */
    private const string PASSWORD = 'AHNob3AAcEBzcw==';

    #[TestWith(['tls', 'smtps'], 'encrypted from the first byte')]
    #[TestWith(['starttls', 'smtp'], 'encrypted after STARTTLS')]
    public function testSendsAnEmail(string $kind, string $scheme): void
    {
        $server = MailServer::start($kind);

        self::assertSame('sent', $server->receive($scheme));

        $received = $server->received();
        self::assertStringContainsString(self::PASSWORD, $received);
        self::assertStringContainsString("MAIL FROM:<shop@example.com>\nRCPT TO:<ada@example.com>\nDATA\n", $received);
        self::assertStringContainsString("\nSubject: =?UTF-8?B?QnJlYWQ=?=\n", $received);
    }

    /** Somebody between the two programs can take the word STARTTLS away. */
    public function testGivesNothingToAServerThatCannotEncrypt(): void
    {
        $server = MailServer::start('clear');

        self::assertStringStartsWith(ServiceFailed::class . ': The call', $server->receive('smtp'));

        self::assertDoesNotMatchRegularExpression('/AUTH|MAIL/', $server->received());
    }

    public function testGivesNothingToAServerWhoseAuthorityIsUnknown(): void
    {
        $server = MailServer::start('tls');

        $error = self::failure($server->url('smtps'), 'ada@example.com');

        self::assertStringContainsString('certificate', $error->getMessage());
        self::assertSame('', $server->received());
    }

    #[TestWith(['RCPT', '451 later', ServiceUnavailable::class], 'the server is busy')]
    #[TestWith(['AUTH', '535 who is it?', ServiceUnavailable::class], 'the password changed')]
    #[TestWith(['MAIL', '530 sign in first', ServiceUnavailable::class], 'the server wants a password')]
    #[TestWith(['RCPT', '550 nobody', ServiceFailed::class . ' for good'], 'nobody has this address')]
    #[TestWith(['DATA', '554 spam', ServiceFailed::class . ' for good'], 'the message is refused')]
    public function testSaysWhetherARefusalLasts(string $command, string $answer, string $expected): void
    {
        $said = MailServer::start('tls', $command, $answer)->receive('smtps');

        self::assertStringStartsWith("{$expected}: The mail server ", $said);
    }

    /** Servers often repeat the address in their refusal. */
    public function testKeepsTheAddressOfThePersonOutOfItsErrors(): void
    {
        $said = MailServer::start('tls', 'RCPT', '550 nobody is ada@example.com')->receive('smtps');

        self::assertStringNotContainsString('ada', $said);
    }

    public function testKeepsThePasswordOutOfItsErrors(): void
    {
        $error = self::failure('smtps://shop:secret@' . Service::closed(), 'ada@example.com');

        self::assertDoesNotMatchRegularExpression('/ada|secret/', $error->getMessage());
    }

    /** Another server may take the second try: the reader of the e-mail recognizes it. */
    public function testKeepsTheNumberOfTheEmailAtEachTry(): void
    {
        $numbers = array_map(static function (MailServer $server): string {
            $server->receive('smtps');

            return (string) strstr((string) strstr($server->received(), 'Message-ID: '), "\n", true);
        }, [MailServer::start('tls'), MailServer::start('tls')]);

        self::assertMatchesRegularExpression('/\AMessage-ID: <\w{32}@example\.com>\z/', $numbers[0]);
        self::assertSame($numbers[0], $numbers[1]);
    }

    public function testRefusesAWrongAddressWithoutACall(): void
    {
        $error = self::failure('smtps://' . Service::closed(), "ada@example.com\r\nBcc: eve@example.com");

        self::assertStringContainsString('line break', $error->getMessage());
    }

    public function testSignsInOnlyWithAUser(): void
    {
        $server = MailServer::start('tls');

        self::assertSame('sent', $server->receive('smtps', signIn: ''));
        self::assertStringNotContainsString('AUTH', $server->received());
    }

    public function testLeavesAServerThatSaysNothing(): void
    {
        $url = MailServer::start('silent')->url('smtp');
        $start = hrtime(true);

        $error = self::failure($url, 'ada@example.com');

        self::assertInstanceOf(ServiceFailed::class, $error);
        self::assertLessThan(2.5, (hrtime(true) - $start) / 1e9);
    }

    /** The call has one second. */
    private static function failure(string $url, string $to): Throwable
    {
        $time = new CallTime();
        $client = MailServer::client($url, $time, new JobCalls());
        $send = static fn() => $client->send(new EmailMessage($to, 'Bread', 'Hello'));

        return Answers::failureOf(static fn() => $time->during(30, 1, $send));
    }
}
