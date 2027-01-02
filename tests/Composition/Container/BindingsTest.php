<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Container;

use DateTimeImmutable;
use DomainException;
use Exchange\Payments\Application\ConvertPayment;
use Exchange\Payments\Application\ServicesView;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Composition\Bind;
use Orbel\Composition\Container\Bindings;
use Orbel\Composition\Container\Container;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Config\Settings;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BindingsTest extends TestCase
{
    private const string GATEWAY = 'Bind::interface(Payments\Application\PaymentGateway::class)';

    private const string TO_CARDS = self::GATEWAY . '->to(Payments\Infrastructure\CardPayments::class);';

    /** @param array<string, string> $settings */
    #[TestWith([['PAYMENT_GATEWAY' => 'stripe', 'STRIPE_KEY' => 'key'], 'stripe'], 'stripe')]
    #[TestWith([['PAYMENT_GATEWAY' => 'simulated'], 'simulated'], 'simulated, without the key of Stripe')]
    public function testGivesTheClassThatTheSettingChooses(array $settings, string $payments): void
    {
        self::assertSame($payments, self::servicesWith($settings)->payments);
    }

    public function testGivesAClassThatSurroundsAnother(): void
    {
        self::assertSame('cached http', self::servicesWith(['PAYMENT_GATEWAY' => 'simulated'])->rates);
    }

    /** @param array<string, string> $settings */
    private static function servicesWith(array $settings): ServicesView
    {
        $project = self::exchange();
        $given = new Settings($settings);
        $container = new Container($project, [Settings::class => $given], bindings: Bindings::of($project, $given));
        $action = $container->get(ConvertPayment::class);
        self::assertInstanceOf(ConvertPayment::class, $action);

        return $action->run(new Caller(new DateTimeImmutable()));
    }

    /**
     * The cache of the project and the cards of its users ask for an interface that has two classes.
     *
     * @param array<string, string> $settings
     */
    #[TestWith([[]], 'for an action, and for what ends with the sessions of a user')]
    #[TestWith([['CACHE_STORE' => 'vault']], 'for the cache of the project')]
    public function testChoosesForEachPartOfTheProject(array $settings): void
    {
        $this->expectNotToPerformAssertions();

        self::start(['PAYMENT_GATEWAY' => 'simulated', ...$settings]);
    }

    /** @param array<string, string> $settings */
    #[TestWith([[], 'PAYMENT_GATEWAY is missing.'], 'no word')]
    #[TestWith(
        [
            ['PAYMENT_GATEWAY' => 'paypal'],
            'PAYMENT_GATEWAY is wrong. Write one of these words: stripe, simulated (P2).',
        ],
        'another word',
    )]
    public function testDoesNotStartWithoutAWordOfTheLine(array $settings, string $sentence): void
    {
        $this->expectExceptionMessage($sentence);

        self::start($settings);
    }

    public function testSaysHowToChooseBetweenTwoClasses(): void
    {
        $project = new PaymentProject('');
        $container = new Container($project->folder, [], bindings: self::read($project));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'Keep one, or say which one serves in src/Payments/Infrastructure/Bindings.php: '
            . 'Bind::interface(PaymentGateway::class)->to(…); (I4).',
        );

        $container->get($project->gateway());
    }

    #[TestWith([self::TO_CARDS . self::TO_CARDS, 'Two lines bind'], 'two lines for an interface')]
    #[TestWith(
        [
            '$line = ' . self::GATEWAY . '; $line->to(Payments\Infrastructure\CardPayments::class);'
                . '$line->to(Payments\Infrastructure\CashPayments::class);',
            'Two lines bind',
        ],
        'two classes for an interface',
    )]
    #[TestWith([self::GATEWAY . ';', 'has no class. Add ->to(…) or ->bySetting(…)'], 'no end')]
    #[TestWith(['Bind::interface(Payments\Application\Pay::class);', 'Pay is not an interface of src/Pay'], 'a class')]
    #[TestWith(['Bind::interface("Nothing");', 'Nothing is not an interface of src/Payments'], 'an unknown name')]
    #[TestWith(
        ['Bind::interface(Orders\Application\StockGateway::class);', 'StockGateway is not an interface of src/Pay'],
        'an interface of another domain',
    )]
    #[TestWith(
        ['Bind::interface(Psr\Log\LoggerInterface::class);', 'is not an interface of src/Payments'],
        'an interface of a library',
    )]
    #[TestWith(
        [
            self::GATEWAY . '->to(Payments\Infrastructure\PaymentPrinter::class);',
            'PaymentPrinter is not a class of src/Payments/Infrastructure that implements',
        ],
        'a class that does something else',
    )]
    #[TestWith([self::GATEWAY . '->bySetting("PAYMENTS", []);', 'gives a class to each word'], 'no word')]
    #[TestWith(
        [
            self::GATEWAY . '->bySetting("PAYMENTS", [Payments\Infrastructure\CardPayments::class]);',
            'gives a class to each word',
        ],
        'a class without its word',
    )]
    public function testRefusesALineThatIsNotClear(string $lines, string $sentence): void
    {
        $project = new PaymentProject($lines);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        self::read($project);
    }

    public function testAcceptsAWordThatBeginsWithADigit(): void
    {
        $line = self::GATEWAY . '->bySetting("PAYMENTS", ["3ds" => Payments\Infrastructure\CardPayments::class]);';
        $project = new PaymentProject($line);
        $bindings = Bindings::of($project->folder, new Settings(['PAYMENTS' => '3ds']));

        self::assertStringEndsWith('\CardPayments', (string) $bindings->classFor($project->gateway()));
    }

    public function testReadsOnlyTheFileAtTheTopOfTheInfrastructure(): void
    {
        $project = new PaymentProject(self::TO_CARDS);
        $folder = "{$project->folder->root}/src/Payments/Infrastructure";
        mkdir("{$folder}/Cards");
        rename("{$folder}/Bindings.php", "{$folder}/Cards/Bindings.php");

        self::assertNull(self::read($project)->classFor($project->gateway()));
    }

    public function testRefusesALineInAnotherFile(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Bind is for the file src/<Domain>/Infrastructure/Bindings.php.');

        Bind::interface(DomainException::class);
    }

    public function testClosesAFileThatFails(): void
    {
        $project = new PaymentProject('throw new DomainException("It failed.");');

        try {
            self::read($project);
            self::fail('The file did not run.');
        } catch (DomainException) {
            $this->expectExceptionMessage('Bind is for the file');
            Bindings::opened();
        }
    }

    public function testReadsNothingInAProjectThatHasNoLine(): void
    {
        $bindings = Bindings::of(new ProjectFolder(NewProject::empty()), new Settings([]));

        self::assertNull($bindings->classFor(ProjectFolder::class));
    }

    private static function read(PaymentProject $project): Bindings
    {
        return Bindings::of($project->folder, new Settings([]));
    }

    /** @param array<string, string> $settings */
    private static function start(array $settings): void
    {
        $address = TestDatabase::empty('sqlite:')->address;
        $given = [...$settings, 'DATABASE_URL' => $address, 'TRUSTED_PROXIES' => 'none'];

        new CompositionRoot(new CoreSettings($given), self::exchange())->app(Steps::ofAStart());
    }

    private static function exchange(): ProjectFolder
    {
        return new ProjectFolder(dirname(__DIR__, 2) . '/Witness/bindings');
    }
}
