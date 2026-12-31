<?php declare(strict_types=1);

namespace App\Air\Map;

use App\Air\Pollutant\AbstractPollutant;
use App\Air\Pollutant\PollutantInterface;
use App\Air\Pollutant\UVIndexMax;
use App\Air\Verdict\AirVerdictFactory;
use App\Air\Verdict\Measurement;
use App\Entity\Data;
use App\Entity\Station;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Baut aus den Rohzeilen der Materialized View current_data
 * ({@see \App\Repository\DataRepository::findCurrentDataForMap()}) die GeoJSON-FeatureCollection
 * für die Deutschland-Übersichtskarte. Pro Station entsteht ein Feature. Stufe und bestimmender
 * Schadstoff kommen aus dem Urteil der Stationsseite ({@see AirVerdictFactory::createForStation()}).
 */
class MapStationFactory
{
    /**
     * Auf der Karte verfügbare Schadstoffe: Identifier → Pollutant-IDs in der Datenbank.
     * UVIndexMax teilt sich die Auswahl mit UVIndex.
     * CO2 (Langzeitmessung, in der MV bis zu 14 Tage alt) bleibt bewusst außen vor.
     */
    public const array POLLUTANT_IDS = [
        'pm10' => [PollutantInterface::POLLUTANT_PM10],
        'pm25' => [PollutantInterface::POLLUTANT_PM25],
        'no2' => [PollutantInterface::POLLUTANT_NO2],
        'o3' => [PollutantInterface::POLLUTANT_O3],
        'so2' => [PollutantInterface::POLLUTANT_SO2],
        'co' => [PollutantInterface::POLLUTANT_CO],
        'uvindex' => [PollutantInterface::POLLUTANT_UVINDEX, PollutantInterface::POLLUTANT_UVINDEXMAX],
        'temperature' => [PollutantInterface::POLLUTANT_TEMPERATURE],
    ];

    public function __construct(
        protected readonly AirVerdictFactory $airVerdictFactory,
        protected readonly UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function createFeatureCollection(array $rowList): array
    {
        $featureList = [];

        foreach ($this->groupRowsByStation($rowList) as $stationRowList) {
            $feature = $this->createFeature($stationRowList);

            if ($feature) {
                $featureList[] = $feature;
            }
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $featureList,
        ];
    }

    protected function groupRowsByStation(array $rowList): array
    {
        $stationRowList = [];

        foreach ($rowList as $row) {
            $stationRowList[$row['stationCode']][] = $row;
        }

        return $stationRowList;
    }

    protected function createFeature(array $stationRowList): ?array
    {
        $measurement = $this->findDecisiveMeasurement($stationRowList);

        if (!$measurement) {
            return null;
        }

        $pollutant = $measurement->pollutant;
        $stationRow = $stationRowList[0];
        $stationCode = $stationRow['stationCode'];

        return [
            'type' => 'Feature',
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [
                    round((float) $stationRow['longitude'], 5),
                    round((float) $stationRow['latitude'], 5),
                ],
            ],
            'properties' => [
                'c' => $stationCode,
                'n' => $stationRow['title'] ?: $stationCode,
                'u' => $this->generateStationUrl($stationCode),
                'l' => $this->airVerdictFactory->levelOnItsOwn($measurement),
                'v' => $this->roundValue($measurement->value, $pollutant),
                'un' => $pollutant->getUnitPlain(),
                'p' => $this->resolvePollutantName($pollutant),
                't' => $measurement->measuredAt->getTimestamp(),
                'pr' => $this->resolveProvider($stationCode, $stationRow['provider']),
            ],
        ];
    }

    /** Der Wert, der das Urteil der Station bestimmt; bei gleicher Stufe der auf ihrer Seite zuerst genannte. */
    protected function findDecisiveMeasurement(array $stationRowList): ?Measurement
    {
        $station = (new Station((float) $stationRowList[0]['latitude'], (float) $stationRowList[0]['longitude']))
            ->setStationCode($stationRowList[0]['stationCode']);
        $pollutantIdList = array_merge(...array_values(self::POLLUTANT_IDS));
        $dataList = [];

        foreach ($stationRowList as $row) {
            if (in_array((int) $row['pollutant'], $pollutantIdList, true)) {
                $dataList[] = (new Data())
                    ->setStation($station)
                    ->setPollutant((int) $row['pollutant'])
                    ->setValue((float) $row['value'])
                    ->setDateTime($row['dateTime']);
            }
        }

        $measurementList = $this->airVerdictFactory->createForStation($station, $dataList)->measurements;
        usort($measurementList, static fn (Measurement $a, Measurement $b): int => $b->severity <=> $a->severity);

        return $measurementList[0] ?? null;
    }

    protected function resolvePollutantName(PollutantInterface $pollutant): string
    {
        return match (true) {
            $pollutant instanceof UVIndexMax => 'UVIndex',
            $pollutant instanceof AbstractPollutant => $pollutant->getShortName(),
            default => $pollutant->getIdentifier(),
        };
    }

    protected function roundValue(float $value, PollutantInterface $pollutant): float|int
    {
        $decimals = $pollutant instanceof AbstractPollutant ? $pollutant->getDecimals() : 0;

        if (0 === $decimals) {
            return (int) round($value);
        }

        return round($value, $decimals);
    }

    protected function generateStationUrl(string $stationCode): string
    {
        try {
            return $this->urlGenerator->generate('station', ['stationCode' => $stationCode]);
        } catch (RoutingExceptionInterface) {
            // Stationscodes, die nicht auf das Routen-Requirement passen, verlinken direkt
            return sprintf('/%s', rawurlencode($stationCode));
        }
    }

    protected function resolveProvider(string $stationCode, ?string $provider): ?string
    {
        // BfS-Stationen (UV-Index) haben keinen provider-Wert, sind aber am Präfix erkennbar
        // (Präfix-Liste identisch zum officialOnly-Filter in DataRepository::findCurrentDataForMap)
        if (!$provider && preg_match('/^(BFS|UBA|GAAHI|DWD|TROPOS|IFA|BAUA)/', $stationCode)) {
            return 'bfs';
        }

        return $provider;
    }
}
