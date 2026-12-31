<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure;

use App\Receipts\Application\ReceiptGateway;
use App\Receipts\Domain\ReceiptId;
use Orbel\Config\Settings;
use Orbel\Http\Client\Http;
use Override;

final readonly class HttpReceiptGateway implements ReceiptGateway
{
    private string $url;

    public function __construct(Settings $settings)
    {
        $this->url = $settings->text('RECEIPT_SERVICE_URL');
    }

    #[Override]
    public function send(ReceiptId $receipt): void
    {
        Http::post($this->url, ['receiptId' => $receipt->value]);
    }
}
