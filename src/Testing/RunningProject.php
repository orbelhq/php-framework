<?php

declare(strict_types=1);

namespace Orbel\Testing;

use LogicException;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\ShortName;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Webhooks\ReceivedWebhook;
use Orbel\Observability\Metrics\Steps;

/**
 * Does what the callers of a test ask, and fails when the project calls a real service.
 *
 * @internal
 */
final readonly class RunningProject
{
    public TestUsers $users;

    private UnexpectedCalls $calls;

    public function __construct(private TestComposition $composition)
    {
        $this->users = $composition->users;
        $this->calls = $composition->calls;
    }

    public function answer(Request $request): OutgoingResponse
    {
        $handle = fn(): OutgoingResponse
            => $this->composition->app()->handle($request, Steps::ofARequest());
        $usual = (int) ini_get('max_execution_time');

        try {
            return $this->calls->failOnACallDuring($handle);
        } finally {
            // A route gives its limit to the whole program.
            set_time_limit($usual);
        }
    }

    /** @param array<string, mixed> $data */
    public function receiveWebhook(string $address, string $type, array $data): OutgoingResponse
    {
        // The core does once two messages that have the same number (B15).
        $webhook = new ReceivedWebhook('msg_' . bin2hex(random_bytes(12)), $type, (object) $data);

        // The start names the setting of a wrong secret.
        $this->composition->app();

        return $this->answer($this->composition->webhooks()->request($address, $webhook, $this->composition->now()));
    }

    /**
     * @param class-string $action
     * @param array<string> $fields by name
     * @return View|Page<View>|null
     */
    public function run(string $action, array $fields): View|Page|null
    {
        $name = ShortName::of($action);
        $found = $this->composition->folder->action($name);

        if ($found !== $action) {
            throw new LogicException("{$action} is not an action of the project. {$found} is one (L26).");
        }

        return $this->calls->failOnACallDuring(
            fn(): View|Page|null => $this->composition->root()->runAction()->result($name, $fields),
        );
    }

    public function runJobs(): void
    {
        $this->calls->failOnACallDuring(fn() => new DueJobs()->run($this->composition->root()->workerSharing(...)));
    }
}
