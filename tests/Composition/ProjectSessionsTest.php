<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Closure;
use DateTimeImmutable;
use Desk\Badges\Application\SignInWithBadge;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Clock\SystemClock;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\ProjectDatabases;
use Orbel\Composition\ProjectSessions;
use Orbel\Composition\ProjectStores;
use Orbel\Composition\Substitutes;
use Orbel\Config\CoreSettings;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\SessionStart;
use Orbel\Tests\NewProject;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\Users;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ProjectSessionsTest extends TestCase
{
    private const string PROVIDER = <<<'PHP'
        <?php
        namespace Trial;
        final class NAME implements \Orbel\Security\UserProvider
        {
            public function findByEmail(string $email): ?string { return null; }
            public function getEmail(string $userId): ?string { return null; }
            public function hasPassword(string $userId): bool { return false; }
            public function checkCanSignIn(string $userId): void {}
            public function changePassword(string $userId, string $passwordHash): void {}
            public function changeEmail(string $userId, string $email): void {}
        }
        PHP;

    /** A class of a project cannot leave a program once it is there. */
    #[RunInSeparateProcess]
    public function testSavesANewPasswordWithTheClassOfTheProject(): void
    {
        $users = new Users();
        $built = [];

        self::replacePassword('new hash', static function (string $class) use ($users, &$built): Users {
            $built[] = $class;

            return $users;
        });

        self::assertSame([['Trial\Members'], ['ada' => 'new hash']], [$built, $users->passwords]);
    }

    #[RunInSeparateProcess]
    public function testRefusesTwoClassesThatSaveTheNewPasswords(): void
    {
        $settings = new CoreSettings(['DATABASE_URL' => 'sqlite::memory:', 'TRUSTED_PROXIES' => 'none']);
        $project = new ProjectFolder(self::projectWith('Members', 'Staff'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Trial\Members and Trial\Staff implement UserProvider. Keep one (J64).');

        new ProjectNeeds($settings, $project);
    }

    #[RunInSeparateProcess]
    public function testRevokesWhatTheProjectGaveNextToTheSessions(): void
    {
        Reader::ofTheLogs();
        $badges = new Badges();
        $project = self::projectWith('Members');
        copy(__DIR__ . '/Badges.php', "{$project}/src/Users/Infrastructure/Badges.php");
        [$sessions, $transaction] = self::sessionsOf($project);

        $transaction->run(static fn() => $sessions
            ->sessionsFor(SignInWithBadge::class, static fn(string $class): object => match ($class) {
                Badges::class => $badges,
                default => new Users(),
            })
            ->endAll('ada'));

        self::assertSame(['ada'], $badges->revoked);
    }

    #[RunInSeparateProcess]
    public function testRefusesAnotherObjectForTheUsers(): void
    {
        $this->expectExceptionObject(new LogicException('stdClass is not a UserProvider.'));

        self::replacePassword('new hash', static fn(): stdClass => new stdClass());
    }

    #[RunInSeparateProcess]
    public function testRefusesAnotherObjectForWhatEndsWithTheSessions(): void
    {
        $project = self::projectWith();
        copy(__DIR__ . '/Badges.php', "{$project}/src/Users/Infrastructure/Badges.php");
        [$sessions] = self::sessionsOf($project);

        $this->expectExceptionObject(new LogicException('stdClass is not an AccountPart.'));

        $sessions->sessionsFor(SignInWithBadge::class, static fn(): stdClass => new stdClass());
    }

    /** @param Closure(class-string): object $build */
    private static function replacePassword(string $hash, Closure $build): void
    {
        [$sessions, $transaction] = self::sessionsOf(self::projectWith('Members'));
        $sessions->factory->chosenStore->note();
        $opener = $sessions->sessionsFor(SignInWithBadge::class, $build);
        $caller = Caller::system(new DateTimeImmutable());
        $start = new SessionStart('ada', newPasswordHash: $hash);

        $transaction->run(static fn(): NewSession|NextStep => $opener->start($caller, $start));
    }

    /** @return array{ProjectSessions, Transaction} */
    private static function sessionsOf(string $folder): array
    {
        $address = TestDatabase::withCrates('sqlite:')->address;
        $settings = new CoreSettings(['DATABASE_URL' => $address, 'TRUSTED_PROXIES' => 'none']);
        $project = new ProjectFolder($folder);
        $needs = new ProjectNeeds($settings, $project);
        $real = Substitutes::none(new SystemClock());
        $databases = new ProjectDatabases($settings, $project, $needs, $real, new Tracer());
        $stores = new ProjectStores($settings, $project, $databases->transaction, $real);
        $sessions = new ProjectSessions($settings, $needs, $databases, $stores, $real);

        return [$sessions, $databases->transaction];
    }

    /** @param string ...$providers the names of the classes that save passwords */
    private static function projectWith(string ...$providers): string
    {
        $project = NewProject::empty();
        mkdir("{$project}/src/Users/Infrastructure", recursive: true);

        foreach ($providers as $name) {
            $file = "{$project}/src/Users/Infrastructure/{$name}.php";
            file_put_contents($file, str_replace('NAME', $name, self::PROVIDER));
            require $file;
        }

        return $project;
    }
}
