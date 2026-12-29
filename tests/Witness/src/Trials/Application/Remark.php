<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;
use Orbel\Observability\Log;

final readonly class Remark
{
    public function run(Caller $caller, RemarkInput $input): void
    {
        $fields = ['remark.text' => $input->text];

        Log::debug('remark.debug', 'Remark written', $fields);
        Log::info('remark.info', 'Remark written', $fields);
        Log::warn('remark.warn', 'Remark written', $fields);
        Log::error('remark.error', 'Remark written', $fields);
    }
}
