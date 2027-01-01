<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery;

use Accounts\Notes\Application\WriteNote;
use Double\Labels\Application\LabelPrinter as Double;
use LogicException;
use Missing\Labels\Application\LabelPrinter as Missing;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Notifications\PushAddresses;
use Orbel\Notifications\PushProvider;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Printshop\Orders\Domain\Events\OrderNoteAdded;
use Radio\News\Infrastructure\KeptAddresses;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\ParcelView;
use Witness\Parcels\Domain\Parcel;
use Witness\Parcels\Domain\ParcelCounts;
use Witness\Parcels\Infrastructure\Counting\SqlParcelCounts;
use Witness\Parcels\Infrastructure\SqlParcelQueries;
use Witness\Previews\Application\OfficeOnly;

final class ProjectFolderTest extends TestCase
{
    public function testFindsTheEventsOfTheProject(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness/jobs'));

        self::assertSame([OrderNoteAdded::class], $project->events());
    }

    public function testFindsAnActionByItsName(): void
    {
        self::assertSame(WriteNote::class, self::accounts()->action('WriteNote'));
    }

    public function testRefusesAnActionThatNoDomainHas(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No domain has an action PaintNote in its folder Application (L26).');

        self::accounts()->action('PaintNote');
    }

    public function testKnowsThatAViewIsNotAnAction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No domain has an action NoteView');

