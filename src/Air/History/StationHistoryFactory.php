<?php declare(strict_types=1);

namespace App\Air\History;

use App\Air\AirQuality\Calculator\AirQualityCalculatorInterface;
use App\Air\PollutantList\PollutantListInterface;
use App\Air\Verdict\DisplayLevel;
use App\Entity\Station;
use App\Repository\DataRepository;
use App\Twig\Extension\AtmosphaereTwigExtension;

/** Ordnet die Stundenwerte einer Station nach Schadstoff (Diagramme) und nach Tag und Stunde (Tabelle). */
class StationHistoryFactory
{
    private const array ORDER = ['pm10', 'pm25', 'o3', 'no2', 'so2', 'co', 'uvindex', 'uvindex_max', 'temperature', 'co2'];

    public function __construct(
        private readonly DataRepository $dataRepository,
        private readonly PollutantListInterface $pollutantList,
        private readonly AirQualityCalculatorInterface $airQualityCalculator,
        private readonly AtmosphaereTwigExtension $atmosphaereTwigExtension,
    ) {
    }

    public function create(Station $station, HistoryPeriod $period): StationHistory
    {
        $pollutants = $this->pollutantList->getPollutantListWithIds();
        $pollutionLevels = $this->airQualityCalculator->getPollutionLevels();
        $valuesByPollutant = [];
        $valuesByHour = [];

        foreach ($this->dataRepository->findHourlyMaximaForStation($station, array_keys($pollutants), $period->from, $period->until) as $data) {
            $identifier = $pollutants[$data->getPollutant()]->getIdentifier();
            // Berlin liegt immer volle Stunden neben UTC, der Stundenanfang ist also in beiden Zeiten derselbe.
            $timestamp = intdiv($data->getDateTime()->getTimestamp(), 3600) * 3600;
            $value = new HistoryValue(
                $period->from->setTimestamp($timestamp),
                $data->getValue(),
                $this->atmosphaereTwigExtension->skyLevel(DisplayLevel::calculate($pollutionLevels[$identifier], $data)),
            );

            $valuesByPollutant[$identifier][] = $value;
            $valuesByHour[$timestamp][$identifier] = $value;
        }

        $series = [];

        foreach (self::ORDER as $identifier) {
            foreach ($pollutants as $pollutant) {
                if ($pollutant->getIdentifier() === $identifier && isset($valuesByPollutant[$identifier])) {
                    $series[] = new HistorySeries($pollutant, $valuesByPollutant[$identifier]);
                }
            }
        }

        krsort($valuesByHour);
        $days = [];

        foreach ($valuesByHour as $timestamp => $values) {
            $hour = $period->from->setTimestamp($timestamp);
            $days[$hour->format('Y-m-d')][] = new HistoryRow($hour, $values);
        }

        return new StationHistory($period, $series, $days);
    }
}
