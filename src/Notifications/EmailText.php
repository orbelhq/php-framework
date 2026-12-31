<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use DateTimeImmutable;
use Orbel\Config\EmailSender;

/**
 * An e-mail as its server reads it: https://www.rfc-editor.org/rfc/rfc5322
 *
 * @internal
 */
final readonly class EmailText
{
    private const string LINE_BREAK = "\r\n";

    /** So 52 characters in base64: a line has 76 at most, with the name of its header. */
    private const int BYTES_OF_A_WORD = 39;

    /** @param string $id the same one at each try (B13) */
    public function __construct(
        private EmailMessage $message,
        private EmailSender $from,
        private string $id,
        private DateTimeImmutable $date,
    ) {}

    public function text(): string
    {
        return implode(self::LINE_BREAK, [
            'Date: ' . $this->date->format(DATE_RFC2822),
            'From: ' . $this->sender(),
            "To: <{$this->message->to}>",
            'Subject: ' . self::encoded($this->message->subject),
            "Message-ID: <{$this->id}>",
            'MIME-Version: 1.0',
            $this->body(),
        ]);
    }

    private function sender(): string
    {
        $name = $this->from->name === '' ? '' : self::encoded($this->from->name) . self::LINE_BREAK . ' ';

        return "{$name}<{$this->from->address}>";
    }

    /** https://www.rfc-editor.org/rfc/rfc2047#section-2 */
    private static function encoded(string $text): string
    {
        $words = [];

        for ($start = 0; $start < strlen($text); $start += strlen($word)) {
            $word = mb_strcut($text, $start, self::BYTES_OF_A_WORD, 'UTF-8');
            $words[] = '=?UTF-8?B?' . base64_encode($word) . '?=';
        }

        return implode(self::LINE_BREAK . ' ', $words);
    }

    private function body(): string
    {
        $text = self::part('plain', $this->message->text);

        if ($this->message->html === null) {
            return $text;
        }

        // No text can hold these two signs side by side once it is encoded.
        $boundary = '=_' . hash('xxh128', $this->id);

        return implode(self::LINE_BREAK, [
            'Content-Type: multipart/alternative;',
            " boundary=\"{$boundary}\"",
            '',
            "--{$boundary}",
            $text,
            "--{$boundary}",
            self::part('html', $this->message->html),
            "--{$boundary}--",
            '',
        ]);
    }

    /** https://www.rfc-editor.org/rfc/rfc2045#section-6.7 */
    private static function part(string $kind, string $text): string
    {
        return implode(self::LINE_BREAK, [
            "Content-Type: text/{$kind}; charset=utf-8",
            'Content-Transfer-Encoding: quoted-printable',
            '',
            quoted_printable_encode((string) preg_replace('/\r\n|\r|\n/', self::LINE_BREAK, $text)),
        ]);
    }
}
