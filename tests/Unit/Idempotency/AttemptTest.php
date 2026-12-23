<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Idempotency;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Http\Actor;
use Orbel\Http\HttpException;
use Orbel\Idempotency\Attempt;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class AttemptTest extends TestCase
{
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['""'])]
    #[TestWith(['"open'])]
    #[TestWith(['one, two'])]
    public function testARequestWithoutAValidKeyIsRefused(?string $key): void
    {
        $request = new ServerRequest('POST', '/orders', $key === null ? [] : ['Idempotency-Key' => $key]);

        $this->expectExceptionObject(new HttpException(
            400,
            'Send an Idempotency-Key, such as a new UUID, and the same one to try again.',
        ));

        Attempt::of($request);
    }

    public function testAKeyHasUpTo255Characters(): void
    {
        $longest = str_repeat('k', 255);
        self::assertSame(64, strlen(Attempt::of(self::request()->withHeader('Idempotency-Key', $longest))->id));

        $this->expectException(HttpException::class);
        Attempt::of(self::request()->withHeader('Idempotency-Key', $longest . 'k'));
    }

    public function testAKeyBelongsToTheActorWhateverItsToken(): void
    {
        $as = static fn(string $actor, string $token): string => Attempt::of(self::request()
            ->withAttribute(Actor::class, new Actor($actor))
            ->withHeader('Authorization', $token))->id;

        self::assertSame($as('acme/7', 'Bearer a'), $as('acme/7', 'Bearer b'));
        self::assertNotSame($as('acme/7', 'Bearer a'), $as('other/7', 'Bearer a'));
        self::assertNotSame($as('', ''), Attempt::of(self::request())->id);
    }

    public function testEachAttemptHasItsOwnMark(): void
    {
        [$one, $two] = [Attempt::of(self::request()), Attempt::of(self::request())];

        self::assertSame([$one->id, $one->fingerprint], [$two->id, $two->fingerprint]);
        self::assertNotSame($one->owner, $two->owner);
        self::assertSame(32, strlen($one->owner));
    }

    public function testTheFieldsAndTheFilesOfAFormAreRead(): void
    {
        $form = static fn(string $field, string $file, int $error = UPLOAD_ERR_OK): string => Attempt::of(
            self::request()
                ->withParsedBody(['name' => $field])
                ->withUploadedFiles(['photos' => [new UploadedFile(Stream::create($file), 1, $error)]]),
        )->fingerprint;

        self::assertSame($form('Zoé', 'one'), $form('Zoé', 'one'));
        self::assertCount(4, array_unique([
            $form('Zoé', 'one'),
            $form('Zoé', 'two'),
            $form('Ana', 'one'),
            $form('Zoé', 'one', UPLOAD_ERR_NO_FILE),
        ]));
    }

    public function testTheVersionThatAHeaderAsksForIsRead(): void
    {
        $version = static fn(string $version): string => Attempt::of(
            self::request()->withHeader('Accept-Version', $version),
        )->fingerprint;

        self::assertNotSame($version('1'), $version('2'));
    }

    private static function request(): ServerRequestInterface
    {
        return new ServerRequest('POST', '/orders', ['Idempotency-Key' => 'one']);
    }
}
