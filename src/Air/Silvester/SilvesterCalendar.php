<?php declare(strict_types=1);

namespace App\Air\Silvester;

use Psr\Clock\ClockInterface;

/** Bestimmt aus der Uhrzeit in Deutschland, um welchen Jahreswechsel es gerade geht. */
class SilvesterCalendar
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /** Jahr des jüngsten 31. Dezember; am 31. Dezember selbst schon das laufende Jahr. */
    public function getLatestYear(): int
    {
        $now = $this->now();
        $year = (int) $now->format('Y');

        return '12-31' === $now->format('m-d') ? $year : $year - 1;
    }

    /**
     * Das UBA liefert teils mit Tagen Verzug. Bis Ende Januar werden fehlende Werte
     * noch erwartet, danach nicht mehr.
     */
    public function isRunning(int $year): bool
    {
        $now = $this->now();

        return $year === $this->getLatestYear() && ('12-31' === $now->format('m-d') || '01' === $now->format('m'));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Berlin'));
    }
}
