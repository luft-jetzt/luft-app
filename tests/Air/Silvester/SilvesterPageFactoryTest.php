<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterCalendar;
use App\Air\Silvester\SilvesterNight;
use App\Air\Silvester\SilvesterNightStorage;
use App\Air\Silvester\SilvesterPage;
use App\Air\Silvester\SilvesterPageFactory;
use App\Air\Silvester\SilvesterStatement;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class SilvesterPageFactoryTest extends TestCase
{
    public function testLastFinishedNightStaysMainCurveUntilNewValuesArrive(): void
    {
        $page = $this->createPage('2026-12-31 20:00', [SilvesterNightBuilder::build(2025), SilvesterNightBuilder::build(2021)]);

        $this->assertSame(2025, $page->night->year);
        $this->assertSame('Die Werte zum Jahreswechsel 2026/27 folgen, sobald das Umweltbundesamt sie veröffentlicht.', $page->notice);
        $this->assertSame('In der ersten Stunde des Jahres 2026 war fast fünfmal so viel Feinstaub in der Luft wie in der Stunde davor.', $page->statement);
        $this->assertSame(2021, $page->salesBanNight?->year);
        $this->assertSame('Verkaufsverbot', $page->getChartData()['comparisons'][0]['note']);
        $this->assertSame(350, $page->stationCount);
    }

    public function testTooFewStationsDoNotCount(): void
    {
        $page = $this->createPage('2027-01-01 03:00', [SilvesterNightBuilder::build(2026, 0, 199), SilvesterNightBuilder::build(2025)]);

        $this->assertSame(2025, $page->night->year);
        $this->assertSame([], $page->comparisonNights);
        $this->assertNotNull($page->notice);
    }

    public function testPartialNightBeforeMidnightClaimsNothingAboutTheFirstHour(): void
    {
        $page = $this->createPage('2027-01-01 03:00', [SilvesterNightBuilder::build(2026, -3), SilvesterNightBuilder::build(2025)]);

        $this->assertSame(2026, $page->night->year);
        $this->assertSame('Am Silvestertag zwischen 21 und 22 Uhr lag der mittlere Feinstaubwert bei 15 µg/m³.', $page->statement);
        $this->assertSame('Bisher liegen Werte bis 22 Uhr vor. Der Rest folgt, sobald das Umweltbundesamt ihn veröffentlicht.', $page->notice);

        $values = $page->getChartData()['main']['values'];
        $this->assertCount(24, $values);
        $this->assertSame(15, $values[9]);
        $this->assertNull($values[10]);
    }

    public function testMissingHourBeforeMidnightGivesNoComparison(): void
    {
        $page = $this->createPage('2027-01-02 12:00', [SilvesterNightBuilder::build(2026, 3, missing: [-1])]);

        $this->assertSame('In der ersten Stunde des Jahres 2027 lag der mittlere Feinstaubwert bei 71 µg/m³.', $page->statement);
        $this->assertStringStartsWith('Bisher liegen 15 von 24 Stunden vor.', (string) $page->notice);
    }

    public function testCompleteNightNeedsNoNotice(): void
    {
        $page = $this->createPage('2027-01-03 12:00', [SilvesterNightBuilder::build(2026), SilvesterNightBuilder::build(2025)]);

        $this->assertSame(2026, $page->night->year);
        $this->assertNull($page->notice);
    }

    public function testAfterWinterNothingIsPromised(): void
    {
        $missing = $this->createPage('2027-07-01 12:00', [SilvesterNightBuilder::build(2025)]);
        $this->assertSame(2025, $missing->night->year);
        $this->assertNull($missing->notice);

        $partial = $this->createPage('2027-07-01 12:00', [SilvesterNightBuilder::build(2026, 2)]);
        $this->assertSame('Für diese Nacht liegen nur Werte bis 3 Uhr vor.', $partial->notice);
    }

    public function testBeforeNewYearsEveLastNightIsShownWithoutNotice(): void
    {
        $page = $this->createPage('2026-12-05 12:00', [SilvesterNightBuilder::build(2026, -3), SilvesterNightBuilder::build(2025)]);

        $this->assertSame(2025, $page->night->year);
        $this->assertNull($page->notice);
    }

    public function testComparisonsAreLimitedButKeepSalesBan(): void
    {
        $nights = array_map(static fn (int $year): SilvesterNight => SilvesterNightBuilder::build($year), range(2028, 2020));
        $page = $this->createPage('2029-01-02 12:00', $nights);

        $this->assertSame(
            [2027, 2026, 2025, 2024, 2021],
            array_map(static fn (SilvesterNight $night): int => $night->year, $page->comparisonNights),
        );
    }

    public function testNoDataGivesNoPage(): void
    {
        $this->assertNull($this->createFactory('2026-12-31 20:00', [])->create());
    }

    private function createPage(string $now, array $nights): SilvesterPage
    {
        $page = $this->createFactory($now, $nights)->create();
        $this->assertNotNull($page);

        return $page;
    }

    /** @param list<SilvesterNight> $nights neueste zuerst */
    private function createFactory(string $now, array $nights): SilvesterPageFactory
    {
        $storage = $this->createStub(SilvesterNightStorage::class);
        $storage->method('findAllUntil')->willReturnCallback(
            static fn (int $latestYear): array => array_values(array_filter($nights, static fn (SilvesterNight $night): bool => $night->year <= $latestYear)),
        );

        return new SilvesterPageFactory($storage, new SilvesterCalendar(new MockClock($now, 'Europe/Berlin')), new SilvesterStatement());
    }
}
