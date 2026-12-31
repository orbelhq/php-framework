<?php

declare(strict_types=1);

namespace Payments\Transfers\Application;

use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Payments\Transfers\Domain\Transfer;
use Payments\Transfers\Domain\TransferId;
use Payments\Transfers\Domain\TransferRepository;

final readonly class SendTransfer
{
    public function __construct(private TransferRepository $transfers) {}

    public function run(Caller $caller, SendTransferInput $input): TransferView
    {
        $transfer = Transfer::send(TransferId::new(), $caller->id, $input->amount);
        $this->transfers->save($transfer);
        Log::debug('transfer.sent', 'Transfer sent', ['reference.length' => mb_strlen($input->reference ?? '')]);

        return new TransferView($transfer->id, $transfer->amount);
    }
}
