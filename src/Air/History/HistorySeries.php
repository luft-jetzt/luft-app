<?php declare(strict_types=1);

namespace App\Air\History;

use App\Air\Pollutant\PollutantInterface;

/** Verlauf eines Schadstoffs. */
final readonly class HistorySeries
{
    /** @param non-empty-list<HistoryValue> $values nach Zeit geordnet */
    public function __construct(
        public PollutantInterface $pollutant,
        public array $values,
    ) {
    }

    public function getMaximum(): HistoryValue
    {
        return array_reduce($this->values, static fn (HistoryValue $highest, HistoryValue $value): HistoryValue => $value->value > $highest->value ? $value : $highest, $this->values[0]);
    }

    /**
     * Für das Diagramm: Zeitstempel, Wert und Anzeigestufe.
     *
     * @return list<array{int, float, int}>
     */
    public function getPoints(): array
    {
        return array_map(static fn (HistoryValue $value): array => [$value->hour->getTimestamp(), $value->value, $value->level], $this->values);
    }
}
