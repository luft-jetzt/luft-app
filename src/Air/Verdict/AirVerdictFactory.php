<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Air\AirQuality\Calculator\AirQualityCalculatorInterface;
use App\Air\AirQuality\LevelCalculator\LevelCalculator;
use App\Air\Pollutant\PollutantInterface;
use App\Air\ViewModel\PollutantViewModel;
use App\Air\ViewModelFactory\PollutantViewModelFactoryInterface;
use App\Entity\Data;
use App\Entity\Station;
use App\Geo\Coordinate\CoordinateInterface;
use App\Twig\Extension\AtmosphaereTwigExtension;
use Psr\Clock\ClockInterface;

/**
 * Bildet das Urteil für die HTML-Seiten und die Übersichtskarte. Die übrige API nutzt weiter die
 * unveränderte Schadstoffliste der {@see \App\Air\PollutionDataFactory\PollutionDataFactory}.
 *
 * Regeln:
 * - CO2 zählt nie: Es ist eine Langzeitmessung vom Mauna Loa und sagt nichts über die Luft vor Ort.
 * - UV-Index und Temperatur zählen nie: Sie werden als Messwert gezeigt, sagen aber nichts über Schadstoffe in der Luft.
 * - Um eine Koordinate zählt nur, was höchstens RADIUS_KM entfernt gemessen wurde.
 * - Je Schadstoff zählt ein Wert, der der nächsten Station. Liegen eine amtliche Station und ein
 *   Bürgersensor beide unter OFFICIAL_PREFERENCE_KM, gewinnt die amtliche.
 * - Über dem obersten Grenzwert gilt die sechste Stufe {@see HighestLimit}.
 * - Werte, die älter als OUTDATED_AFTER_SECONDS sind, werden gezeigt, aber nicht bewertet.
 */
class AirVerdictFactory
{
    public const float RADIUS_KM = 25.0;
    public const float OFFICIAL_PREFERENCE_KM = 5.0;

    /** Noch weiter entfernte Werte sagen auch als Zusatz nichts mehr aus. */
    public const float FARTHER_LIMIT_KM = 100.0;

    public const int OUTDATED_AFTER_SECONDS = 86400;

    private const string CO2 = 'co2';

    /** Werte ohne Stufe: Sie stehen in der Liste, zählen aber nicht zum Urteil. */
    public const array UNRATED_POLLUTANT_IDS = [
        PollutantInterface::POLLUTANT_CO2,
        PollutantInterface::POLLUTANT_UVINDEX,
        PollutantInterface::POLLUTANT_UVINDEXMAX,
        PollutantInterface::POLLUTANT_TEMPERATURE,
    ];

    /** Der aktuelle UV-Index und sein Tageshöchstwert teilen sich eine Zeile. */
    private const array SHARED_ROW = ['uvindex_max' => 'uvindex'];

    private const array ORDER = ['pm10', 'pm25', 'o3', 'no2', 'so2', 'co', 'uvindex', 'temperature', self::CO2];

