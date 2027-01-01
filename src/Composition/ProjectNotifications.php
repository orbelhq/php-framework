<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use LogicException;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Notifications\EmailProvider;
use Orbel\Notifications\Notifier;
use Orbel\Notifications\Push\PushCompanies;
use Orbel\Notifications\Push\PushSender;
use Orbel\Notifications\PushAddresses;
use Orbel\Notifications\PushProvider;
use Orbel\Notifications\ScreenSender;
use Orbel\Notifications\SmtpEmail;
use Orbel\Persistence\Transaction\SqlUnitOfWork;

/**
 * Builds what carries the notifications of a project.
 *
 * @internal
 */
final readonly class ProjectNotifications
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectSessions $sessions,
        private ProjectFacades $facades,
        private Substitutes $substitutes,
    ) {}

    /** @param Closure(class-string): object $build */
    public function notifier(Closure $build): Notifier
    {
        $channels = $this->needs->channels;
        $companies = $channels->pushCompanies();
        $screen = $this->settings->isLocal() ? new ScreenSender() : null;
        $pushes = $companies === null ? null : $this->pushes($companies, $build);
        $mailServer = $this->mailServer();

        return $mailServer === null
            ? new Notifier($channels, $build, $screen, $pushes)
            : new Notifier(
                $channels->withMailServer($mailServer::class),
                static fn(string $company): object => $company === $mailServer::class ? $mailServer : $build($company),
                $screen,
                $pushes,
            );
    }

    /** @return ?EmailProvider null when the project gives no mail server */
    private function mailServer(): ?EmailProvider
    {
        $substitute = $this->substitutes->objects[EmailProvider::class] ?? null;

        return $substitute instanceof EmailProvider ? $substitute : $this->smtpServer();
    }

    private function smtpServer(): ?SmtpEmail
    {
        $settings = $this->settings->email();

        return $settings === null ? null : new SmtpEmail(
            $settings,
            $this->settings->allowedPrivateHosts(),
            $this->facades->callTime,
            $this->facades->jobCalls,
            $this->substitutes->clock,
        );
    }

    /** @param Closure(class-string): object $build */
    private function pushes(PushCompanies $companies, Closure $build): PushSender
    {
        return new PushSender(
            $companies,
            array_filter(array_map($build, $companies->byName), static fn(object $one) => $one instanceof PushProvider),
            $this->addresses($build),
            new SqlUnitOfWork($this->databases->transaction),
            $this->facades->choices,
        );
    }

    /** @param Closure(class-string): object $build */
    private function addresses(Closure $build): PushAddresses
    {
        $own = $this->needs->pushAddresses;
        $addresses = $own === null
            ? $this->sessions->devices()
            : $this->substitutes->objects[PushAddresses::class] ?? $build($own);

        return $addresses instanceof PushAddresses
            ? $addresses
            : throw new LogicException("{$own} is not a PushAddresses.");
    }
}
