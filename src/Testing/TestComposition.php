<?php

declare(strict_types=1);

namespace Orbel\Testing;

use DateTimeImmutable;
use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\ProjectServers;
use Orbel\Composition\Substitutes;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Config\SettingName;
use Orbel\Config\SettingValues;
use Orbel\Http\Client\Client;
use Orbel\Http\Client\Http;
use Orbel\Http\Server\App;
use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\EmailProvider;
use Orbel\Notifications\NotificationChannels;
use Orbel\Observability\Log;
use Orbel\Observability\Metrics\Steps;
use Orbel\Persistence\Engine\Engine;
use Psr\Clock\ClockInterface;

/**
 * Composes the project of a test, with an empty database, one clock, and what the test puts in the place of a contract.
 *
 * @internal
 */
final class TestComposition
{
    public readonly TestUsers $users;

    public readonly UnexpectedCalls $calls;

    public readonly ProjectFolder $folder;

    private readonly MemoryFileStore $fileStore;

    private readonly TestMailServer $mailServer;

    private TestClock|GivenClock $clock;

    private readonly TestSettings $settings;

    private readonly EmptyDatabase $database;

    /** @var array<class-string, object> by contract */
    private array $replaced = [];

    private ?CompositionRoot $root = null;

    private ?App $app = null;

    private ?ProjectNeeds $needs = null;

    private bool $isPrepared = false;

    /** @param array<string> $given the settings that the project chooses for its tests */
    public function __construct(string $folder, array $given)
    {
        if (!is_dir("{$folder}/src")) {
            throw new LogicException("{$folder} has no folder src. Start the tests from the folder of the project.");
        }

        $hosts = new CoreSettings($given)->allowedPrivateHosts();
        $this->database = new EmptyDatabase(new SettingValues($given)->text(SettingName::DatabaseUrl), $hosts);
        $this->settings = new TestSettings($given, $this->database);
        $this->folder = new ProjectFolder($folder);
        $this->users = new TestUsers();
        $this->clock = new TestClock();
        $this->fileStore = new MemoryFileStore();
        $this->mailServer = new TestMailServer();
        $this->calls = new UnexpectedCalls();
        ProjectServers::checkSettings($this->settings->core);
        Log::start($this->settings->core->observation->loggerTo(TestLogs::output()));
        Http::stopFaking();
        // The limits and the paused services of one test never reach the next one.
        apcu_clear_cache();
    }

    /** @param class-string $contract */
    public function replace(string $contract, object $object): void
    {
        if (!$object instanceof $contract) {
            throw new LogicException($object::class . " is not a {$contract}, so it cannot take its place (I6).");
        }

        $this->replaced[$contract] = $object;
        [$this->root, $this->app] = [null, null];

        if ($object instanceof ClockInterface) {
            $this->follow($object);
        }
    }

    /** The database and the jobs follow it too, so that a test has one time. */
    private function follow(ClockInterface $clock): void
    {
        if ($this->isPrepared) {
            throw new LogicException('The time of this test has begun. Give its clock first, and once (F23).');
        }

        $this->clock = new GivenClock($clock);
        $this->prepare();
    }

    public function advanceClock(string $duration): void
    {
        if (!$this->clock instanceof TestClock) {
            throw new LogicException('The test gave its own clock with ->replace(…). Move that one (F23).');
        }

        $this->prepare();
        $this->clock->advance($duration);
    }

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    public function webhooks(): TestWebhooks
    {
        return new TestWebhooks($this->needs()->routes, $this->settings->core->ofTheProject);
    }

    /** @return list<EmailMessage> */
    public function sentEmails(): array
    {
        return isset($this->needs()->channels->byMethod[NotificationChannels::EMAIL])
            ? throw new LogicException(
                'Channels.php gives the e-mails to a company, and a test reads them in Http::sent() (B31).',
            )
            : $this->mailServer->emails;
    }

    private function needs(): ProjectNeeds
    {
        return $this->needs ??= new ProjectNeeds($this->settings->core, $this->folder);
    }

    public function app(): App
    {
        return $this->app ??= $this->root()->app(Steps::ofAStart());
    }

    public function root(): CompositionRoot
    {
        $this->prepare();

        return $this->composed();
    }

    /** It waits for the first use, because the test may choose its clock before. */
    private function prepare(): void
    {
        if ($this->isPrepared) {
            return;
        }

        $project = $this->composed();
        $project->commands->migrate($this->settings->core)->run([], static function (): void {});

        // A schedule begins with the time that follows its first look, so this look is before the clock moves.
        $project->worker->timedWork()->runWhenDue();
        $this->isPrepared = true;
    }

    private function composed(): CompositionRoot
    {
        [$clock, $calls] = [$this->clock, $this->calls];

        return $this->root ??= new CompositionRoot($this->settings->core, $this->folder, new Substitutes(
            $clock,
            static fn(Engine $engine): Engine => new TestEngine($engine, $clock),
            static fn(): Client => $calls,
            $this->users,
            $this->settings->lentTables,
            [...$this->replaced, EmailProvider::class => $this->mailServer],
            $this->fileStore,
        ));
    }
}
