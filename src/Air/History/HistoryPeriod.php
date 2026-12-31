<?php declare(strict_types=1);

namespace App\Air\History;

/**
 * Zeitraum der Seite „Frühere Messwerte", immer gültig und höchstens MAX_DAYS Tage lang.
 *
 * Die Parameter sind Kalendertage in deutscher Zeit (JJJJ-MM-TT), beide eingeschlossen. Was sich nicht
 * lesen lässt, gilt als nicht angegeben; vertauschte Tage werden getauscht, Tage in der Zukunft enden heute.
 */
final readonly class HistoryPeriod
{
    public const int MAX_DAYS = 31;
    public const int DEFAULT_DAYS = 3;

    private const string TIMEZONE = 'Europe/Berlin';

    /** Ältere Messwerte gibt es nicht. */
    private const string EARLIEST = '1950-01-01';

    /**
     * @param \DateTimeImmutable $until     gehört nicht mehr zum Zeitraum
     * @param bool               $shortened der gewünschte Zeitraum war länger als MAX_DAYS
     */
    private function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public bool $shortened = false,
    ) {
    }

    public static function fromQuery(mixed $from, mixed $until, \DateTimeImmutable $now): self
    {
        $now = $now->setTimezone(new \DateTimeZone(self::TIMEZONE));
        $today = $now->setTime(0, 0);
        // Über den Zeitstempel, damit die doppelte Stunde im Herbst richtig zählt.
        $currentHour = $now->setTimestamp(intdiv($now->getTimestamp(), 3600) * 3600);
        $end = $currentHour->setTimestamp($currentHour->getTimestamp() + 3600);

        $firstDay = self::parseDay($from, $today);
        $lastDay = self::parseDay($until, $today);

        if (null === $firstDay && null === $lastDay) {
            return new self($currentHour->modify(sprintf('-%d days', self::DEFAULT_DAYS)), $end);
        }

        if (null === $firstDay) {
            $firstDay = $lastDay->modify(sprintf('-%d days', self::DEFAULT_DAYS - 1));
        } elseif (null === $lastDay) {
            // Nur der Anfang ist angegeben: Er bleibt, das Ende rückt heran.
            $longest = $firstDay->modify(sprintf('+%d days', self::MAX_DAYS - 1));
            $lastDay = min($today, $longest);

            return new self($firstDay, min($end, $lastDay->modify('+1 day')), $longest < $today);
        }

        if ($firstDay > $lastDay) {
            [$firstDay, $lastDay] = [$lastDay, $firstDay];
        }

        $earliestDay = $lastDay->modify(sprintf('-%d days', self::MAX_DAYS - 1));

        return new self(max($firstDay, $earliestDay), min($end, $lastDay->modify('+1 day')), $firstDay < $earliestDay);
    }

    /** Letzter Tag, der noch zum Zeitraum gehört. */
    public function getLastDay(): \DateTimeImmutable
    {
        return $this->until->modify('-1 second')->setTime(0, 0);
    }

    /**
     * Jeder Tagesbeginn innerhalb des Zeitraums.
     *
     * @return list<\DateTimeImmutable>
     */
    public function getMidnights(): array
    {
        $midnights = [];

        for ($day = $this->from->setTime(0, 0); $day < $this->until; $day = $day->modify('+1 day')) {
            if ($day >= $this->from) {
                $midnights[] = $day;
            }
        }

        return $midnights;
    }

    private static function parseDay(mixed $value, \DateTimeImmutable $today): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $match) || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }

        return max(new \DateTimeImmutable(self::EARLIEST, $today->getTimezone()), min($today, new \DateTimeImmutable($value, $today->getTimezone())));
    }
}
