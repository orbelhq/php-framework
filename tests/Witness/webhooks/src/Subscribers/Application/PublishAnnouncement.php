<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\Errors\AnnouncementRefused;
use Orbel\Application\Caller;
use Orbel\Http\Webhooks\Webhooks;

final readonly class PublishAnnouncement
{
    public function __construct(private SubscriberQueries $subscribers, private Webhooks $webhooks) {}

    public function run(Caller $caller, PublishAnnouncementInput $input): void
    {
        $targets = $this->subscribers->listTargets($caller);
        $this->webhooks->send($targets, 'announcement.published', ['text' => $input->text]);
        AnnouncementRefused::when($input->isRefused);
    }
}
