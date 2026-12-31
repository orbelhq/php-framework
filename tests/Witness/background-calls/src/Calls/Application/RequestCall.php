<?php

declare(strict_types=1);

namespace Errands\Calls\Application;

use Errands\Calls\Domain\Call;
use Errands\Calls\Domain\CallRepository;
use Errands\Calls\Domain\RequestedCall;
use Orbel\Application\Caller;

final readonly class RequestCall
{
    public function __construct(private CallRepository $calls) {}

    public function run(Caller $caller, RequestCallInput $input): CallView
    {
        $call = $input->isLong ? Call::requestWithMoreTime($input->url) : Call::request(new RequestedCall(
            $input->method,
            $input->url,
            $input->nextUrl,
            $input->idempotencyKey,
            $input->keepsEachAnswer,
        ));
        $this->calls->save($call);

        return CallView::of($call);
    }
}
