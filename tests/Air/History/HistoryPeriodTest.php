<?php declare(strict_types=1);

namespace App\Tests\Air\History;

use App\Air\History\HistoryPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HistoryPeriodTest extends TestCase
{
    /** 13:30 Uhr in Deutschland */
    private const string NOW = '2026-07-15 11:30:00';

    #[DataProvider('periods')]
    public function testPeriod(string $expectedFrom, string $expectedUntil, bool $expectedShortened, mixed $from, mixed $until, string $now = self::NOW): void
    {
        $period = HistoryPeriod::fromQuery($from, $until, new \DateTimeImmutable($now, new \DateTimeZone('UTC')));

        $this->assertSame([$expectedFrom, $expectedUntil, $expectedShortened], [$period->from->format('Y-m-d H:i T'), $period->until->format('Y-m-d H:i T'), $period->shortened]);
    }

    /** @return iterable<string, array<mixed>> */
    public static function periods(): iterable
    {
        $default = ['2026-07-12 13:00 CEST', '2026-07-15 14:00 CEST', false];
        $latest = ['2026-06-15 00:00 CEST', '2026-07-15 14:00 CEST', true];

        yield 'ohne Angabe' => [...$default, null, null];
        yield 'leer' => [...$default, '', ''];
        yield 'unlesbar' => [...$default, 'gestern', "2026-07-01' OR 1=1"];
        yield 'Listen' => [...$default, ['2026-07-01'], ['a' => ['b' => 'c']]];
        yield 'Tag gibt es nicht' => [...$default, '2026-02-30', '2026-13-01'];
        yield 'Zeilenumbruch am Ende' => [...$default, "2026-07-01\n", null];
        yield 'ein Tag' => ['2026-07-01 00:00 CEST', '2026-07-02 00:00 CEST', false, '2026-07-01', '2026-07-01'];
        yield 'mehrere Tage' => ['2026-07-01 00:00 CEST', '2026-07-11 00:00 CEST', false, '2026-07-01', '2026-07-10'];
        yield 'vertauscht' => ['2026-07-01 00:00 CEST', '2026-07-11 00:00 CEST', false, '2026-07-10', '2026-07-01'];
        yield 'nur Ende' => ['2026-05-02 00:00 CEST', '2026-05-05 00:00 CEST', false, null, '2026-05-04'];
        yield 'nur Anfang' => ['2026-07-10 00:00 CEST', '2026-07-15 14:00 CEST', false, '2026-07-10', null];
        yield 'nur Anfang, lange her' => ['2026-01-01 00:00 CET', '2026-02-01 00:00 CET', true, '2026-01-01', 'x'];
        yield 'genau 31 Tage' => ['2026-05-01 00:00 CEST', '2026-06-01 00:00 CEST', false, '2026-05-01', '2026-05-31'];
        yield '32 Tage' => ['2026-05-02 00:00 CEST', '2026-06-02 00:00 CEST', true, '2026-05-01', '2026-06-01'];
        yield 'riesig' => [...$latest, '0001-01-01', '9999-12-31'];
        yield 'Zukunft' => ['2026-07-15 00:00 CEST', '2026-07-15 14:00 CEST', false, '2030-01-01', '2031-01-01'];
        yield 'Jahr 1' => ['1950-01-01 00:00 CET', '1950-01-02 00:00 CET', false, '0001-01-01', '0001-01-01'];
        yield 'Beginn der Sommerzeit' => ['2026-03-29 00:00 CET', '2026-03-30 00:00 CEST', false, '2026-03-29', '2026-03-29'];
        yield 'nach Mitternacht in Deutschland, vorher in UTC' => ['2026-07-16 00:00 CEST', '2026-07-16 01:00 CEST', false, '2026-07-16', '2026-07-16', '2026-07-15 22:30:00'];
        yield 'doppelte Stunde, erster Durchgang' => ['2026-10-22 02:00 CEST', '2026-10-25 02:00 CET', false, null, null, '2026-10-25 00:30:00'];
        yield 'doppelte Stunde, zweiter Durchgang' => ['2026-10-22 02:00 CEST', '2026-10-25 03:00 CET', false, null, null, '2026-10-25 01:30:00'];
    }

    public function testNeverLongerThanTheLimit(): void
    {
        foreach ([[null, null], ['2000-01-01', null], [null, '2000-01-01'], ['1900-01-01', '2999-01-01'], ['2999-01-01', '1900-01-01']] as [$from, $until]) {
            $period = HistoryPeriod::fromQuery($from, $until, new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));

            $this->assertLessThan($period->until, $period->from);
            $this->assertLessThanOrEqual(HistoryPeriod::MAX_DAYS * 86400, $period->until->getTimestamp() - $period->from->getTimestamp());
        }
    }

    public function testMidnightsAndLastDay(): void
    {
        $period = HistoryPeriod::fromQuery('2026-10-24', '2026-10-26', new \DateTimeImmutable('2026-12-31'));

        $this->assertSame(['2026-10-24 00:00 CEST', '2026-10-25 00:00 CEST', '2026-10-26 00:00 CET'], array_map(static fn (\DateTimeImmutable $day): string => $day->format('Y-m-d H:i T'), $period->getMidnights()));
        $this->assertSame('2026-10-26', $period->getLastDay()->format('Y-m-d'));

        $rolling = HistoryPeriod::fromQuery(null, null, new \DateTimeImmutable('2026-07-15 11:30:00', new \DateTimeZone('UTC')));
        $this->assertSame(['13', '14', '15'], array_map(static fn (\DateTimeImmutable $day): string => $day->format('d'), $rolling->getMidnights()));
    }
}
