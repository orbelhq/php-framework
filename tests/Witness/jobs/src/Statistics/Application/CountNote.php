<?php

declare(strict_types=1);

namespace Printshop\Statistics\Application;

use Orbel\Application\Caller;
use Printshop\Statistics\Domain\NoteCountId;
use Printshop\Statistics\Domain\NoteCountRepository;

final readonly class CountNote
{
    public function __construct(private NoteCountRepository $counts) {}

    public function run(Caller $caller, NoteCountId $orderId): void
    {
        $count = $this->counts->getOrStart($orderId);
        $count->add();
        $this->counts->save($count);
    }
}