        self::accounts()->action('NoteView');
    }

    public function testRefusesTheNameThatTwoDomainsGaveToAnAction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'Accounts\Notes\Application\Greet and Accounts\Users\Application\Greet have the same name.',
        );

        self::accounts()->action('Greet');
    }

    private static function accounts(): ProjectFolder
    {
        return new ProjectFolder((string) realpath(__DIR__ . '/../../Witness/accounts'));
    }

    public function testRunsNoFileOfTheInfrastructureThatIsNotAClass(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness'));

        ob_start();
        $project->implementation(ParcelQueries::class);

        self::assertSame('', ob_get_clean());
    }

    public function testFindsTheClassThatDoesWhatAnInterfaceSays(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness'));

        self::assertSame(SqlParcelQueries::class, $project->implementation(ParcelQueries::class));
    }

    public function testFindsItInAFolderOfTheInfrastructure(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness'));

        self::assertSame(SqlParcelCounts::class, $project->implementation(ParcelCounts::class));
    }

    /** @param list<string> $classes */
    #[TestWith(['Clerk', '<?php namespace Trial; final class Clerk {}', ['Trial\Clerk']], 'on one line')]
    #[TestWith(['Desk', "<?php // namespace Old;\nnamespace  Trial; interface Desk {}", ['Trial\Desk']], 'a contract')]
    #[TestWith(['Lamp', '<?php final class Lamp {}', ['Lamp']], 'without a namespace')]
    #[TestWith(['Taxes', '<?php throw new LogicException("It ran.");', []], 'only functions')]
    public function testNamesOnlyTheClassThatAFileDeclares(string $name, string $code, array $classes): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src/Shop/Domain", recursive: true);
        file_put_contents("{$root}/src/Shop/Domain/{$name}.php", $code);
        $load = static function (string $class) use ($root): void {
            require "{$root}/src/Shop/Domain/" . basename(strtr($class, '\\', '/')) . '.php';
        };
        spl_autoload_register($load);

        try {
            self::assertSame($classes, new ProjectFolder($root)->classes());
        } finally {
            spl_autoload_unregister($load);
        }
    }

    public function testKnowsTheOnlyClassThatAProjectWritesForAContract(): void
    {
        $radio = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness/radio'));

        self::assertSame(KeptAddresses::class, $radio->ownClassOf(PushAddresses::class, 'B33'));
        self::assertNull(self::accounts()->ownClassOf(PushAddresses::class, 'B33'));
    }

    public function testRefusesTwoClassesForAContractThatWantsOne(): void
    {
        $push = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness/push'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('BetaPush implement PushProvider. Keep one (B33).');

        $push->ownClassOf(PushProvider::class, 'B33');
    }

    public function testNamesTheClassesOfEachLayerThatRunsNothing(): void
    {
        $classes = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness'))->classes();

        self::assertContains(Parcel::class, $classes);
        self::assertContains(ParcelView::class, $classes);
        self::assertContains(SqlParcelCounts::class, $classes);
        self::assertSame([], preg_grep('/EntryPoints/', $classes));
    }

    public function testFindsTheGuardsOfTheProject(): void
    {
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../../Witness'));

        self::assertSame([OfficeOnly::class], $project->guards());
    }

    /** @param class-string $contract */
    #[TestWith(['missing', Missing::class, 'No class of src/Labels/Infrastructure implements'], 'none')]
    #[TestWith(['double', Double::class, 'ScreenPrinter implement'], 'two')]
    #[TestWith(['double', Missing::class, 'so the core does not know which class to build'], 'another project')]
    public function testRefusesAnInterfaceWithoutOneClass(string $fault, string $contract, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new ProjectFolder((string) realpath(__DIR__ . "/../../Witness/faults/{$fault}"))->implementation($contract);
    }

    #[TestWith(['use Orbel\Security\Crypt;', true], 'alone')]
    #[TestWith(['use Orbel\Security\{Password, Crypt};', true], 'in a group')]
    #[TestWith(['use Orbel\{Security\Crypt};', true], 'in a larger group')]
    #[TestWith(['use Orbel\Security; Security\Crypt::encrypt($key);', true], 'by its folder')]
    #[TestWith(['use Orbel\Security as Safe; Safe\Crypt::encrypt($key);', true], 'by another name of its folder')]
    #[TestWith(['use Orbel\{Security, Jobs}; Security\Crypt::encrypt($key);', true], 'by its folder, in a group')]
    #[TestWith(['\Orbel\Security\Crypt::encrypt($key);', true], 'by its full name')]
    #[TestWith(['use orbel\security\crypt;', true], 'in small letters')]
    #[TestWith(['/* use Orbel\Security\Crypt; */', false], 'in a comment')]
    #[TestWith(['use Orbel\Security\Password; use Shop\Crypt;', false], 'another class with its name')]
    public function testSaysWhetherAProjectCallsAClassOfTheCore(string $code, bool $calls): void
    {
        $project = NewProject::with('src/Shop/Application/KeepKey.php', "<?php {$code}");

        self::assertSame($calls, new ProjectFolder($project)->calls('Security', 'Crypt'));
    }

    #[TestWith(['use Orbel\Http\Webhooks\Webhooks;', true], 'alone')]
    #[TestWith(['use Orbel\Http\Webhooks\{Webhook, Webhooks};', true], 'in a group')]
    #[TestWith(['use Orbel\Http\{Webhooks\Webhooks};', true], 'in a group of the folder above')]
    #[TestWith(['use Orbel\Http\Webhooks; Webhooks\Webhooks::send($order);', true], 'by its folder')]
    #[TestWith(['use Orbel\Http; Http\Webhooks\Webhooks::send($order);', true], 'by the folder above')]
    #[TestWith(['use Orbel\{Http\Webhooks, Jobs}; Webhooks\Webhooks::send($order);', true], 'its folder, in a group')]
    #[TestWith(['use Orbel\Http\Webhooks\Webhook;', false], 'beside it')]
    #[TestWith(['use Orbel\Http\{Webhooks\Webhook};', false], 'in a group, beside it')]
    #[TestWith(['use Orbel\Http; Http\Webhooks\Webhook::receive($address);', false], 'by the folder above, beside it')]
    #[TestWith(['use Orbel\Http; use App\Webhooks;', false], 'another class with its name')]
    #[TestWith(['use Orbel\Http\{Webhooks}; Webhooks\Webhook::receive($address);', false], 'beside it, by a group')]
    public function testFindsAClassInsideTwoFolders(string $code, bool $calls): void
    {
        $project = NewProject::with('src/Shop/Application/SendOrder.php', "<?php {$code}");

        self::assertSame($calls, new ProjectFolder($project)->calls('Http\Webhooks', 'Webhooks'));
    }
}
