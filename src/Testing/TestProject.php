<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Notifications\EmailMessage;

/** Runs the whole API of a project on an empty database, without a server or a network. */
final readonly class TestProject
{
    private TestComposition $composition;

    private RunningProject $project;

    private ReadVersions $versions;

    private TestCaller $nobody;

    public function __construct()
    {
        $this->composition = new TestComposition((string) getcwd(), getenv());
        $this->project = new RunningProject($this->composition);
        $this->versions = new ReadVersions();
        $this->nobody = new TestCaller($this->project, $this->versions);
    }

    /**
     * Puts an object of the test in the place of a contract of the project.
     *
     * @template T of object
     * @param class-string<T> $contract
     * @param T $object
     */
    public function replace(string $contract, object $object): void
    {
        $this->composition->replace($contract, $object);
    }

    /**
     * Runs an action as the system does, without a route.
     *
     * @param class-string $action
     * @return View|Page<View>|null
     */
    public function run(string $action, string ...$fields): View|Page|null
    {
        return $this->project->run($action, $fields);
    }

    /** Signs in this person for the request that follows it. */
    public function as(string $userId): TestCaller
    {
        return new TestCaller($this->project, $this->versions, $userId);
    }

    public function get(string $address): TestAnswer
    {
        return $this->nobody->get($address);
    }

    /** @param array<string, mixed> $fields */
    public function post(string $address, array $fields = []): TestAnswer
    {
        return $this->nobody->post($address, $fields);
    }

    /** @param array<string, mixed> $fields */
    public function patch(string $address, array $fields): TestAnswer
    {
        return $this->nobody->patch($address, $fields);
    }

    public function delete(string $address): TestAnswer
    {
        return $this->nobody->delete($address);
    }

    /**
     * Sends a new webhook each time, signed as its service does, with the secret of the tests.
     *
     * @param array<string, mixed> $data what the action receives, by name
     */
    public function postWebhook(string $address, string $type, array $data): TestAnswer
    {
        return TestAnswer::of($this->project->receiveWebhook($address, $type, $data));
    }

    /**
     * The e-mails that `runJobs()` sent, the oldest first. The ones of `Channel::email()` are in `Http::sent()`.
     *
     * @return list<EmailMessage>
     */
    public function sentEmails(): array
    {
        return $this->composition->sentEmails();
    }

    /** Moves the time of the API, of the database and of the jobs: `advanceClock('24 hours')`. */
    public function advanceClock(string $duration): void
    {
        $this->composition->advanceClock($duration);
    }

    /** Does the jobs and the schedules whose time came. */
    public function runJobs(): void
    {
        $this->project->runJobs();
    }
}
