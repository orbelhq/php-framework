<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use LogicException;
use Orbel\Clock\SystemClock;
use Orbel\Composition\Substitutes;
use Orbel\Security\CallerCheck;
use Orbel\Security\UserProvider;
use Orbel\Tests\Composition\Package\Keyring\MoveKey;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\Users;
use Override;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use stdClass;

/** Composer remembers what it found, so each test has its own process. */
#[RunTestsInSeparateProcesses]
final class ServicesTest extends TestCase
{
    private const string NEW_PASSWORD = '{"door": "front", "code": "k1", "newPassword": "new hash"}';

    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    public function testRefusesAClassThatDoesNotFollowTheContract(): void
    {
        $this->expectExceptionObject(
            new LogicException('stdClass does not implement ' . UserProvider::class . ' (J64).'),
        );

        LentServices::to(new stdClass())->project->ownObjectOf(UserProvider::class, 'J64');
    }

    public function testAsksTheDomainOfTheUsersWhoCanSignIn(): void
    {
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), KeyringProject::folderWith('Members'));

        $refused = $project->signIn();

        self::assertSame([409, 'suspended_member'], [$refused->status, $refused->errorCode]);
    }

    public function testEndsThePartsOfThePackageWithANewPassword(): void
    {
        $folder = KeyringProject::folderWith('Members');
        $objects = [UserProvider::class => new Users()];
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder, [], self::substitutes($objects));

        $project->post('/v1/key-sessions', self::NEW_PASSWORD);

        self::assertSame(['k1', 'ForgetKey'], self::endedParts($project));
    }

    public function testEndsThePartsOfThePackageWithANewPasswordAfterASecondProof(): void
    {
        $folder = KeyringProject::folderWith('Members', 'KeyringsWithMfa.php');
        $objects = [UserProvider::class => new Users()];
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder, [], self::substitutes($objects));
        preg_match('/"mfaToken":"([^"]+)"/', $project->post('/v1/key-sessions', self::NEW_PASSWORD)->content, $found);
        $token = $found[1] ?? '';

        $opened = $project->post('/v1/mfa-sessions', "{\"mfaToken\": \"{$token}\", \"code\": \"123456\"}");

        self::assertSame(201, $opened->status);
        self::assertSame(['k1', 'ForgetKey'], self::endedParts($project));
    }

    public function testReadsForAnAddressThatChangesNothing(): void
    {
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), KeyringProject::folderWith('Members'));

        self::assertSame('{"count":1}', $project->get('/v1/key-count')->content);
    }

    public function testShowsWhatThePackageAnswers(): void
    {
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), KeyringProject::folderWith('Members'));

        $moved = $project->post('/v1/key-moves', '{"email": "ada@example.com", "newEmail": "ada@example.org"}');

        self::assertSame(202, $moved->status);
        self::assertSame('{"leftEmail":"ada@example.com","isByPassword":false}', $moved->content);
    }

    public function testSaysThatThePasswordOpenedTheSession(): void
    {
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), KeyringProject::folderWith('Members'));
        $token = str_repeat('t', 43);
        $hash = hash('sha256', $token);
        $time = '2099-01-01 00:00:00';
        $columns = 'token_hash, id, user_id, method, created_at, expires_at';
        $project->database->prepare(
            "INSERT INTO user_sessions ({$columns}) VALUES ('{$hash}', '1', 'ada', 'password', '{$time}', '{$time}')",
        );

        $body = '{"email": "ada@example.com", "newEmail": "ada@example.org"}';
        $moved = $project->post('/v1/key-moves', $body, "Bearer {$token}");

        self::assertStringContainsString('"isByPassword":true', $moved->content);
    }

    public function testGivesTheObjectOfTheTestInsteadOfTheOneOfTheProject(): void
    {
        $folder = KeyringProject::folderWith('Members');
        $objects = [UserProvider::class => new Users()];
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder, [], self::substitutes($objects));

        self::assertSame(201, $project->signIn()->status);
    }

    public function testGivesTheObjectOfTheTestInsteadOfTheOneOfThePackage(): void
    {
        $users = new Users();
        $users->changeEmail('tom', 'tom@example.com');
        $users->changePassword('tom', 'hash');
        $moves = new MoveKey($users, new CallerCheck(new SystemClock(), null));
        $substitutes = self::substitutes([MoveKey::class => $moves]);
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), KeyringProject::folder(), [], $substitutes);

        $moved = $project->post('/v1/key-moves', '{"email": "tom@example.com", "newEmail": "tom@example.org"}');

        self::assertSame(202, $moved->status);
    }

    public function testEndsWhatTheProjectKeepsInItsCache(): void
    {
        $folder = KeyringProject::folderWith('Badges');
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder, ['CACHE_STORE' => 'database']);
        $name = hash('sha256', 'badges of ada');
        $project->database->prepare("INSERT INTO cache VALUES ('{$name}', '[]', '2099-01-01 00:00:00')");

        $project->runLoseKey();

        self::assertSame([], KeyringProject::texts($project->database, 'SELECT name AS found FROM cache'));
    }

    public function testKnowsWhoAddsASecondProof(): void
    {
        [$project, $token] = self::projectThatWaits();

        $added = $project->post('/v1/second-keys', "{\"mfaToken\": \"{$token}\", \"code\": \"k2\"}");

        self::assertSame(204, $added->status);
        self::assertSame(['ada', 'ada'], $project->keys('user_id'));
    }

    public function testCountsForAllTheServers(): void
    {
        [$project, $token] = self::projectThatWaits();
        $counted = count(KeyringProject::texts($project->database, 'SELECT name AS found FROM rate_limits'));

        $project->post('/v1/second-keys', "{\"mfaToken\": \"{$token}\", \"code\": \"k2\"}");

        $now = KeyringProject::texts($project->database, 'SELECT name AS found FROM rate_limits');
        self::assertCount($counted + 1, $now);
    }

    public function testCountsWhereTheProjectWants(): void
    {
        $redis = TestRedis::empty();
        $settings = ['RATE_LIMIT_STORE' => 'redis', 'REDIS_URL' => $redis->url];
        [$project, $token] = self::projectThatWaits($settings);
        $counted = count($redis->lives());

        $project->post('/v1/second-keys', "{\"mfaToken\": \"{$token}\", \"code\": \"k2\"}");

        self::assertCount($counted + 1, $redis->lives());
    }

    public function testRefusesAndLogsACallerWhoAsksTooOften(): void
    {
        [$project, $token] = self::projectThatWaits();
        $key = "{\"mfaToken\": \"{$token}\", \"code\": \"k2\"}";
        $project->post('/v1/second-keys', $key);
        $logs = Reader::ofTheLogs();

        $refused = $project->post('/v1/second-keys', $key);

        $lines = $logs->lines();
        self::assertSame([429, '3600'], [$refused->status, $refused->headers['Retry-After'] ?? '']);
        self::assertSame(
            [['excess_rate_limit_exceeded'], ['/v1/second-keys']],
            [array_column($lines, 'event.name'), array_column($lines, 'http.route')],
        );
    }

    /**
     * @param array<string, string> $settings
     * @return array{KeyringProject, string} with the token of the sign in that waits for its second proof
     */
    private static function projectThatWaits(array $settings = []): array
    {
        $folder = KeyringProject::folder('KeyringsWithMfa.php');
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder, $settings);
        preg_match('/"mfaToken":"([^"]+)"/', $project->signIn()->content, $found);

        return [$project, $found[1] ?? ''];
    }

    /** @return list<string> the keys that are revoked, then the work that is left for later */
    private static function endedParts(KeyringProject $project): array
    {
        $revoked = 'SELECT code AS found FROM door_keys WHERE is_revoked = 1';
        $later = 'SELECT action AS found FROM background_jobs';

        return [
            ...KeyringProject::texts($project->database, $revoked),
            ...KeyringProject::texts($project->database, $later),
        ];
    }

    /** @param array<class-string, object> $objects */
    private static function substitutes(array $objects): Substitutes
    {
        $real = Substitutes::none(new SystemClock());

        return new Substitutes($real->clock, $real->engine, $real->calls, null, [], $objects);
    }
}
