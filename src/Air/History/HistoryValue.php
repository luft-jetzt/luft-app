<?php declare(strict_types=1);

namespace App\Air\History;

/** Höchster Wert einer Stunde. */
final readonly class HistoryValue
{
    /** @param int $level Anzeigestufe 1 (sehr gut) bis 5 (sehr schlecht), 0 ohne Bewertung */
    public function __construct(
        public \DateTimeImmutable $hour,
        public float $value,
        public int $level,
    ) {
    }
}
