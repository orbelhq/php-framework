<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Push;

use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Notifications\Push\PushCompanies;
use Orbel\Notifications\Push\PushDevices;
use Orbel\Notifications\Push\RegisterDevice;
use Orbel\Notifications\Push\RegisterDeviceInput;
use Orbel\Notifications\PushAddress;
use Orbel\Security\Session\SqlSessions;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Notifications\Bakery\AlphaPush;
use Orbel\Tests\Notifications\Bakery\BetaPush;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\Session\SessionCounter;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RegisterDeviceTest extends TestCase
{
    /** @param non-empty-list<class-string> $companies */
    #[TestWith(['beta', [AlphaPush::class, BetaPush::class], 'beta'], 'the company of the device')]
    #[TestWith([null, [AlphaPush::class], 'alpha'], 'the only company')]
    public function testRegistersTheDeviceWithItsCompany(?string $asked, array $companies, string $company): void
    {
        self::assertEquals([new PushAddress('phone', $company)], self::register($asked, $companies));
    }

    #[TestWith([null, '"code":"required"'], 'no company')]
    #[TestWith(['gamma', '"code":"unknown_choice"'], 'an unknown company')]
    #[TestWith(['gamma', '"choices":["alpha","beta"]'], 'the companies that it can name')]
    public function testRefusesADeviceWithoutAKnownCompany(?string $asked, string $part): void
    {
        try {
            self::register($asked, [AlphaPush::class, BetaPush::class]);
            self::fail('The device was registered.');
        } catch (Problem $problem) {
            self::assertStringContainsString($part, $problem->response()->content);
        }
    }

    /**
     * @param non-empty-list<class-string> $companies
     * @return list<PushAddress> what the core then knows about this person
     */
    private static function register(?string $provider, array $companies): array
    {
        $base = TestDatabase::withCrates('sqlite:');
        $sessions = new SqlSessions($base->transaction, $base->readSide, 3, null);
        $devices = new PushDevices($base->transaction, $base->readSide, $sessions, new MovingClock(), 2);
        $action = new RegisterDevice($devices, PushCompanies::of($companies));
        $input = new RegisterDeviceInput();
        $input->deviceId = 'phone';
        $input->provider = $provider;
        $input->authorization = 'Bearer ' . SessionCounter::on($base)->signIn('ada')->token;

        $base->transaction->run(static fn() => $action->run(new Caller(new MovingClock()->now(), 'ada'), $input));

        return $devices->listByUser('ada');
    }
}
