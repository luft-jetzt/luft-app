<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Entity\Station;

/** Eine Station in der Liste „Messstationen": Stufe ihres schlechtesten Werts und Zeitpunkt ihres jüngsten. */
final readonly class StationLevel
{
    public function __construct(
        public Station $station,
        public int $level,
        public ?float $distance,
        public \DateTimeInterface $measuredAt,
    ) {
    }
}
