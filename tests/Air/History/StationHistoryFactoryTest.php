<?php declare(strict_types=1);

namespace App\Tests\Air\History;

use App\Air\AirQuality\Calculator\AirQualityCalculator;
use App\Air\AirQuality\PollutionLevel\CO2Level;
use App\Air\AirQuality\PollutionLevel\O3Level;
use App\Air\AirQuality\PollutionLevel\PM10Level;
use App\Air\AirQuality\PollutionLevel\TemperatureLevel;
use App\Air\AirQuality\PollutionLevel\UVIndexLevel;
use App\Air\AirQuality\PollutionLevel\UVIndexMaxLevel;
use App\Air\History\HistoryPeriod;
use App\Air\History\HistoryRow;
use App\Air\History\HistorySeries;
use App\Air\History\StationHistory;
use App\Air\History\StationHistoryFactory;
use App\Air\Pollutant\CO2;
use App\Air\Pollutant\O3;
use App\Air\Pollutant\PM10;
use App\Air\Pollutant\PollutantInterface;
use App\Air\Pollutant\Temperature;
use App\Air\Pollutant\UVIndex;
use App\Air\Pollutant\UVIndexMax;
use App\Air\PollutantList\PollutantList;
use App\Entity\Data;
use App\Entity\Station;
use App\Repository\DataRepository;
use App\Twig\Extension\AtmosphaereTwigExtension;
use PHPUnit\Framework\TestCase;

class StationHistoryFactoryTest extends TestCase
{
    public function testStationWithoutValues(): void
    {
        $history = $this->create([]);

        $this->assertTrue($history->isEmpty());
        $this->assertFalse($history->isRated());
        $this->assertSame([], $history->days);
    }

    public function testRepositoryIsAskedForStationAndPeriod(): void
    {
        $station = new Station(53.25, 10.41);
        $period = $this->createPeriod();
        $repository = $this->createMock(DataRepository::class);
        $repository
            ->expects($this->once())
            ->method('findHourlyMaximaForStation')
            ->with($station, [1, 2, 8, 11, 9, 7], $period->from, $period->until)
            ->willReturn([]);

        $this->createFactory($repository)->create($station, $period);
    }

    public function testOneSeriesPerPollutantInFixedOrder(): void
    {
        $history = $this->create([
            [PollutantInterface::POLLUTANT_O3, '2026-10-24 10:00:00', 50],
            [PollutantInterface::POLLUTANT_CO2, '2026-10-24 10:00:00', 428.5],
            [PollutantInterface::POLLUTANT_PM10, '2026-10-24 10:12:30', 8],
            [PollutantInterface::POLLUTANT_PM10, '2026-10-24 11:59:59', 120],
            [PollutantInterface::POLLUTANT_PM10, '2026-10-24 12:00:00', 5],
        ]);

        $this->assertSame(['pm10', 'o3', 'co2'], array_map(static fn (HistorySeries $series): string => $series->pollutant->getIdentifier(), $history->series));
        $this->assertSame(120.0, $history->series[0]->getMaximum()->value);

        $ten = (new \DateTimeImmutable('2026-10-24 10:00:00 UTC'))->getTimestamp();
        // Stufe 5 (sehr schlecht) über dem obersten Grenzwert, wie auf der Stationsseite
        $this->assertSame([[$ten, 8.0, 1], [$ten + 3600, 120.0, 5], [$ten + 7200, 5.0, 1]], $history->series[0]->getPoints());
    }

    public function testUvIndexTemperatureAndCo2AreNotRated(): void
    {
        $history = $this->create([
            [PollutantInterface::POLLUTANT_UVINDEX, '2026-10-24 10:00:00', 9],
            [PollutantInterface::POLLUTANT_UVINDEXMAX, '2026-10-24 10:00:00', 11],
            [PollutantInterface::POLLUTANT_TEMPERATURE, '2026-10-24 10:00:00', -4],
            [PollutantInterface::POLLUTANT_CO2, '2026-10-24 10:00:00', 900],
        ]);

        $this->assertFalse($history->isRated());
        $this->assertCount(4, $history->series);

        foreach ($history->series as $series) {
            $this->assertSame(0, $series->values[0]->level);
        }
    }

    public function testRowsAreGroupedByGermanDayNewestFirst(): void
    {
        $history = $this->create([
            [PollutantInterface::POLLUTANT_PM10, '2026-10-24 21:59:00', 1], // 23:59 Uhr
            [PollutantInterface::POLLUTANT_PM10, '2026-10-24 22:01:00', 2], // 0:01 Uhr am nächsten Tag
            [PollutantInterface::POLLUTANT_O3, '2026-10-24 22:00:00', 3],
        ]);

        $this->assertSame(['2026-10-25', '2026-10-24'], array_keys($history->days));
        $this->assertCount(1, $history->days['2026-10-25']);
        $this->assertSame('0', $history->days['2026-10-25'][0]->hour->format('G'));
        $this->assertSame(['pm10', 'o3'], array_keys($history->days['2026-10-25'][0]->values));
        $this->assertSame('23', $history->days['2026-10-24'][0]->hour->format('G'));
    }

    public function testRepeatedHourAtTheEndOfSummerTime(): void
    {
        $history = $this->create(array_map(static fn (int $hour): array => [PollutantInterface::POLLUTANT_PM10, sprintf('2026-10-24 22:00:00 +%d hours', $hour), $hour], range(0, 4)));

        $this->assertSame(
            [['3', null], ['2', 'Winterzeit'], ['2', 'Sommerzeit'], ['1', null], ['0', null]],
            array_map(static fn (HistoryRow $row): array => [$row->hour->format('G'), $row->getSeason()], $history->days['2026-10-25']),
        );
    }

    /** @param list<array{int, string, int|float}> $values Schadstoff, Zeit in UTC, Wert */
    private function create(array $values): StationHistory
    {
        $station = new Station(53.25, 10.41);
        $repository = $this->createStub(DataRepository::class);
        $repository->method('findHourlyMaximaForStation')->willReturn(array_map(static fn (array $value): Data => (new Data())
            ->setStation($station)
            ->setPollutant($value[0])
            ->setDateTime(new \DateTime($value[1], new \DateTimeZone('UTC')))
            ->setValue($value[2]), $values));

        return $this->createFactory($repository)->create($station, $this->createPeriod());
    }

    private function createPeriod(): HistoryPeriod
    {
        return HistoryPeriod::fromQuery('2026-10-24', '2026-10-25', new \DateTimeImmutable('2026-12-31 12:00:00'));
    }

    private function createFactory(DataRepository $repository): StationHistoryFactory
    {
        $pollutantList = new PollutantList();
        $calculator = new AirQualityCalculator();

        foreach ([new PM10(), new O3(), new UVIndex(), new UVIndexMax(), new Temperature(), new CO2()] as $pollutant) {
            $pollutantList->addPollutant($pollutant);
        }

        foreach ([new PM10Level(), new O3Level(), new UVIndexLevel(), new UVIndexMaxLevel(), new TemperatureLevel(), new CO2Level()] as $level) {
            $calculator->addPollutionLevel($level);
        }

        return new StationHistoryFactory($repository, $pollutantList, $calculator, new AtmosphaereTwigExtension());
    }
}
