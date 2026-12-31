<?php

declare(strict_types=1);

namespace App\Tests\Invoices\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class InvoiceRoutesTest extends TestCase
{
    private const array DUE = ['amount' => 100, 'currency' => 'EUR'];

    private TestProject $api;

    private string $tom;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
    }

    public function testAnInvoiceHas12InstallmentsAtMost(): void
    {
        self::assertSame(201, $this->issue(12)->status);
        self::assertSame(422, $this->issue(13)->status);
    }

    public function testOnlyTheTeamIssuesAnInvoice(): void
    {
        self::assertSame(403, $this->api->as('ann')->post('/v1/invoices', ['amounts' => [self::DUE]])->status);
        self::assertSame(201, $this->issue(1)->status);
    }

    public function testOnlyTheTeamSeesAnInvoice(): void
    {
        $path = "/v1/invoices/{$this->issue(1)->body['id']}";

        self::assertSame(403, $this->api->as('ann')->get($path)->status);
        self::assertSame(200, $this->api->as($this->tom)->get($path)->status);
    }

    public function testOnlyTheTeamPaysAnInstallment(): void
    {
        $invoice = $this->issue(2)->body;
        $path = "/v1/invoices/{$invoice['id']}";
        $pay = "{$path}/installments/{$invoice['installments'][1]['id']}/pay";

        self::assertSame(403, $this->api->as('ann')->post($pay)->status);
        self::assertSame(200, $this->api->as($this->tom)->post($pay)->status);

        [$first, $second] = $this->api->as($this->tom)->get($path)->body['installments'];
        self::assertNull($first['paidAt']);
        self::assertNotNull($second['paidAt']);
    }

    private function issue(int $installments): TestAnswer
    {
        $amounts = array_fill(0, $installments, self::DUE);

        return $this->api->as($this->tom)->post('/v1/invoices', ['amounts' => $amounts]);
    }
}
