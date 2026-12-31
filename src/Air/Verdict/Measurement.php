<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Air\Pollutant\PollutantInterface;
use App\Entity\Station;

/** Ein Messwert mit seiner Anzeigestufe. */
final readonly class Measurement
{
    /**
     * @param int   $level    1 (sehr gut) bis 5 (sehr schlecht); 0, wenn der Wert nicht bewertet wird
     * @param int   $severity feinere Rangfolge innerhalb einer Stufe
     */
    public function __construct(
        public PollutantInterface $pollutant,
        public Station $station,
        public float $value,
        public \DateTimeInterface $measuredAt,
        public ?float $distance,
        public int $level,
        public int $severity,
        public bool $outdated = false,
    ) {
    }

    public function isRated(): bool
    {
        return $this->level > 0;
    }

    public function isCitizenSensor(): bool
    {
        return StationLabel::isCitizenSensor($this->station);
    }
}
