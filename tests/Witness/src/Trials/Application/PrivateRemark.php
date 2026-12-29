<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;
use Orbel\Observability\Log;

final readonly class PrivateRemark
{
    private const array FIELDS = [
        'user.password', 'client_secret', 'resetToken', 'Authorization', 'session.cookie', 'credential', 'api_key',
        'private_key', 'EMAIL', 'customer.phone', 'customerPhone', 'iban', 'card_number', 'pin', 'otp', 'shipping.id',
        'diagnosis',
    ];

    public function run(Caller $caller, RemarkInput $input): void
    {
        Log::info('remark.private', 'Remark written', array_fill_keys(self::FIELDS, $input->text));
    }
}
