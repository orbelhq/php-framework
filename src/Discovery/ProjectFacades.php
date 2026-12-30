<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Config\CoreSettings;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\CallMetrics;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\CallTrace;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpClient;
use Orbel\Http\Client\JobCalls;
use Orbel\Lock\Lock;
use Orbel\Lock\OpenTransactions;
use Orbel\Security\Crypt;
use Orbel\Security\PrivateFolder;

/**
 * Starts the classes of the core that a project calls without receiving them.
 *
 * @internal
 */
final readonly class ProjectFacades
{
    public CallTime $callTime;

    public JobCalls $jobCalls;

    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private Substitutes $substitutes,
    ) {
        $this->callTime = new CallTime();
        $this->jobCalls = new JobCalls();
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

        if ($this->needs->checksPasswords) {
            PrivateFolder::in(sys_get_temp_dir());
        }
    }
}
