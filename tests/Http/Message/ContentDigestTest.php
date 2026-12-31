<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use Orbel\Http\Message\ContentDigest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ContentDigestTest extends TestCase
{
    /** The example of RFC 9530. */
    private const string BODY = "{\"hello\": \"world\"}\n";

    private const string DIGEST = 'sha-256=:RK/0qy18MlBSVnWgjwz6lZEWjP/lF5HF9bvEF8FabDg=:';

    #[TestWith([self::DIGEST, self::BODY], 'the digest of the body')]
    #[TestWith(['sha-512=:YQ==:, ' . self::DIGEST, self::BODY], 'after another digest')]
    #[TestWith(['', ''], 'no body')]
    public function testAcceptsTheRightDigest(string $header, string $body): void
    {
        self::assertTrue(ContentDigest::isRight($header, $body === '' ? [] : str_split($body, 5)));
    }

    #[TestWith([self::DIGEST, '{"hello": "word"}'], 'another body')]
    #[TestWith(['', self::BODY], 'a body without a digest')]
    #[TestWith(['sha-512=:YQ==:', self::BODY], 'only an unknown digest')]
    #[TestWith([self::DIGEST . ', ' . self::DIGEST, self::BODY], 'the same digest twice')]
    #[TestWith(['sha-256=RK/0qy18MlBSVnWgjwz6lZEWjP/lF5HF9bvEF8FabDg=', self::BODY], 'a digest without colons')]
    public function testRefusesAnythingElse(string $header, string $body): void
    {
        self::assertFalse(ContentDigest::isRight($header, $body === '' ? [] : str_split($body, 5)));
    }
}
