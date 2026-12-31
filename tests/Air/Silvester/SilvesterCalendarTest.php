<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class SilvesterCalendarTest extends TestCase
{
    #[DataProvider('dateProvider')]
    public function testLatestYear(string $utc, int $expectedYear, bool $expectedRunning): void
    {
        $calendar = new SilvesterCalendar(new MockClock($utc, 'UTC'));

        $this->assertSame($expectedYear, $calendar->getLatestYear());
        $this->assertSame($expectedRunning, $calendar->isRunning($expectedYear));
        $this->assertFalse($calendar->isRunning($expectedYear - 1));
    }

    public static function dateProvider(): array
    {
        return [
            'Sommer' => ['2026-07-01 12:00:00', 2025, false],
            'Anfang Dezember' => ['2026-12-05 12:00:00', 2025, false],
            'kurz vor dem 31.12. in Berlin' => ['2026-12-30 22:59:59', 2025, false],
            '31.12. in Berlin, noch 30.12. UTC' => ['2026-12-30 23:00:00', 2026, true],
            'nach Mitternacht in Berlin, noch 2026 UTC' => ['2026-12-31 23:30:00', 2026, true],
            'Ende Januar' => ['2027-01-31 12:00:00', 2026, true],
            'Februar' => ['2027-02-01 12:00:00', 2026, false],
        ];
    }
}
