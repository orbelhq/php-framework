<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use Closure;
use DateTimeImmutable;
use Desk\Badges\Application\SignInWithBadge;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Clock\SystemClock;
use Orbel\Config\CoreSettings;
use Orbel\Discovery\ProjectDatabases;
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\ProjectNeeds;
use Orbel\Discovery\ProjectSessions;
use Orbel\Discovery\ProjectStores;
use Orbel\Discovery\Substitutes;
use Orbel\Observability\Tracer;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\SessionStart;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\Users;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ProjectSessionsTest extends TestCase
{
    private const string PROVIDER = <<<'PHP'
        <?php
        namespace Trial;
        final class NAME implements \Orbel\Security\UserProvider
        {
            public function changePassword(string $userId, string $passwordHash): void {}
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

    /** @param Closure(class-string): object $build */
    private static function replacePassword(string $hash, Closure $build): void
    {
        $address = TestDatabase::withCrates('sqlite:')->address;
        $settings = new CoreSettings(['DATABASE_URL' => $address, 'TRUSTED_PROXIES' => 'none']);
        $project = new ProjectFolder(self::projectWith('Members'));
        $needs = new ProjectNeeds($settings, $project);
        $real = Substitutes::none(new SystemClock());
        $databases = new ProjectDatabases($settings, $project, $needs, $real, new Tracer());
        $stores = new ProjectStores($settings, $project, $databases->transaction, $real);
        $sessions = new ProjectSessions($settings, $needs, $databases, $stores, $real);
        $sessions->factory->chosenStore->note();
        $opener = $sessions->sessionsFor(SignInWithBadge::class, $build);
        $caller = Caller::system(new DateTimeImmutable());
        $start = new SessionStart('ada', newPasswordHash: $hash);

        $databases->transaction->run(static fn(): NewSession|NextStep => $opener->start($caller, $start));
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
