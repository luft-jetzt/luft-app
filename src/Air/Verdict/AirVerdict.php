<?php declare(strict_types=1);

namespace App\Air\Verdict;

/** Das Urteil über die Luft an einem Ort oder einer Station samt allem, was die Seite dazu zeigt. */
final readonly class AirVerdict
{
    /**
     * @param int                $level        1 (sehr gut) bis 5 (sehr schlecht), 0 ohne Urteil
     * @param list<Measurement>  $measurements ein Wert je Schadstoff
     * @param list<StationLevel> $stations     nach Entfernung
     * @param list<Measurement>  $farther      Werte außerhalb des Umkreises, zählen nicht zum Urteil
     * @param Measurement|null   $nearest      nächstgelegener bewerteter Messwert, auch außerhalb des Umkreises
     */
    public function __construct(
        public int $level,
        public array $measurements,
        public array $stations,
        public array $farther = [],
        public ?Measurement $nearest = null,
    ) {
    }

    /**
     * Die Werte, die das Urteil bestimmen: alle auf der schlechtesten Stufe.
     *
     * @return list<Measurement>
     */
    public function getDecisive(): array
    {
        if (0 === $this->level) {
            return [];
        }

        return array_values(array_filter($this->measurements, fn (Measurement $measurement): bool => $measurement->level === $this->level));
    }

    /**
     * Gemeinsamer Zeitpunkt für die Überschrift: der älteste Wert, sofern alle höchstens eine
     * Stunde auseinanderliegen. Sonst null, dann gehört die Zeit an jede einzelne Zeile.
     */
    public function getCommonTime(): ?\DateTimeInterface
    {
        if ([] === $this->measurements) {
            return null;
        }

        $times = array_map(static fn (Measurement $measurement): \DateTimeInterface => $measurement->measuredAt, $this->measurements);
        $oldest = min($times);

        return max($times)->getTimestamp() - $oldest->getTimestamp() <= 3600 ? $oldest : null;
    }
}
