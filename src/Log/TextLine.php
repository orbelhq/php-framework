<?php

declare(strict_types=1);

namespace Orbel\Log;

/**
 * A line of the log for a person: the message, then as JSON the values of the context that it does not hold.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class TextLine
{
    /** The control characters, and the marks of Unicode that break a line, change the order of the text or hide. */
    private const string CONTROLS
        = '/[\p{Cc}\x{061C}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** In a message that is not UTF-8, any byte beyond ASCII can be a control character of an 8-bit terminal. */
    private const string BYTES = '/[\x00-\x1f\x7f-\xff]/';

    /** The control characters that have a short escape. */
    private const array ESCAPES = ["\n" => '\n', "\r" => '\r', "\t" => '\t'];

    /**
     * @param array<mixed> $context
     */
    public static function of(string $level, string $message, array $context): string
    {
        $left = Placeholders::left($message, $context);
        $text = Placeholders::fill($message, $context)
            . ($left === [] ? '' : ' ' . JsonLine::encoded($left, JSON_UNESCAPED_UNICODE));

        return sprintf('%s %s %s', gmdate('Y-m-d H:i:s'), strtoupper($level), self::escape($text));
    }

    /**
     * Writes the control characters of a message as escapes (`\n`, `\x1b`...): a value cannot start a forged line.
     */
    private static function escape(string $message): string
    {
        $unsafe = preg_match('//u', $message) === 1 ? self::CONTROLS : self::BYTES;

        return (string) preg_replace_callback($unsafe, self::escaped(...), $message);
    }

    /**
     * @param array<int|string, string> $match
     */
    private static function escaped(array $match): string
    {
        return self::ESCAPES[$match[0]] ?? '\x' . implode('\x', str_split(bin2hex($match[0]), 2));
    }
}
