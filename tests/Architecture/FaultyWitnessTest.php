<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FaultyWitnessTest extends TestCase
{
    /** @param string $sentence what the developer reads */
    #[TestWith(['closed-route', 'POST /v1/secrets is for a signed in user'], 'a route that nobody can open')]
    #[TestWith(['circle', 'These classes need each other'], 'a circle')]
    #[TestWith(['double', 'Keep one, or say which one serves'], 'two classes for an interface')]
    #[TestWith(['feature-answer', 'returns the same'], 'two answers for one address')]
    #[TestWith(['feature-input', 'receives and returns the same'], 'two inputs for one address')]
    #[TestWith(['hidden', 'would keep $total from one request to the next.'], 'a parent that remembers')]
    #[TestWith(['limit-name', 'no value is sent as colour'], 'a limit on an unknown field')]
    #[TestWith(['limit-text', '"ten per hour" is not a limit'], 'a limit that is not well written')]
    #[TestWith(['missing', 'implements Missing'], 'no class for an interface')]
    #[TestWith(['no-sms-company', 'FlowerGrownNotification has toSms, and no company carries it.'], 'no company')]
    #[TestWith(['not-a-guard', 'TeamOnly is not a guard'], 'a guard that is not one')]
    #[TestWith(['scattered-middlewares', 'WindowRoutes.php write Route::globalMiddleware()'], 'an unclear order')]
    #[TestWith(['sessions-outside-action', 'SessionOpener asks for'], 'sessions outside of an action')]
    #[TestWith(['static-variable', 'run() would keep $total from one request to the next.'], 'a static variable')]
    #[TestWith(['unbuilt-listener', 'implements Unbuilt'], 'no class for an interface that a listener needs')]
    #[TestWith(['unlimited-sign-in', "Add ->limitSignInAttempts('email')"], 'passwords that anybody tries')]
    #[TestWith(['unread-file', 'EntryPoints/Openings.php: nobody reads this file.'], 'a file with a wrong name')]
    public function testStopsTheStart(string $fault, string $sentence): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . "/../Witness/faults/{$fault}"));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        self::start($project);
    }

    public function testNamesTheClassThatAsksForAnInnerClassOfTheCore(): void
    {
        $folder = NewProject::with('src/Doors/EntryPoints/DoorRoutes.php', <<<'PHP'
            <?php
            final readonly class DoorKeeper
            {
                public function __construct(private Orbel\Security\CallerCheck $callers) {}
            }
            final readonly class OpenDoor
            {
                public function __construct(private DoorKeeper $keeper) {}

                public function run(Orbel\Application\Caller $caller): void {}
            }
            Orbel\Routing\Route::post('/v1/doors', OpenDoor::class, 204)->public();
            PHP);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('OpenDoor > DoorKeeper > Orbel\Security\CallerCheck.');

        self::start(new ProjectFolder($folder));
    }

    public function testRefusesAViewThatNobodyCanDescribeEvenWithoutItsDocument(): void
    {
        $folder = NewProject::with('src/Shelves/EntryPoints/ShelfRoutes.php', <<<'PHP'
            <?php
            final readonly class ShelfView extends Orbel\Application\View
            {
                public function __construct(public array $books) {}
            }
            final readonly class ShowShelf
            {
                public function run(Orbel\Application\Caller $caller): ShelfView
                {
                    return new ShelfView([]);
                }
            }
            Orbel\Routing\Route::get('/v1/shelf', ShowShelf::class)->public();
            PHP);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ShelfView::$books');

        self::start(new ProjectFolder($folder));
    }

    private static function start(ProjectFolder $project): void
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'TRUSTED_PROXIES' => 'none',
        ]);

        new CompositionRoot($settings, $project)->app(Steps::ofAStart());
    }
}
