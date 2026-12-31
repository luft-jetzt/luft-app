<?php declare(strict_types=1);

namespace App\Air\Silvester;

/** Wählt die Hauptkurve und formuliert die Aussage ausschließlich aus vorhandenen Werten. */
class SilvesterPageFactory
{
    /** Zum Jahreswechsel 2021/22 war der Verkauf von Silvesterfeuerwerk bundesweit verboten. */
    private const int SALES_BAN_YEAR = 2021;

    /** Mehr Linien und Tabellenspalten passen nicht lesbar auf ein schmales Handy. */
    private const int MAXIMUM_COMPARISONS = 5;

    public function __construct(
        private readonly SilvesterNightStorage $storage,
        private readonly SilvesterCalendar $calendar,
        private readonly SilvesterStatement $statement,
    ) {
    }

    public function create(): ?SilvesterPage
    {
        $latestYear = $this->calendar->getLatestYear();

        $nights = array_values(array_filter(
            $this->storage->findAllUntil($latestYear),
            static fn (SilvesterNight $night): bool => [] !== $night->getUsableHours(),
        ));

        $night = array_shift($nights);

        if (null === $night) {
            return null;
        }

        $salesBanNight = array_find($nights, static fn (SilvesterNight $night): bool => self::SALES_BAN_YEAR === $night->year);

        return new SilvesterPage(
            $night,
            $this->selectComparisons($nights, $salesBanNight),
            $this->statement->describe($night),
            $this->createNotice($night, $latestYear),
            $this->countStations($night),
            $salesBanNight,
        );
    }

    /**
     * Die jüngsten Vorjahre; das Jahr mit Verkaufsverbot bleibt immer dabei.
     *
     * @param list<SilvesterNight> $nights neueste zuerst
     *
     * @return list<SilvesterNight>
     */
    private function selectComparisons(array $nights, ?SilvesterNight $salesBanNight): array
    {
        $selected = array_slice($nights, 0, self::MAXIMUM_COMPARISONS);

        if (null !== $salesBanNight && !in_array($salesBanNight, $selected, true)) {
            $selected[self::MAXIMUM_COMPARISONS - 1] = $salesBanNight;
        }

        return array_values($selected);
    }

    private function createNotice(SilvesterNight $night, int $latestYear): ?string
    {
        $isRunning = $this->calendar->isRunning($latestYear);

        if ($night->year < $latestYear) {
            return $isRunning
                ? sprintf('Die Werte zum Jahreswechsel %s folgen, sobald das Umweltbundesamt sie veröffentlicht.', SilvesterNight::labelForYear($latestYear))
                : null;
        }

        if ($night->isComplete()) {
            return null;
        }

        $usableHours = $night->getUsableHours();
        $lastHour = $usableHours[array_key_last($usableHours)];
        $hasGap = count($usableHours) !== $lastHour->hour - SilvesterNight::FIRST_HOUR + 1;

        $available = $hasGap
            ? sprintf('%d von %d Stunden', count($usableHours), count($night->getHours()))
            : sprintf('Werte bis %d Uhr', $lastHour->getEndHour());

        return $isRunning
            ? sprintf('Bisher liegen %s vor. Der Rest folgt, sobald das Umweltbundesamt ihn veröffentlicht.', $available)
            : sprintf('Für diese Nacht liegen nur %s vor.', $available);
    }

    /** Übliche Zahl der Stationen je Stunde, auf Zehner gerundet. */
    private function countStations(SilvesterNight $night): int
    {
        $counts = array_values(array_map(static fn (SilvesterHour $hour): int => $hour->stationCount, $night->getUsableHours()));

        return (int) round((float) SilvesterStatistics::median($counts), -1);
    }
}
