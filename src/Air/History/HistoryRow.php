<?php declare(strict_types=1);

namespace App\Air\History;

/** Tabellenzeile: eine Stunde mit den Werten aller Schadstoffe. */
final readonly class HistoryRow
{
    /** @param array<string, HistoryValue> $values je Schadstoffkennung */
    public function __construct(
        public \DateTimeImmutable $hour,
        public array $values,
    ) {
    }

    /** Am Ende der Sommerzeit gibt es die Stunde von 2 bis 3 Uhr zweimal; nur dann steht hier, welche gemeint ist. */
    public function getSeason(): ?string
    {
        // Über den Zeitstempel: modify('+1 hour') rechnet in der doppelten Stunde nicht verlässlich.
        $clock = fn (int $offset): string => $this->hour->setTimestamp($this->hour->getTimestamp() + $offset)->format('Y-m-d H');

        if ($clock(0) !== $clock(3600) && $clock(0) !== $clock(-3600)) {
            return null;
        }

        return $this->hour->format('I') ? 'Sommerzeit' : 'Winterzeit';
    }
}
