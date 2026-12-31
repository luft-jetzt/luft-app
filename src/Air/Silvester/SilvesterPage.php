<?php declare(strict_types=1);

namespace App\Air\Silvester;

/** Alles, was die Seite /silvester zeigt. */
final readonly class SilvesterPage
{
    /**
     * @param list<SilvesterNight> $comparisonNights neueste zuerst
     */
    public function __construct(
        public SilvesterNight $night,
        public array $comparisonNights,
        public string $statement,
        public ?string $notice,
        public int $stationCount,
        public ?SilvesterNight $salesBanNight,
    ) {
    }

    /** @return array<string, mixed> Daten für das Diagramm-Modul */
    public function getChartData(): array
    {
        return [
            'hours' => array_values(array_map(static fn (SilvesterHour $hour): string => $hour->getLabel(), $this->night->getHours())),
            'main' => $this->createSeries($this->night),
            'comparisons' => array_map($this->createSeries(...), $this->comparisonNights),
        ];
    }

    /** @return array{label: string, note: ?string, values: list<?int>} */
    private function createSeries(SilvesterNight $night): array
    {
        return [
            'label' => $night->getLabel(),
            'note' => $night->year === $this->salesBanNight?->year ? 'Verkaufsverbot' : null,
            'values' => array_values(array_map(
                static fn (SilvesterHour $hour): ?int => $hour->isUsable() ? (int) round((float) $hour->median) : null,
                $night->getHours(),
            )),
        ];
    }
}
