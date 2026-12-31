<?php declare(strict_types=1);

namespace App\Air\DataPersister;

use App\Air\StationCache\StationCacheInterface;
use App\Air\ValueDataConverter\ValueDataConverter;
use Caldera\LuftModel\Model\Value;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Speichert Messwerte und überspringt, was zu Station, Schadstoff und Zeitpunkt schon vorhanden ist.
 *
 * - Der gespeicherte Wert bleibt, auch wenn ein anderer nachkommt; innerhalb eines Aufrufs zählt der erste.
 *   So hängt das Ergebnis nicht davon ab, wie oft oder in welchen Stapeln ein Zeitraum gesendet wird.
 * - Das gilt auch ohne den eindeutigen Index unique_station_pollutant_datetime: Die Abfrage sucht selbst
 *   nach vorhandenen Zeilen, und die Sperre verhindert, dass zwei Importe zugleich dieselbe Zeile anlegen.
 * - Ein Aufruf ist eine Transaktion: Bei einem Datenbankfehler wird nichts gespeichert und der Fehler gemeldet.
 */
class PostgisPersister extends AbstractPersister
{
    /**
     * Zeilen je Anweisung. Sie gehen als ein JSON-Parameter mit, die Grenze von 65535 Parametern spielt keine Rolle.
     * Groß genug für einen üblichen Import, denn ohne passenden Index liest jede Anweisung viele alte Zeilen.
     */
    private const int BLOCK_SIZE = 25000;

    /** Beliebige, aber feste Kennung der Sperre für das Schreiben in die Tabelle data. */
    private const int LOCK_KEY = 5583201;

    // Stationen, Schadstoffe und Zeitspanne stehen zusätzlich dabei, damit jeder vorhandene Index hilft
    // und die alten Zeilen nur einmal je Anweisung gelesen werden.
    // Nur neue Zeilen verbrauchen eine Nummer aus data_id_seq.
    private const string INSERT_SQL = <<<'SQL'
        INSERT INTO data (id, station_id, date_time, value, pollutant, tag)
        SELECT nextval('data_id_seq'), new.station_id, new.date_time, new.value, new.pollutant, new.tag
        FROM json_to_recordset(CAST(:rows AS json))
            AS new (station_id integer, date_time timestamp, value double precision, pollutant smallint, tag text)
        WHERE NOT EXISTS (
            SELECT 1 FROM data AS old
            WHERE old.station_id = new.station_id AND old.pollutant = new.pollutant AND old.date_time = new.date_time
                AND old.station_id = ANY (CAST(:stations AS integer[])) AND old.pollutant = ANY (CAST(:pollutants AS smallint[]))
                AND old.date_time BETWEEN CAST(:oldest AS timestamp) AND CAST(:newest AS timestamp)
        )
        ON CONFLICT DO NOTHING
        SQL;

    public function __construct(
        private readonly ManagerRegistry $managerRegistry,
        StationCacheInterface $stationCache
    )
    {
        parent::__construct($stationCache);
    }

    #[\Override]
    public function persistValues(array $values): PersisterInterface
    {
        /** @var Connection $connection */
        $connection = $this->managerRegistry->getConnection();
        $rows = $this->createRows($connection, $values);

        if ([] === $rows) {
            return $this;
        }

        $connection->transactional(static function (Connection $connection) use ($rows): void {
            $connection->executeStatement('SELECT pg_advisory_xact_lock(:key)', ['key' => self::LOCK_KEY]);
            // PostgreSQL schätzt die JSON-Zeilen auf 100 und liest sonst für jede neue Zeile alle Werte ihrer Station.
            $connection->executeStatement('SET LOCAL enable_nestloop = off');

            foreach (array_chunk($rows, self::BLOCK_SIZE) as $block) {
                $times = array_column($block, 'date_time');

                $connection->executeStatement(self::INSERT_SQL, [
                    'rows' => json_encode($block, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'stations' => self::integerArray(array_column($block, 'station_id')),
                    'pollutants' => self::integerArray(array_column($block, 'pollutant')),
                    'oldest' => min($times),
                    'newest' => max($times),
                ]);
            }
        });

        return $this;
    }

    #[\Override]
    public function getNewValueList(): array
    {
        return [];
    }

    #[\Override]
    public function reset(): PersisterInterface
    {
        return $this;
    }

    /** @param list<int> $numbers */
    private static function integerArray(array $numbers): string
    {
        return sprintf('{%s}', implode(',', array_unique($numbers)));
    }

    /**
     * Eine Zeile je Station, Schadstoff und Zeitpunkt; der erste Wert zählt.
     *
     * @param array<Value> $values
     *
     * @return list<array{station_id: ?int, date_time: string, value: ?float, pollutant: ?int, tag: ?string}>
     */
    private function createRows(Connection $connection, array $values): array
    {
        $rows = [];

        foreach ($values as $value) {
            if (!$this->stationExists($value->getStationCode())) {
                continue;
            }

            $data = ValueDataConverter::convert($value, $this->getStationByCode($value->getStationCode()));

            if (!$data) {
                continue;
            }

            $dateTime = $connection->convertToDatabaseValue($data->getDateTime(), Types::DATETIME_MUTABLE);

            $rows[sprintf('%d|%d|%s', $data->getStationId(), $data->getPollutant(), $dateTime)] ??= [
                'station_id' => $data->getStationId(),
                'date_time' => $dateTime,
                'value' => $data->getValue(),
                'pollutant' => $data->getPollutant(),
                'tag' => $data->getTag(),
            ];
        }

        return array_values($rows);
    }
}
