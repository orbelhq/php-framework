<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Closure;
use DomainException;
use InvalidArgumentException;
use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\Problem;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\AlreadyCancelled;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\StaleDraft;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * How an error becomes a problem document (RFC 9457).
 */
final class ProblemsTest extends TestCase
{
    private const string TYPE = 'https://example.com/problems/closed';

    /** The id of the request, that the log has too. */
    private const array INSTANCE = ['instance' => 'urn:orbel:request:7'];

    public function testAnErrorOfADomainThatImportsNothingHasAStatus(): void
    {
        self::answer(new StaleDraft('Read it again.'), [StaleDraft::class => 412])
            ->assertStatus(412)
            ->assertJson(self::problem('about:blank', 'Precondition Failed', 412)
                + ['detail' => 'Read it again.'] + self::INSTANCE);
    }

    public function testAProblemNamesItsTypeAndItsTitle(): void
    {
        self::answer(new AlreadyCancelled(7), [AlreadyCancelled::class => new Problem(410, self::TYPE, 'Closed')])
            ->assertStatus(410)
            ->assertJson(self::problem(self::TYPE, 'Closed', 410)
                + ['detail' => 'Order 7 is already cancelled.'] + self::INSTANCE);
    }

    public function testAProblemWithoutATitleKeepsTheOneOfItsStatus(): void
    {
        self::answer(new StaleDraft('Late.'), [StaleDraft::class => new Problem(409, self::TYPE)])
            ->assertJson(self::problem(self::TYPE, 'Conflict', 409) + ['detail' => 'Late.'] + self::INSTANCE);
    }

    public function testTheNearestClassOfTheErrorDecides(): void
    {
        $problems = [Throwable::class => 400, RuntimeException::class => 403, DomainException::class => 409];

        self::answer(new StaleDraft('Late.'), $problems)->assertStatus(409);
        self::answer(new RuntimeException('No.'), $problems)->assertStatus(403);
        self::answer(new InvalidArgumentException('No.'), $problems)->assertStatus(400);
    }

    public function testAnErrorThatNoProblemNamesIsStillAFault(): void
    {
        self::answer(new DomainException('Secret.'), [StaleDraft::class => 412])
            ->assertStatus(500)
            ->assertJson(self::problem('about:blank', 'Internal Server Error', 500) + self::INSTANCE);
    }

    #[TestWith([399])]
    #[TestWith([500])]
    public function testAProblemIsARefusal(int $status): void
    {
        $message = sprintf('A problem has a status from 400 to 499, not %d: any other error is a fault.', $status);
        $this->expectExceptionObject(new InvalidArgumentException($message));

        new Problem($status);
    }

    public function testTheFirstAndTheLastStatusOfARefusalAreAccepted(): void
    {
        self::assertSame([400, 499], [new Problem(400)->status, new Problem(499)->status]);
    }

    public function testAClassThatIsNoErrorStopsTheStart(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('stdClass is not a class of errors.'));

        Api::with()->problems([stdClass::class => 409]);
    }

    public function testAnErrorHasOneProblem(): void
    {
        $message = 'RuntimeException has two problems: give it one.';
        $this->expectExceptionObject(new InvalidArgumentException($message));

        Api::with()->problems([RuntimeException::class => 409])->problems([RuntimeException::class => 404]);
    }

    public function testTheTypeAndTheTitleOfAnHttpExceptionAreItsOwn(): void
    {
        $members = ['type' => self::TYPE, 'title' => 'Closed', 'status' => 200, 'detail' => 'Forged.', 'since' => 3];

        self::answer(new HttpException(409, 'Come back.')->withExtensions($members))
            ->assertJson(self::problem(self::TYPE, 'Closed', 409)
                + ['detail' => 'Come back.', 'since' => 3] + self::INSTANCE);
        self::answer(new HttpException(409, 'Come back.')->withExtensions(['type' => null, 'title' => 7]))
            ->assertJson(self::problem('about:blank', 'Conflict', 409) + ['detail' => 'Come back.'] + self::INSTANCE);
        self::answer(new HttpException(409)->withExtensions(['instance' => '/orders/7']))
            ->assertJsonPath('instance', '/orders/7');
    }

    public function testA401AlwaysHasAChallenge(): void
    {
        self::answer(new HttpException(401))->assertHeader('WWW-Authenticate', 'Bearer');
        self::answer(new HttpException(401)->withHeaders(['www-authenticate' => 'Basic realm="api"']))
            ->assertHeader('WWW-Authenticate', 'Basic realm="api"');
        self::answer(new HttpException(403))->assertHeader('WWW-Authenticate', '');
    }

    public function testA405NamesTheMethodsOfThePath(): void
    {
        self::answer(new HttpException(405)->withHeaders(['allow' => 'POST']))
            ->assertStatus(405)
            ->assertHeader('Allow', 'POST');

        $logger = new CollectingLogger();
        self::answer(new HttpException(405), [], $logger)->assertStatus(500);
        $fault = $logger->contexts[0]['exception'] ?? null;
        self::assertInstanceOf(LogicException::class, $fault);
        self::assertSame(
            "A 405 names the methods of its path: ->withHeaders(['Allow' => 'GET']).",
            $fault->getMessage(),
        );
        self::assertSame(405, $fault->getPrevious()?->getCode());
    }

    /**
     * @return array<string, int|string>
     */
    private static function problem(string $type, string $title, int $status): array
    {
        return ['type' => $type, 'title' => $title, 'status' => $status];
    }

    /**
     * @param array<class-string, int|Problem> $problems
     */
    private static function answer(
        Throwable $error,
        array $problems = [],
        LoggerInterface $logger = new NullLogger(),
    ): TestResponse {
        $app = Api::of([Route::get('/error', self::throwing($error))])->problems($problems);
        $app->container->instance(LoggerInterface::class, $logger);

        return new TestClient($app)->get('/error', ['X-Request-Id' => '7']);
    }

    private static function throwing(Throwable $error): Closure
    {
        return static fn(): never => throw $error;
    }
}
