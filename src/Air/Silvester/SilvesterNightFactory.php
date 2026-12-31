<?php declare(strict_types=1);

namespace App\Air\Silvester;

/** Verdichtet die Einzelwerte aller Stationen zu Kennzahlen je Stunde. */
class SilvesterNightFactory
{
    private const int COMPONENT_PM10 = 1;
    private const int SCOPE_ONE_HOUR = 2;

    /**
     * @param array<array-key, mixed>  $measures     Stations-ID => [Beginn => [component, scope, Wert, Ende, Index]]
     * @param array<array-key, string> $stationNames Stations-ID => Name
     */
    public function create(int $year, array $measures, array $stationNames, ?\DateTimeImmutable $fetchedAt = null): SilvesterNight
    {
        $hours = [];

        foreach (range(SilvesterNight::FIRST_HOUR, SilvesterNight::LAST_HOUR) as $hour) {
            $values = $this->collectValues($measures, $this->startOfHour($year, $hour));

            if ([] === $values) {
                continue;
            }

            $maximum = max($values);

            $hours[] = new SilvesterHour(
                $hour,
                count($values),
                SilvesterStatistics::median(array_values($values)),
                SilvesterStatistics::percentile(array_values($values), 90),
                (float) $maximum,
                $stationNames[array_search($maximum, $values, true)] ?? null,
            );
        }

        return new SilvesterNight($year, $hours, $fetchedAt);
    }

    /** Der Schlüssel der API ist der Beginn der Stunde in deutscher Ortszeit (im Winter immer MEZ). */
    private function startOfHour(int $year, int $hour): string
    {
        return $hour < 0
            ? sprintf('%d-12-31 %02d:00:00', $year, 24 + $hour)
            : sprintf('%d-01-01 %02d:00:00', $year + 1, $hour);
    }

    /**
     * @param array<array-key, mixed> $measures
     *
     * @return array<array-key, int|float> Stations-ID => Wert
     */
    private function collectValues(array $measures, string $start): array
    {
        $values = [];

        foreach ($measures as $stationId => $station) {
            $measure = is_array($station) ? ($station[$start] ?? null) : null;

            if (!is_array($measure)
                || self::COMPONENT_PM10 !== (int) ($measure[0] ?? 0)
                || self::SCOPE_ONE_HOUR !== (int) ($measure[1] ?? 0)
            ) {
                continue;
            }

            $value = $measure[2] ?? null;

            // null heißt „kein Messwert", 0 ist ein gültiger Messwert.
            if ((is_int($value) || is_float($value)) && $value >= 0) {
                $values[$stationId] = $value;
            }
        }

        return $values;
    }
}
