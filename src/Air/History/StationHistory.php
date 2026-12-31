<?php declare(strict_types=1);

namespace App\Air\History;

/** Frühere Messwerte einer Station in einem Zeitraum. */
final readonly class StationHistory
{
    /**
     * @param list<HistorySeries>             $series je Schadstoff
     * @param array<string, list<HistoryRow>> $days   je Kalendertag, jüngste zuerst
     */
    public function __construct(
        public HistoryPeriod $period,
        public array $series,
        public array $days,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->series;
    }

    public function isRated(): bool
    {
        return array_any($this->series, static fn (HistorySeries $series): bool => $series->values[0]->level > 0);
    }
}
