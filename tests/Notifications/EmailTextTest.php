<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use DateTimeImmutable;
use Orbel\Config\EmailSender;
use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\EmailText;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EmailTextTest extends TestCase
{
    public function testWritesTheHeadersOfAnEmail(): void
    {
        $headers = strstr(self::written(new EmailMessage('ada@example.com', 'Bread', 'Hello')), "\r\n\r\n", true);

        self::assertSame(implode("\r\n", [
            'Date: Tue, 29 Dec 2026 10:00:00 +0000',
            'From: <shop@example.com>',
            'To: <ada@example.com>',
            'Subject: =?UTF-8?B?QnJlYWQ=?=',
            'Message-ID: <1@example.com>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: quoted-printable',
        ]), $headers);
    }

    #[TestWith(['Votre commande est partie'])]
    #[TestWith(['À demain, à table, déjà réservée pour Élodie et Noël, chez Zoé près de la forêt'], 'long')]
    #[TestWith(['=?UTF-8?B?QnJlYWQ=?='], 'one that looks encoded')]
    #[TestWith([''], 'none')]
    public function testKeepsTheSubject(string $subject): void
    {
        $text = self::written(new EmailMessage('ada@example.com', $subject, 'Hello'));

        $written = strstr(substr((string) strstr($text, 'Subject: '), strlen('Subject: ')), "\r\nMessage-ID", true);
        self::assertSame($subject, mb_decode_mimeheader((string) $written));
    }

    public function testWritesTheNameOfTheSender(): void
    {
        $email = new EmailMessage('ada@example.com', 'Bread', 'Hello');

        $written = self::written($email, 'Chez Noël <shop@example.com>');

        $name = base64_encode('Chez Noël');
        self::assertStringContainsString("\r\nFrom: =?UTF-8?B?{$name}?=\r\n <shop@example.com>\r\n", $written);
    }

    #[TestWith(["Hello\nAda\r\n.\rBye"], 'each line break')]
    #[TestWith(["À demain = à l'aube \nNoël"], 'accents, an equals sign and a space at the end of a line')]
    public function testKeepsTheText(string $text): void
    {
        $written = self::written(new EmailMessage('ada@example.com', 'Bread', $text));

        $read = quoted_printable_decode(substr((string) strstr($written, "\r\n\r\n"), 4));
        self::assertSame(preg_replace('/\r\n|\r|\n/', "\n", $text), str_replace("\r\n", "\n", $read));
    }

    /** RFC 5321 accepts 998 characters in a line, and RFC 2045 asks for 76. */
    public function testWritesShortLines(): void
    {
        $long = str_repeat('é', 1_000);

        $lines = explode("\r\n", self::written(new EmailMessage('ada@example.com', $long, $long, $long)));

        self::assertLessThanOrEqual(76, max(array_map(strlen(...), $lines)));
    }

    /** The last part is the best one: https://www.rfc-editor.org/rfc/rfc2046#section-5.1.4 */
    public function testWritesThePageAfterTheText(): void
    {
        $written = self::written(new EmailMessage('ada@example.com', 'Bread', 'Hello', '<p>Hello</p>'));

        self::assertMatchesRegularExpression(
            '~^Content-Type: multipart/alternative;\r\n boundary="(?<sign>\S+)"\r\n\r\n'
            . '--\k<sign>\r\nContent-Type: text/plain;.*\r\n\r\nHello\r\n'
            . '--\k<sign>\r\nContent-Type: text/html;.*\r\n\r\n<p>Hello</p>\r\n'
            . '--\k<sign>--\r\n\z~ms',
            $written,
        );
    }

    private static function written(EmailMessage $message, string $from = 'shop@example.com'): string
    {
        $date = new DateTimeImmutable('2026-12-29T10:00:00Z');

        return new EmailText($message, EmailSender::of($from), '1@example.com', $date)->text();
    }
}
