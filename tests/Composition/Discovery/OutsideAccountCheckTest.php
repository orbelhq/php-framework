<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Persistence\Migration\RequiredTable;
use Orbel\Tests\Composition\Package\InstalledPackage;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Composer remembers what it found, so each test has its own process. */
#[RunTestsInSeparateProcesses]
final class OutsideAccountCheckTest extends TestCase
{
    public function testAsksForNoTableOfTheSessions(): void
    {
        $needs = self::needs("Orbel\Routing\Route::get('/v1/shelves', CountShelves::class);");

        $names = array_map(static fn(RequiredTable $one): string => basename($one->file()), $needs->tables());
        self::assertSame([], preg_grep('/session/', $names));
    }

    #[TestWith(['->recentLogin()', 'nobody knows when they signed in. Take ->recentLogin() away'])]
    #[TestWith(['->accepts(Orbel\Security\ApiKeys\ApiKeys::class)', 'a key would still work once they leave.'])]
    #[TestWith(['->accepts(Orbel\Security\ApiKeys\SignedRequests::class)', 'a key would still work once they leave.'])]
    public function testRefusesARouteThatNeedsASession(string $asked, string $reason): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($reason);

        self::needs("Orbel\Routing\Route::get('/v1/shelves', CountShelves::class){$asked};");
    }

    public function testRefusesAnActionThatEndsSessions(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'cannot open or end sessions. Keep the line OutsideAccounts::from(…), or the actions that receive Sessions',
        );

        self::needs(<<<'PHP'
            final class SuspendMember
            {
                public function __construct(private Orbel\Security\Sessions $sessions) {}

                public function run(Orbel\Application\Caller $caller): void {}
            }
            Orbel\Routing\Route::post('/v1/suspensions', SuspendMember::class, 204);
            PHP);
    }

    public function testRefusesPhonesThatOnlyASessionForgets(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no session says when a phone stops receiving.');

        self::needs(
            "Orbel\Routing\Route::get('/v1/shelves', CountShelves::class);",
            'Orbel\Notifications\Channel::push(Accounts\Notifications\Infrastructure\AlphaPush::class);',
        );
    }

    private static function needs(string $routes, string $channels = ''): ProjectNeeds
    {
        InstalledPackage::in('orbel/directory', dirname(__DIR__, 2) . '/Composition/Package/Directory');
        $folder = NewProject::with('src/Shop/EntryPoints/Directory.php', '<?php');
        file_put_contents("{$folder}/src/Shop/EntryPoints/ShelfRoutes.php", <<<PHP
            <?php
            final class CountShelves
            {
                public function run(Orbel\Application\Caller \$caller): void {}
            }
            {$routes}
            PHP);
        mkdir("{$folder}/src/Notifications/Infrastructure", recursive: true);
        file_put_contents("{$folder}/src/Notifications/Infrastructure/Channels.php", "<?php {$channels}");
        $settings = new CoreSettings(['DATABASE_URL' => 'sqlite::memory:', 'ENVIRONMENT' => 'local']);

        return new ProjectNeeds($settings, new ProjectFolder($folder));
    }
}
