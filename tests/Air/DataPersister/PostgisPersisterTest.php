<?php declare(strict_types=1);

namespace App\Tests\Air\DataPersister;

use App\Air\DataPersister\PostgisPersister;
use App\Air\StationCache\StationCacheInterface;
use App\DBAL\Types\UTCDateTimeType;
use App\Entity\Station;
use Caldera\LuftModel\Model\Value;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Läuft gegen echtes PostgreSQL (ohne PostGIS), sonst wird übersprungen:
 * TEST_POSTGRES_URL=pdo-pgsql://docker@127.0.0.1:25432/gis vendor/bin/phpunit tests/Air/DataPersister
 * Alles liegt in temporären Tabellen, vorhandene Daten bleiben unberührt.
 */
class PostgisPersisterTest extends TestCase
{
    private const string TIME = '2026-12-31 12:00:00';

    private Connection $connection;
    private string $dateTimeType;

    protected function setUp(): void
    {
        $url = getenv('TEST_POSTGRES_URL');

        if (!$url) {
            $this->markTestSkipped('TEST_POSTGRES_URL ist nicht gesetzt.');
        }

        // Wie in config/packages/doctrine.yaml
        $this->dateTimeType = Type::getType(Types::DATETIME_MUTABLE)::class;
        Type::overrideType(Types::DATETIME_MUTABLE, UTCDateTimeType::class);

        $this->connection = DriverManager::getConnection((new DsnParser())->parse($url));
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
            Type::overrideType(Types::DATETIME_MUTABLE, $this->dateTimeType);
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function uniqueIndex(): iterable
    {
        yield 'mit eindeutigem Index' => [true];
        yield 'ohne eindeutigen Index' => [false];
    }

    #[DataProvider('uniqueIndex')]
    public function testExistingValuesAreSkippedAndNewOnesStored(bool $uniqueIndex): void
    {
        $persister = $this->createPersister($uniqueIndex);

        $persister->persistValues([$this->createValue('DENI001', 'pm10', 10)]);
        $persister->persistValues([
            $this->createValue('DENI001', 'pm10', 99),
            $this->createValue('DENI001', 'pm10', 11, '+1 hour'),
            $this->createValue('DENI001', 'o3', 12),
            $this->createValue('DENI002', 'pm10', 13),
        ]);

        $this->assertSame([[1, 1, 10.0], [1, 1, 11.0], [1, 2, 12.0], [2, 1, 13.0]], $this->rows(), 'Der gespeicherte Wert bleibt');
    }

    #[DataProvider('uniqueIndex')]
    public function testFirstOfSeveralEqualKeysInOneCallCounts(bool $uniqueIndex): void
    {
        $value = $this->createValue('DENI001', 'uv_index_max', 1);
        $sameMoment = $this->createValue('DENI001', 'uvindexmax', 2);
        $sameMoment->setDateTime(new \DateTime('2026-12-31 13:00:00', new \DateTimeZone('Europe/Berlin')));

        $this->createPersister($uniqueIndex)->persistValues([$value, $sameMoment]);

        $this->assertSame([[1, 11, 1.0]], $this->rows());
        $this->assertSame(self::TIME, $this->connection->fetchOne('SELECT date_time FROM data'), 'Gespeichert wird in UTC');
    }

    #[DataProvider('uniqueIndex')]
    public function testOverlappingPeriodsOfManyValues(bool $uniqueIndex): void
    {
        $persister = $this->createPersister($uniqueIndex);
        $period = fn (int $from, int $to): array => array_map(fn (int $hour): Value => $this->createValue('DENI001', 'pm10', $hour / 10, sprintf('+%d hours', $hour)), range($from, $to));

        $persister->persistValues($period(1, 26000));
        $persister->persistValues($period(1001, 27000));

        $this->assertSame(27000, $this->connection->fetchOne('SELECT count(*) FROM data'));
        $this->assertSame(27000, $this->connection->fetchOne('SELECT count(DISTINCT date_time) FROM data'));
        $this->assertSame(27000, $this->connection->fetchOne('SELECT last_value FROM data_id_seq'), 'Übersprungene Werte verbrauchen keine Nummer');
    }

    public function testRowsAlreadyStoredTwiceStayAsTheyAre(): void
    {
        $persister = $this->createPersister(false);
        $this->connection->executeStatement("INSERT INTO data VALUES (-1, 1, '2026-12-31 12:00:00', 5, 1), (-2, 1, '2026-12-31 12:00:00', 6, 1)");

        $persister->persistValues([$this->createValue('DENI001', 'pm10', 7), $this->createValue('DENI001', 'pm10', 8, '+1 hour')]);

        $this->assertSame([[1, 1, 5.0], [1, 1, 6.0], [1, 1, 8.0]], $this->rows());
    }

    public function testUnknownStationsAndPollutantsAreIgnored(): void
    {
        $persister = $this->createPersister(true);
        $persister->persistValues([]);
        $persister->persistValues([$this->createValue('GIBTSNICHT', 'pm10', 1), $this->createValue('DENI001', 'plutonium', 2)]);

        $this->assertSame([], $this->rows());
    }

    public function testTagAndValueAreStoredUnchanged(): void
    {
        $tag = "ä\"'\\{}, :rows ?";
        $this->createPersister(true)->persistValues([$this->createValue('DENI001', 'pm10', 0.1 + 0.2)->setTag($tag), $this->createValue('DENI001', 'o3', -1)]);

        $this->assertSame([[0.1 + 0.2, $tag], [-1.0, null]], $this->connection->fetchAllNumeric('SELECT value, tag FROM data ORDER BY id'));
    }

    #[DataProvider('uniqueIndex')]
    public function testOtherDatabaseErrorsAreReportedAndNothingIsStored(bool $uniqueIndex): void
    {
        $persister = $this->createPersister($uniqueIndex);

        // Der fehlerhafte Wert liegt im zweiten Block, auch der erste darf nicht stehen bleiben.
        $values = array_map(fn (int $hour): Value => $this->createValue('DENI001', 'pm10', 1, sprintf('+%d hours', $hour)), range(1, 26000));
        $values[] = $this->createValue('DENI001', 'o3', 1)->setTag(str_repeat('x', 33));

        try {
            $persister->persistValues($values);
            $this->fail('Der Datenbankfehler wurde verschluckt.');
        } catch (DbalException) {
            $this->assertSame([], $this->rows());
        }

        $persister->persistValues([$this->createValue('DENI001', 'pm10', 1)]);
        $this->assertCount(1, $this->rows(), 'Danach lässt sich weiter speichern');
    }

    private function createPersister(bool $uniqueIndex): PostgisPersister
    {
        $this->connection->executeStatement('CREATE TEMPORARY SEQUENCE data_id_seq');
        $this->connection->executeStatement('CREATE TEMPORARY TABLE data (id integer PRIMARY KEY, station_id integer, date_time timestamp(0) NOT NULL, value double precision NOT NULL, pollutant smallint NOT NULL, tag varchar(32))');

        if ($uniqueIndex) {
            $this->connection->executeStatement('CREATE UNIQUE INDEX unique_station_pollutant_datetime ON data (station_id, pollutant, date_time)');
        }

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getConnection')->willReturn($this->connection);

        $stations = ['DENI001' => (new Station(53, 10))->setId(1), 'DENI002' => (new Station(53, 10))->setId(2)];
        $stationCache = $this->createStub(StationCacheInterface::class);
        $stationCache->method('stationExists')->willReturnCallback(static fn (string $code): bool => isset($stations[$code]));
        $stationCache->method('getStationReferenceByCode')->willReturnCallback(static fn (string $code): ?Station => $stations[$code] ?? null);

        return new PostgisPersister($registry, $stationCache);
    }

    private function createValue(string $stationCode, string $pollutant, float $value, string $shift = '+0 hours'): Value
    {
        return (new Value())
            ->setStationCode($stationCode)
            ->setPollutant($pollutant)
            ->setValue($value)
            ->setDateTime(new \DateTime(self::TIME.' UTC '.$shift));
    }

    /** @return list<array{int, int, float}> Station, Schadstoff, Wert */
    private function rows(): array
    {
        return $this->connection->fetchAllNumeric('SELECT station_id, pollutant, value FROM data ORDER BY station_id, pollutant, date_time, value');
    }
}
