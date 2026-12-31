<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * The mail server of the project, and who writes.
 *
 * @internal
 */
final readonly class EmailSettings
{
    /** TLS from the first byte: https://www.rfc-editor.org/rfc/rfc8314#section-3.3 */
    private const int PORT_IN_TLS = 465;

    /** TLS after STARTTLS: https://www.rfc-editor.org/rfc/rfc8314#section-3.1 */
    private const int PORT_OF_STARTTLS = 587;

    /** @param string $url without the user nor the password */
    private function __construct(
        public string $url,
        public string $hostAndPort,
        public string $user,
        #[SensitiveParameter]
        public string $password,
        public EmailSender $from,
    ) {}

    public static function of(#[SensitiveParameter] string $url, string $from): self
    {
        $parts = preg_match('~\Asmtps?://(?:[^/?#@]+@)?[^/?#@]+\z~', $url) === 1 ? parse_url($url) : false;

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException(
                'EMAIL_URL is written like smtps://user:password@mail.example.com:465. '
                . 'In the user and the password, write %40 for @ (B12).',
            );
        }

        $usualPort = $parts['scheme'] === 'smtps' ? self::PORT_IN_TLS : self::PORT_OF_STARTTLS;
        $hostAndPort = strtolower($parts['host']) . ':' . ($parts['port'] ?? $usualPort);
        $user = rawurldecode($parts['user'] ?? '');

        return new self(
            "{$parts['scheme']}://{$hostAndPort}",
            $hostAndPort,
            $user,
            rawurldecode($parts['pass'] ?? ''),
            EmailSender::of($from),
        );
    }
}
