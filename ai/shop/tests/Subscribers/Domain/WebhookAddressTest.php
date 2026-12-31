<?php

declare(strict_types=1);

namespace App\Tests\Subscribers\Domain;

use App\Subscribers\Domain\Errors\InvalidWebhookAddress;
use App\Subscribers\Domain\WebhookAddress;
use PHPUnit\Framework\TestCase;

final class WebhookAddressTest extends TestCase
{
    public function testInvalidWebhookAddressAccepts2000Characters(): void
    {
        self::assertSame(2_000, strlen(new WebhookAddress(str_pad('https://partner.example.com/', 2_000, 'a'))->value));
    }

    public function testInvalidWebhookAddressRejectsMoreThan2000Characters(): void
    {
        $this->expectException(InvalidWebhookAddress::class);
        new WebhookAddress(str_pad('https://partner.example.com/', 2_001, 'a'));
    }

    public function testInvalidWebhookAddressRejectsAnAddressThatIsNotEncrypted(): void
    {
        $this->expectException(InvalidWebhookAddress::class);
        new WebhookAddress('http://partner.example.com');
    }

    public function testInvalidWebhookAddressRejectsAPassword(): void
    {
        $this->expectException(InvalidWebhookAddress::class);
        new WebhookAddress('https://ann:secret@partner.example.com');
    }

    public function testInvalidWebhookAddressRejectsATextThatIsNotAnAddress(): void
    {
        $this->expectException(InvalidWebhookAddress::class);
        new WebhookAddress('https://');
    }
}
