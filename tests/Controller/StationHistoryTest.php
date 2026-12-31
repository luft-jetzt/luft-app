<?php declare(strict_types=1);

namespace App\Tests\Controller;

use App\Air\Pollutant\PollutantInterface;
use App\Entity\Data;
use App\Entity\Station;
use App\Repository\DataRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

/** Braucht eine Datenbank. Alles läuft in einer Transaktion, die am Ende zurückgerollt wird. */
class StationHistoryTest extends WebTestCase
{
    private const string PATH = '/ZZHIST1/history';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        static::getContainer()->set('clock', new MockClock('2026-12-31 11:30:00', 'UTC'));

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->entityManager->getConnection()->rollBack();

        parent::tearDown();
    }

    public function testHighestValuePerHourInGermanTime(): void
    {
        $this->createStation([
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 08:00:00', 11],
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 08:20:00', 44],
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 08:59:59', 22],
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 09:00:00', 7],
            [PollutantInterface::POLLUTANT_TEMPERATURE, '2026-12-31 08:20:00', -3],
        ]);

        $this->client->request('GET', self::PATH);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Frühere Messwerte');
        $this->assertSelectorCount(2, '.verlauf');
        $this->assertSame(['10 Sehr gut, 7 –', '9 Mäßig, 44 -3'], $this->rows());
        $this->assertSelectorExists('a[href="/ZZHIST1"]');
    }

    public function testParametersAreGermanDays(): void
    {
        $this->createStation([
            [PollutantInterface::POLLUTANT_O3, '2026-06-30 21:59:59', 1],
            [PollutantInterface::POLLUTANT_O3, '2026-06-30 22:00:00', 2],
            [PollutantInterface::POLLUTANT_O3, '2026-07-01 21:59:59', 3],
            [PollutantInterface::POLLUTANT_O3, '2026-07-01 22:00:00', 4],
        ]);

        $this->client->request('GET', self::PATH.'?from=2026-07-01&until=2026-07-01');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.buehne__satz', '1. Juli 2026');
        $this->assertSame(['23 Sehr gut, 3', '0 Sehr gut, 2'], $this->rows());
    }

    public function testValuesOfOtherStationsStayOut(): void
    {
        $this->createStation([[PollutantInterface::POLLUTANT_PM10, '2026-12-31 09:00:00', 99]], 'ZZHIST2');
        $this->createStation([]);

        $this->client->request('GET', self::PATH);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.blatt', 'noch keine Messwerte');
        $this->assertSelectorNotExists('table');
    }

    public function testEmptyPeriodLeadsToTheLastMeasurement(): void
    {
        $this->createStation([[PollutantInterface::POLLUTANT_PM10, '2024-05-04 22:30:00', 12]]);

        $this->client->request('GET', self::PATH);
        $this->assertSelectorTextContains('.blatt', '5. Mai 2024');

        $this->client->clickLink('Diese Messwerte anzeigen');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['0 Gut, 12'], $this->rows());
    }

    public function testValuesFromTheFutureAreNoLastMeasurement(): void
    {
        $this->createStation([
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 18:00:00', 12],
            [PollutantInterface::POLLUTANT_O3, '2026-05-04 10:00:00', 12],
        ]);

        $this->client->request('GET', self::PATH);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.blatt', 'am 4. Mai 2026 gemessen');
    }

    #[DataProvider('oddQueries')]
    public function testOddParametersNeverFail(string $query): void
    {
        $this->createStation([[PollutantInterface::POLLUTANT_PM10, '2026-12-31 09:00:00', 12]]);

        $this->client->request('GET', self::PATH.'?'.$query);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount(1, '.zeitraum');
    }

    /** @return iterable<string, array{string}> */
    public static function oddQueries(): iterable
    {
        yield 'unlesbar' => ['from=abc&until=%00%ff'];
        yield 'Listen' => ['from[]=1&until[a][b]=2'];
        yield 'vertauscht' => ['from=2026-12-31&until=2026-12-01'];
        yield 'riesig' => ['from=0000-01-01&until=9999-12-31'];
        yield 'Jahr 0' => ['until=0000-01-01'];
    }

    public function testUnknownStation(): void
    {
        $this->client->request('GET', '/ZZHIST9/history');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testRepositoryOrderIsFixed(): void
    {
        $station = $this->createStation([
            [PollutantInterface::POLLUTANT_PM25, '2026-12-31 08:00:00', 1],
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 09:00:00', 2],
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 08:30:00', 3],
            [PollutantInterface::POLLUTANT_PM10, '2026-12-31 08:10:00', 3],
            [PollutantInterface::POLLUTANT_NO2, '2026-12-31 08:00:00', 4],
        ]);
        $timezone = new \DateTimeZone('Europe/Berlin');

        $dataList = static::getContainer()->get(DataRepository::class)->findHourlyMaximaForStation($station, [1, 6], new \DateTimeImmutable('2026-12-31 09:00', $timezone), new \DateTimeImmutable('2026-12-31 11:00', $timezone));

        // Bei gleichem Wert der frühere; NO2 war nicht gefragt.
        $this->assertSame([[1, '08:10', 3.0], [1, '09:00', 2.0], [6, '08:00', 1.0]], array_map(static fn (Data $data): array => [$data->getPollutant(), $data->getDateTime()->format('H:i'), $data->getValue()], $dataList));
    }

    /** @param list<array{int, string, int|float}> $values Schadstoff, Zeit in UTC, Wert */
    private function createStation(array $values, string $stationCode = 'ZZHIST1'): Station
    {
        $station = (new Station(53.25, 10.41))->setStationCode($stationCode)->setTitle('Messstation Prüfstand')->setProvider('uba_de');
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement(
            'INSERT INTO station (id, station_code, title, latitude, longitude, coord, provider) VALUES (nextval(\'station_id_seq\'), ?, ?, ?, ?, ST_SetSRID(ST_MakePoint(10.41, 53.25), 4326), ?)',
            [$stationCode, $station->getTitle(), $station->getLatitude(), $station->getLongitude(), $station->getProvider()],
        );
        $id = (int) $connection->fetchOne('SELECT id FROM station WHERE station_code = ?', [$stationCode]);

        foreach ($values as [$pollutant, $dateTime, $value]) {
            $connection->executeStatement('INSERT INTO data (id, station_id, pollutant, date_time, value) VALUES (nextval(\'data_id_seq\'), ?, ?, ?, ?)', [$id, $pollutant, $dateTime, $value]);
        }

        return $this->entityManager->find(Station::class, $id);
    }

    /** @return list<string> Tabellenzeilen als Text */
    private function rows(): array
    {
        return $this->client->getCrawler()->filter('tbody tr')->each(static fn ($row): string => implode(' ', $row->children()->each(static fn ($cell): string => trim(str_replace('kein Wert', '', $cell->text())))));
    }
}
