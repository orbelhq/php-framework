<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery\Summary;

use Energy\Invoices\Application\RemindInvoice;
use Energy\Meters\Application\RecordEvenHour;
use Florist\Orders\Application\OrderPaidNotification;
use Florist\Orders\Application\OrderShippedNotification;
use Florist\Orders\Domain\Events\OrderPaid;
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\Summary\ProjectSummary;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\TestCase;
use Printshop\Orders\Domain\Events\OrderNoteAdded;
use Printshop\Orders\Domain\OrderId;

final class ProjectSummaryTest extends TestCase
{
    public function testSaysNothingOfAProjectWithoutADomain(): void
    {
        $summary = ProjectSummary::written(new ProjectFolder(NewProject::empty()));

        self::assertStringEndsWith('"routes":[],"listeners":[],"schedules":[],"events":[]}', $summary);
    }

    public function testGivesTheWholeDocumentAlsoWhenTheApiKeepsItClosed(): void
    {
        $document = self::part('openapi', 'jobs');

        self::assertIsArray($document['paths'] ?? null);
        self::assertArrayHasKey('/v1/orders', $document['paths']);
    }

    public function testGivesEachRouteTheDomainThatDeclaresIt(): void
    {
        $domains = array_column(self::part('routes', 'webhooks'), 'domain', 'path');

        self::assertSame(['Orders', 'Orders'], [$domains['/v1/orders'] ?? '', $domains['/v1/webhooks/cards'] ?? '']);
    }

    public function testNamesTheListenersOfAnEvent(): void
    {
        $listeners = self::part('listeners', 'notifications');

        self::assertContains(
            ['domain' => 'Orders', 'event' => OrderPaid::class, 'action' => OrderPaidNotification::class],
            $listeners,
        );
    }

    public function testNamesOnceANotificationThatHasSeveralChannels(): void
    {
        $listeners = self::part('listeners', 'notifications');

        self::assertCount(1, array_keys(array_column($listeners, 'action'), OrderShippedNotification::class, true));
    }

    public function testGivesTheHoursAsTheProjectWroteThem(): void
    {
        $schedules = self::part('schedules', 'schedules');

        self::assertSame(
            ['domain' => 'Invoices', 'action' => RemindInvoice::class, 'when' => ['every' => '1 minute']],
            $schedules[0] ?? null,
        );
        self::assertContains([
            'domain' => 'Meters',
            'action' => RecordEvenHour::class,
            'when' => ['cron' => '* */2 * * *', 'timeZone' => 'Asia/Tokyo'],
        ], $schedules);
    }

    public function testGivesTheFieldsOfAnEvent(): void
    {
        self::assertSame([[
            'domain' => 'Orders',
            'event' => OrderNoteAdded::class,
            'fields' => [
                ['name' => 'orderId', 'type' => OrderId::class, 'isNullable' => false],
                ['name' => 'text', 'type' => 'string', 'isNullable' => false],
                ['name' => 'position', 'type' => 'int', 'isNullable' => false],
            ],
        ]], self::part('events', 'jobs'));
    }

    /** @return array<mixed> */
    private static function part(string $key, string $witness): array
    {
        $written = ProjectSummary::written(new ProjectFolder(dirname(__DIR__, 2) . "/Witness/{$witness}"));
        $summary = json_decode($written, associative: true, flags: JSON_THROW_ON_ERROR);
        $part = is_array($summary) ? $summary[$key] ?? null : null;

        return is_array($part) ? $part : self::fail("There is no {$key}.");
    }
}