    public function __construct(
        private readonly PollutantViewModelFactoryInterface $pollutantViewModelFactory,
        private readonly AirQualityCalculatorInterface $airQualityCalculator,
        private readonly AtmosphaereTwigExtension $atmosphaereTwigExtension,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Urteil für eine Koordinate (Ergebnisseite, Stadt ohne zugeordnete Stationen).
     *
     * @param list<Data> $dataList
     */
    public function createForCoord(CoordinateInterface $coord, array $dataList): AirVerdict
    {
        $measurements = $this->withoutCo2($this->createMeasurements($coord, $dataList));
        usort($measurements, static fn (Measurement $a, Measurement $b): int => $a->distance <=> $b->distance);

        $near = array_values(array_filter($measurements, static fn (Measurement $m): bool => $m->distance <= self::RADIUS_KM));
        $far = array_values(array_filter($measurements, static fn (Measurement $m): bool => $m->distance > self::RADIUS_KM && $m->distance <= self::FARTHER_LIMIT_KM));

        $nearRows = $this->selectPerPollutant($near, $this->nearest(...));
        $farRows = array_diff_key($this->selectPerPollutant($far, $this->nearest(...)), $nearRows);

        return new AirVerdict(
            $this->maxLevel($nearRows),
            array_values($nearRows),
            $this->createStationLevels($near),
            array_values($farRows),
            array_values(array_filter($measurements, static fn (Measurement $m): bool => $m->isRated()))[0] ?? null,
        );
    }

    /**
     * Urteil für eine einzelne Station.
     *
     * @param list<Data> $dataList
     */
    public function createForStation(Station $station, array $dataList): AirVerdict
    {
        $measurements = $this->createMeasurements($station, $dataList);
        $rows = $this->selectPerPollutant($measurements, $this->newest(...));

        return new AirVerdict($this->maxLevel($rows), array_values($rows), $this->createStationLevels($measurements));
    }

    /**
     * Urteil für eine Stadt mit fest zugeordneten Stationen. Ohne Bezugspunkt gibt es keine
     * Entfernung; je Schadstoff zählt der höchste amtliche Wert, ersatzweise der höchste Bürgersensor.
     *
     * @param list<list<Data>> $dataLists je Station
     */
    public function createForStations(array $dataLists): AirVerdict
    {
        $measurements = [];

        foreach ($dataLists as $dataList) {
            if ([] === $dataList) {
                continue;
            }

            foreach ($this->withoutCo2($this->createMeasurements($dataList[0]->getStation(), $dataList)) as $m) {
                $measurements[] = new Measurement($m->pollutant, $m->station, $m->value, $m->measuredAt, null, $m->level, $m->severity, $m->outdated);
            }
        }

        $rows = $this->selectPerPollutant($measurements, $this->worst(...));
        $stations = $this->createStationLevels($measurements);
        usort($stations, static fn (StationLevel $a, StationLevel $b): int => [StationLabel::isCitizenSensor($a->station), StationLabel::name($a->station)] <=> [StationLabel::isCitizenSensor($b->station), StationLabel::name($b->station)]);

        return new AirVerdict($this->maxLevel($rows), array_values($rows), $stations);
    }

    /**
     * Anzeigestufe eines einzeln betrachteten Werts: UV-Index und Temperatur zählen nicht zum Urteil,
     * haben auf der Karte aber ihre eigene Skala. Bei Schadstoffen dieselbe wie {@see Measurement::$level}.
     */
    public function levelOnItsOwn(Measurement $measurement): int
    {
        return $measurement->outdated ? 0 : $this->atmosphaereTwigExtension->skyLevel($this->calculateLevel($measurement->pollutant, $measurement->value));
    }

    /**
     * @param list<Data> $dataList
     *
     * @return list<Measurement>
     */
    private function createMeasurements(CoordinateInterface $coord, array $dataList): array
    {
        $viewModels = [];

        foreach ($dataList as $data) {
            $viewModels[$data->getPollutant()][] = new PollutantViewModel($data);
        }

        $viewModels = $this->pollutantViewModelFactory->setCoord($coord)->setPollutantList($viewModels)->decorate()->getPollutantList();
        $outdatedBefore = $this->clock->now()->getTimestamp() - self::OUTDATED_AFTER_SECONDS;
        $measurements = [];

        /** @var PollutantViewModel $viewModel */
        foreach (array_merge([], ...array_values($viewModels)) as $viewModel) {
            $data = $viewModel->getData();
            $identifier = $viewModel->getPollutant()->getIdentifier();
            $outdated = self::CO2 !== $identifier && $data->getDateTime()->getTimestamp() < $outdatedBefore;
            $level = $outdated || in_array($data->getPollutant(), self::UNRATED_POLLUTANT_IDS, true) ? 0 : $this->calculateLevel($viewModel->getPollutant(), $data->getValue());

            $measurements[] = new Measurement(
                $viewModel->getPollutant(),
                $viewModel->getStation(),
                $data->getValue(),
                $data->getDateTime(),
                $viewModel->getDistance(),
                $this->atmosphaereTwigExtension->skyLevel($level),
                $level,
                $outdated,
            );
        }

        return $measurements;
    }

    /** Feine Stufe 1–6. */
    private function calculateLevel(PollutantInterface $pollutant, float $value): int
    {
        $pollutionLevel = $this->airQualityCalculator->getPollutionLevels()[$pollutant->getIdentifier()];

        return HighestLimit::isExceeded($pollutionLevel, $value) ? HighestLimit::LEVEL : LevelCalculator::calculate($pollutionLevel, (new Data())->setValue($value));
    }

    /**
     * @param list<Measurement>                               $measurements
     * @param callable(non-empty-list<Measurement>): Measurement $select
     *
     * @return array<string, Measurement>
     */
    private function selectPerPollutant(array $measurements, callable $select): array
    {
        $groups = [];

        foreach ($measurements as $measurement) {
            $identifier = $measurement->pollutant->getIdentifier();
            $groups[self::SHARED_ROW[$identifier] ?? $identifier][] = $measurement;
        }

        $rows = array_map($this->preferCurrentUvIndex(...), $groups);
        $rows = array_map($select, $rows);
        $order = array_flip(self::ORDER);
        uksort($rows, static fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return $rows;
    }

    /**
     * @param non-empty-list<Measurement> $group
     *
     * @return non-empty-list<Measurement>
     */
    private function preferCurrentUvIndex(array $group): array
    {
        $current = array_values(array_filter($group, static fn (Measurement $m): bool => !isset(self::SHARED_ROW[$m->pollutant->getIdentifier()])));

        return $current ?: $group;
    }

    /** @param non-empty-list<Measurement> $group nach Entfernung sortiert */
    private function nearest(array $group): Measurement
    {
        $nearest = $group[0];

        if ($nearest->isCitizenSensor() && $nearest->distance < self::OFFICIAL_PREFERENCE_KM) {
            foreach ($group as $candidate) {
                if (!$candidate->isCitizenSensor() && $candidate->distance < self::OFFICIAL_PREFERENCE_KM) {
                    return $candidate;
                }
            }
        }

        return $nearest;
    }

    /** @param non-empty-list<Measurement> $group */
    private function newest(array $group): Measurement
    {
        usort($group, static fn (Measurement $a, Measurement $b): int => $b->measuredAt <=> $a->measuredAt);

        return $group[0];
    }

    /** @param non-empty-list<Measurement> $group */
    private function worst(array $group): Measurement
    {
        $rank = static fn (Measurement $m): array => [$m->isRated(), !$m->isCitizenSensor(), $m->severity, $m->value];
        usort($group, static fn (Measurement $a, Measurement $b): int => $rank($b) <=> $rank($a));

        return $group[0];
    }

    /**
     * Stufe je Station aus denselben Zeilen wie auf ihrer eigenen Seite {@see self::createForStation()}.
     *
     * @param list<Measurement> $measurements
     *
     * @return list<StationLevel>
     */
    private function createStationLevels(array $measurements): array
    {
        $groups = [];

        foreach ($measurements as $measurement) {
            $groups[$measurement->station->getStationCode()][] = $measurement;
        }

        return array_values(array_map(fn (array $group): StationLevel => new StationLevel(
            $group[0]->station,
            $this->maxLevel($this->selectPerPollutant($group, $this->newest(...))),
            $group[0]->distance,
            $this->newest($group)->measuredAt,
        ), $groups));
    }

    /** @param array<Measurement> $measurements */
    private function maxLevel(array $measurements): int
    {
        return max([0, ...array_values(array_map(static fn (Measurement $measurement): int => $measurement->level, $measurements))]);
    }

    /**
     * @param list<Measurement> $measurements
     *
     * @return list<Measurement>
     */
    private function withoutCo2(array $measurements): array
    {
        return array_values(array_filter($measurements, static fn (Measurement $m): bool => self::CO2 !== $m->pollutant->getIdentifier()));
    }
}
