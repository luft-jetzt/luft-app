<?php declare(strict_types=1);

namespace App\Tests\Air\Verdict;

use App\Air\AirQuality\Calculator\AirQualityCalculator;
use App\Air\AirQuality\PollutionLevel\CO2Level;
use App\Air\AirQuality\PollutionLevel\NO2Level;
use App\Air\AirQuality\PollutionLevel\O3Level;
use App\Air\AirQuality\PollutionLevel\PM10Level;
use App\Air\AirQuality\PollutionLevel\PM25Level;
use App\Air\AirQuality\PollutionLevel\TemperatureLevel;
use App\Air\AirQuality\PollutionLevel\UVIndexLevel;
use App\Air\AirQuality\PollutionLevel\UVIndexMaxLevel;
use App\Air\Pollutant\PollutantInterface;
use App\Air\Verdict\AirVerdict;
use App\Air\Verdict\AirVerdictFactory;
use App\Air\Verdict\Measurement;
use App\Air\Verdict\StationLevel;
use App\Air\ViewModelFactory\PollutantViewModelFactory;
use App\Entity\Data;
use App\Entity\Station;
use App\Geo\Coordinate\Coordinate;
use App\Twig\Extension\AtmosphaereTwigExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class AirVerdictFactoryTest extends TestCase
{
    private const string NOW = '2026-12-31 12:00:00';

    /** Ein Breitengrad in Kilometern, damit sich Stationen in genauer Entfernung aufstellen lassen. */
    private const float KM_PER_DEGREE = 111.2;

    public function testCo2FromMaunaLoaDoesNotCount(): void
    {
        $maunaLoa = $this->createStation('USHIMALO', 11810, 'hqc');
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('LFTDTN1948', 0.4, 'ld'), PollutantInterface::POLLUTANT_PM10, 6),
            $this->createData($maunaLoa, PollutantInterface::POLLUTANT_CO2, 428.57),
        ]);

        $this->assertSame(1, $verdict->level);
        $this->assertSame(['pm10'], $this->identifiers($verdict->measurements));
        $this->assertSame([], $verdict->farther);
        $this->assertSame(['LFTDTN1948'], $this->stationCodes($verdict));
    }

    public function testCo2NextDoorDoesNotCountEither(): void
    {
        $verdict = $this->createForCoord([$this->createData($this->createStation('DENI001', 1), PollutantInterface::POLLUTANT_CO2, 900)]);

        $this->assertSame(0, $verdict->level);
        $this->assertNull($verdict->nearest);
    }

    public function testStationsBeyondRadiusAreSetApart(): void
    {
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('DENI001', 24.8), PollutantInterface::POLLUTANT_PM10, 15),
            $this->createData($this->createStation('DENI002', 25.3), PollutantInterface::POLLUTANT_O3, 200),
            $this->createData($this->createStation('DENI003', 101), PollutantInterface::POLLUTANT_NO2, 300),
        ]);

        $this->assertSame(2, $verdict->level);
        $this->assertSame(['pm10'], $this->identifiers($verdict->measurements));
        $this->assertSame(['DENI001'], $this->stationCodes($verdict));
        $this->assertSame(['o3'], $this->identifiers($verdict->farther));
    }

    public function testFartherValueIsLeftOutWhenPollutantIsMeasuredNearby(): void
    {
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('DENI001', 3), PollutantInterface::POLLUTANT_PM10, 5),
            $this->createData($this->createStation('DENI002', 40), PollutantInterface::POLLUTANT_PM10, 60),
        ]);

        $this->assertSame(1, $verdict->level);
        $this->assertSame([], $verdict->farther);
    }

    public function testNothingNearbyYieldsNoVerdictButNearestStation(): void
    {
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('DENI002', 60), PollutantInterface::POLLUTANT_O3, 200),
            $this->createData($this->createStation('DENI001', 43), PollutantInterface::POLLUTANT_PM10, 60),
        ]);

        $this->assertSame(0, $verdict->level);
        $this->assertSame([], $verdict->measurements);
        $this->assertSame([], $verdict->stations);
        $this->assertSame('DENI001', $verdict->nearest?->station->getStationCode());
        $this->assertEqualsWithDelta(43, $verdict->nearest->distance, 0.2);
        $this->assertSame(['pm10', 'o3'], $this->identifiers($verdict->farther));
    }

    public function testNoDataAtAll(): void
    {
        $verdict = $this->createForCoord([]);

        $this->assertSame(0, $verdict->level);
        $this->assertNull($verdict->nearest);
        $this->assertNull($verdict->getCommonTime());
        $this->assertSame('ohne Bewertung', (new AtmosphaereTwigExtension())->reason($verdict));
    }

    public function testNearestStationWinsPerPollutant(): void
    {
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('DENI002', 12), PollutantInterface::POLLUTANT_PM10, 60),
            $this->createData($this->createStation('DENI001', 8), PollutantInterface::POLLUTANT_PM10, 5),
        ]);

        $this->assertCount(1, $verdict->measurements);
        $this->assertSame('DENI001', $verdict->measurements[0]->station->getStationCode());
        $this->assertSame(1, $verdict->level);
        $this->assertSame(['DENI001', 'DENI002'], $this->stationCodes($verdict), 'nach Entfernung');
        $this->assertSame([1, 4], array_map(static fn (StationLevel $station): int => $station->level, $verdict->stations));
    }

    public function testOfficialStationWinsWhenBothAreClose(): void
    {
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('LFTDTN1', 0.4, 'ld'), PollutantInterface::POLLUTANT_PM10, 60),
            $this->createData($this->createStation('DENI001', 4.8), PollutantInterface::POLLUTANT_PM10, 5),
        ]);

        $this->assertSame('DENI001', $verdict->measurements[0]->station->getStationCode());
        $this->assertSame(1, $verdict->level);
    }

    public function testCitizenSensorWinsWhenOfficialStationIsNotClose(): void
    {
        $verdict = $this->createForCoord([
            $this->createData($this->createStation('LFTDTN1', 0.4, 'ld'), PollutantInterface::POLLUTANT_PM10, 60),
            $this->createData($this->createStation('DENI001', 5.2), PollutantInterface::POLLUTANT_PM10, 5),
        ]);

        $this->assertSame('LFTDTN1', $verdict->measurements[0]->station->getStationCode());
        $this->assertSame(4, $verdict->level);
    }

    public function testDecisivePollutantsComeFromTheData(): void
    {
        $station = $this->createStation('DENI001', 1);
        $extension = new AtmosphaereTwigExtension();

        $one = $this->createForCoord([
            $this->createData($station, PollutantInterface::POLLUTANT_PM10, 5),
            $this->createData($station, PollutantInterface::POLLUTANT_O3, 39),
        ]);
        $this->assertSame(['o3'], $this->identifiers($one->getDecisive()));
        $this->assertSame('Ozon gibt den Ausschlag', $extension->reason($one));

        $two = $this->createForCoord([
            $this->createData($station, PollutantInterface::POLLUTANT_PM25, 15),
            $this->createData($station, PollutantInterface::POLLUTANT_O3, 39),
        ]);
        $this->assertSame('Feinstaub PM2,5 und Ozon geben den Ausschlag', $extension->reason($two));

        $low = $this->createForCoord([
            $this->createData($station, PollutantInterface::POLLUTANT_PM10, 5),
            $this->createData($station, PollutantInterface::POLLUTANT_O3, 20),
        ]);
        $this->assertSame('alle Werte sind niedrig', $extension->reason($low));
    }

    #[DataProvider('valuesAroundHighestLimit')]
    public function testValuesAboveTheHighestLimitAreVeryBad(int $expectedLevel, int $pollutant, float $value): void
    {
        $verdict = $this->createForCoord([$this->createData($this->createStation('DENI001', 1), $pollutant, $value)]);

        $this->assertSame($expectedLevel, $verdict->level);
        $this->assertSame($expectedLevel, $verdict->stations[0]->level);
    }

    /** @return iterable<string, array{int, int, float}> */
    public static function valuesAroundHighestLimit(): iterable
    {
        yield 'PM10 bis 100' => [4, PollutantInterface::POLLUTANT_PM10, 100];
        yield 'PM10 über 100' => [5, PollutantInterface::POLLUTANT_PM10, 120];
        yield 'Ozon über 240' => [5, PollutantInterface::POLLUTANT_O3, 260];
    }

    public function testUvIndexAndDailyMaximumShareOneRow(): void
    {
        $station = $this->createStation('BFS864', 2, null);
        $verdict = $this->createForCoord([
            $this->createData($station, PollutantInterface::POLLUTANT_UVINDEXMAX, 7),
            $this->createData($station, PollutantInterface::POLLUTANT_UVINDEX, 0.5),
        ]);

        $this->assertSame(['uvindex'], $this->identifiers($verdict->measurements));
        $this->assertSame(0.5, $verdict->measurements[0]->value);
    }

    #[DataProvider('unratedPollutants')]
    public function testUvIndexAndTemperatureAreShownButNeverRated(int $pollutant, float $value, string $identifier): void
    {
        $station = $this->createStation('DENI001', 2);
        $alone = $this->createForCoord([$this->createData($station, $pollutant, $value)]);

        $this->assertSame(0, $alone->level);
        $this->assertSame([$identifier], $this->identifiers($alone->measurements));
        $this->assertFalse($alone->measurements[0]->outdated);
        $this->assertNull($alone->nearest, 'Nur ein bewerteter Wert taugt als nächste Station');

        $withPm10 = [$this->createData($station, $pollutant, $value), $this->createData($station, PollutantInterface::POLLUTANT_PM10, 5)];

        foreach ([$this->createForCoord($withPm10), $this->createFactory()->createForStation($station, $withPm10), $this->createFactory()->createForStations([$withPm10])] as $verdict) {
            $this->assertSame(1, $verdict->level);
            $this->assertSame(1, $verdict->stations[0]->level);
            $this->assertSame(['pm10'], $this->identifiers($verdict->getDecisive()));
            $this->assertSame(['pm10', $identifier], $this->identifiers($verdict->measurements));
        }
    }

    /** @return iterable<string, array{int, float, string}> */
    public static function unratedPollutants(): iterable
    {
        yield 'UV-Index' => [PollutantInterface::POLLUTANT_UVINDEX, 12, 'uvindex'];
        yield 'UV-Tageshöchstwert' => [PollutantInterface::POLLUTANT_UVINDEXMAX, 12, 'uvindex_max'];
        yield 'Temperatur' => [PollutantInterface::POLLUTANT_TEMPERATURE, 38, 'temperature'];
    }

    public function testValuesOlderThanADayAreShownButNotRated(): void
    {
        $station = $this->createStation('DENI063', 0);
        $verdict = $this->createFactory()->createForStation($station, [
            $this->createData($station, PollutantInterface::POLLUTANT_PM10, 80, '-3 days'),
            $this->createData($station, PollutantInterface::POLLUTANT_O3, 77, '-19 hours'),
        ]);

        $this->assertSame(3, $verdict->level);
        $this->assertSame(['pm10', 'o3'], $this->identifiers($verdict->measurements));
        $this->assertTrue($verdict->measurements[0]->outdated);
        $this->assertFalse($verdict->measurements[0]->isRated());
        $this->assertSame(['o3'], $this->identifiers($verdict->getDecisive()));
    }

    public function testStationShowsCo2WithoutVerdict(): void
    {
        $station = $this->createStation('USHIMALO', 0, 'hqc');
        $verdict = $this->createFactory()->createForStation($station, [$this->createData($station, PollutantInterface::POLLUTANT_CO2, 428.57, '-3 days')]);

        $this->assertSame(0, $verdict->level);
        $this->assertSame(['co2'], $this->identifiers($verdict->measurements));
        $this->assertFalse($verdict->measurements[0]->outdated, 'CO2 ist unbewertet, nicht veraltet');
    }

    public function testCityWithAssignedStationsUsesWorstOfficialValue(): void
    {
        $north = $this->createStation('DEHH001', 0);
        $south = $this->createStation('DEHH002', 0);
        $sensor = $this->createStation('LFTDTN1', 0, 'ld');

        $verdict = $this->createFactory()->createForStations([
            [$this->createData($sensor, PollutantInterface::POLLUTANT_PM10, 90)],
            [$this->createData($south, PollutantInterface::POLLUTANT_PM10, 30), $this->createData($south, PollutantInterface::POLLUTANT_CO2, 430)],
            [$this->createData($north, PollutantInterface::POLLUTANT_PM10, 15)],
            [],
        ]);

        $this->assertSame(3, $verdict->level);
        $this->assertSame('DEHH002', $verdict->measurements[0]->station->getStationCode());
        $this->assertSame(['DEHH001', 'DEHH002', 'LFTDTN1'], $this->stationCodes($verdict));
        $this->assertNull($verdict->stations[0]->distance);
    }

    public function testCommonTimeOnlyWhenValuesAreCloseTogether(): void
    {
        $station = $this->createStation('DENI001', 1);
        $values = fn (string $age): array => [
            $this->createData($station, PollutantInterface::POLLUTANT_PM10, 5, '-44 minutes'),
            $this->createData($station, PollutantInterface::POLLUTANT_O3, 20, $age),
        ];

        $this->assertSame('11:06', $this->createForCoord($values('-54 minutes'))->getCommonTime()?->format('H:i'));
        $this->assertNull($this->createForCoord($values('-4 hours'))->getCommonTime());
    }

    /** @param list<Data> $dataList */
    private function createForCoord(array $dataList): AirVerdict
    {
        return $this->createFactory()->createForCoord(new Coordinate(53.0, 10.0), $dataList);
    }

    private function createFactory(): AirVerdictFactory
    {
        $calculator = new AirQualityCalculator();

        foreach ([new PM10Level(), new PM25Level(), new O3Level(), new NO2Level(), new CO2Level(), new UVIndexLevel(), new UVIndexMaxLevel(), new TemperatureLevel()] as $level) {
            $calculator->addPollutionLevel($level);
        }

        return new AirVerdictFactory(new PollutantViewModelFactory($calculator), $calculator, new AtmosphaereTwigExtension(), new MockClock(self::NOW, 'UTC'));
    }

    private function createStation(string $stationCode, float $distance, ?string $provider = 'uba_de'): Station
    {
        $station = (new Station(53.0 - $distance / self::KM_PER_DEGREE, 10.0))->setStationCode($stationCode);

        return null === $provider ? $station : $station->setProvider($provider);
    }

    private function createData(Station $station, int $pollutant, float $value, string $age = '-44 minutes'): Data
    {
        return (new Data())
            ->setStation($station)
            ->setPollutant($pollutant)
            ->setValue($value)
            ->setDateTime(new \DateTime(self::NOW.' UTC '.$age));
    }

    /**
     * @param list<Measurement> $measurements
     *
     * @return list<string>
     */
    private function identifiers(array $measurements): array
    {
        return array_map(static fn (Measurement $measurement): string => $measurement->pollutant->getIdentifier(), $measurements);
    }

    /** @return list<?string> */
    private function stationCodes(AirVerdict $verdict): array
    {
        return array_map(static fn (StationLevel $station): ?string => $station->station->getStationCode(), $verdict->stations);
    }
}
