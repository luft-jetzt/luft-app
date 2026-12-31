<?php declare(strict_types=1);

namespace App\Air\Silvester;

/**
 * Kennzahlen einer vollen Stunde. $hour zählt ab Mitternacht: 0 = 0 bis 1 Uhr am 1. Januar,
 * -1 = 23 bis 24 Uhr am 31. Dezember.
 */
final readonly class SilvesterHour
{
    /** Darunter ist der Median nicht repräsentativ für Deutschland und wird nicht gezeigt. */
    public const int MINIMUM_STATION_COUNT = 200;

    /** So viel weniger Einzelwerte darf ein neuer Abruf haben (das UBA zieht Fehlmessungen zurück). */
    private const float TOLERATED_LOSS = 0.05;

    /** Höchste je gespeicherte Zahl an Stationen: Kleine Verluste summieren sich so nicht über viele Abrufe. */
    public int $peakStationCount;

    public function __construct(
        public int $hour,
        public int $stationCount = 0,
        public ?float $median = null,
        public ?float $percentile90 = null,
        public ?float $maximum = null,
        public ?string $maximumStation = null,
        ?int $peakStationCount = null,
    ) {
        $this->peakStationCount = max($stationCount, $peakStationCount ?? 0);
    }

    public function isUsable(): bool
    {
        return null !== $this->median && $this->stationCount >= self::MINIMUM_STATION_COUNT;
    }

    /** Ersetzt der neuere Abruf diese Stunde, oder wäre er schlechter? */
    public function accepts(self $newer): bool
    {
        return $newer->stationCount > 0
            && ($newer->isUsable() || !$this->isUsable())
            && $newer->stationCount >= $this->peakStationCount * (1 - self::TOLERATED_LOSS);
    }

    public function updateWith(self $newer): self
    {
        if (!$this->accepts($newer)) {
            return $this;
        }

        return new self(
            $newer->hour,
            $newer->stationCount,
            $newer->median,
            $newer->percentile90,
            $newer->maximum,
            // Fehlt nur der Name zum selben Höchstwert, bleibt der bekannte.
            $newer->maximumStation ?? ($newer->maximum === $this->maximum ? $this->maximumStation : null),
            max($newer->peakStationCount, $this->peakStationCount),
        );
    }

    public function getStartHour(): int
    {
        return ($this->hour + 24) % 24;
    }

    public function getEndHour(): int
    {
        return $this->getStartHour() + 1;
    }

    public function getLabel(): string
    {
        return sprintf('%d bis %d Uhr', $this->getStartHour(), $this->getEndHour());
    }
}
