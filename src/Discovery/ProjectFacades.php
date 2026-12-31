<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Config\CoreSettings;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\CallMetrics;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\CallTrace;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpClient;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\RoundRobin;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Lock\Lock;
use Orbel\Lock\OpenTransactions;
use Orbel\Notifications\SmtpEmail;
use Orbel\Security\Crypt;
use Orbel\Security\Limit;
use Orbel\Security\PrivateFolder;
use Psr\Clock\ClockInterface;

/**
 * Starts the classes of the core that a project calls without receiving them.
 *
 * @internal
 */
final readonly class ProjectFacades
{
    public CallTime $callTime;

    public JobCalls $jobCalls;

    public ServiceChoices $choices;

    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private Substitutes $substitutes,
    ) {
        $this->callTime = new CallTime();
        $this->jobCalls = new JobCalls();
        $this->choices = new ServiceChoices($this->jobCalls, self::turns($stores, $substitutes->clock));
    }

    public function start(): void
    {
        [$transaction, $reads] = [$this->databases->transaction, $this->databases->reads];
        Crypt::start($this->needs->encryptionKeys());
        Lock::start($this->stores->locks, new OpenTransactions($transaction, $reads));
        Http::start(($this->substitutes->calls)(new HttpClient(
            $this->settings->allowedPrivateHosts(),
            static fn(): bool => $transaction->isOpen,
            new CallTrace($this->databases->tracer),
            $this->callTime,
            $this->jobCalls,
            new Breaker(),
            new CallMetrics($this->databases->metrics),
        )));

        RoundRobin::start($this->choices);

        if ($this->needs->checksPasswords) {
            PrivateFolder::in(sys_get_temp_dir());
        }
    }

    /** @return ?SmtpEmail null when the project gives no mail server */
    public function mailServer(): ?SmtpEmail
    {
        $settings = $this->settings->email();

        return $settings === null ? null : new SmtpEmail(
            $settings,
            $this->settings->allowedPrivateHosts(),
            $this->callTime,
            $this->jobCalls,
            $this->substitutes->clock,
        );
    }

    /**
     * Where the project counts its requests, so for all its servers together (B36).
     *
     * @return Closure(string): int
     */
    private static function turns(ProjectStores $stores, ClockInterface $clock): Closure
    {
        return static fn(string $group): int => $stores->counters->routes
            ->count(Limit::turns(), 'turn ' . hash('xxh128', $group), $clock->now())
            ->requests;
    }
}
