<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterNightFactory;
use PHPUnit\Framework\TestCase;

class SilvesterNightFactoryTest extends TestCase
{
    public function testHoursAreAssignedByTheirBeginning(): void
    {
        $night = (new SilvesterNightFactory())->create(2025, ['1' => [
            '2025-12-31 11:00:00' => [1, 2, 99, '2025-12-31 12:00:00', '1'],
            '2025-12-31 12:00:00' => [1, 2, 4, '2025-12-31 13:00:00', '1'],
            '2025-12-31 23:00:00' => [1, 2, 15, '2026-01-01 00:00:00', '1'],
            '2026-01-01 00:00:00' => [1, 2, 71, '2026-01-01 01:00:00', '1'],
            '2026-01-01 11:00:00' => [1, 2, 10, '2026-01-01 12:00:00', '1'],
            '2026-01-01 12:00:00' => [1, 2, 99, '2026-01-01 13:00:00', '1'],
        ]], []);

        $this->assertCount(24, $night->getHours());
        $this->assertSame(4.0, $night->getHour(-12)->median);
        $this->assertSame(15.0, $night->getHour(-1)->median);
        $this->assertSame(71.0, $night->getHour(0)->median);
        $this->assertSame(10.0, $night->getHour(11)->median);
        $this->assertSame(4, $night->getValueCount());

        $this->assertSame('12 bis 13 Uhr', $night->getHour(-12)->getLabel());
        $this->assertSame('23 bis 24 Uhr', $night->getHour(-1)->getLabel());
        $this->assertSame('0 bis 1 Uhr', $night->getHour(0)->getLabel());
        $this->assertSame('11 bis 12 Uhr', $night->getHour(11)->getLabel());
    }

    public function testNullIsSkippedAndZeroIsKept(): void
    {
        $hour = (new SilvesterNightFactory())->create(2025, [
            '1' => $this->midnight(null),
            '2' => $this->midnight(0),
            '3' => $this->midnight(10),
            '4' => $this->midnight(20.5),
        ], ['4' => 'Musterstadt'])->getHour(0);

        $this->assertSame(3, $hour->stationCount);
        $this->assertSame(10.0, $hour->median);
        $this->assertSame(20.5, $hour->maximum);
        $this->assertSame('Musterstadt', $hour->maximumStation);
    }

    public function testUnexpectedRowsAreIgnored(): void
    {
        $night = (new SilvesterNightFactory())->create(2025, [
            '1' => 'kaputt',
            '2' => ['2026-01-01 00:00:00' => 'kaputt'],
            '3' => ['2026-01-01 00:00:00' => []],
            '4' => $this->midnight('71'),
            '5' => $this->midnight(-999),
            '6' => ['2026-01-01 00:00:00' => [5, 2, 40, '2026-01-01 01:00:00', '1']],
            '7' => ['2026-01-01 00:00:00' => [1, 1, 40, '2026-01-01 01:00:00', '1']],
        ], []);

        $this->assertSame(0, $night->getValueCount());
        $this->assertNull($night->getHour(0)->median);
    }

    private function midnight(mixed $value): array
    {
        return ['2026-01-01 00:00:00' => [1, 2, $value, '2026-01-01 01:00:00', '1']];
    }
}
