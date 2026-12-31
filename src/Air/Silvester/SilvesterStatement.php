<?php declare(strict_types=1);

namespace App\Air\Silvester;

/** Der eine Satz über dem Diagramm. */
class SilvesterStatement
{
    private const array TIMES = [
        2 => 'zweimal', 3 => 'dreimal', 4 => 'viermal', 5 => 'fünfmal', 6 => 'sechsmal', 7 => 'siebenmal',
        8 => 'achtmal', 9 => 'neunmal', 10 => 'zehnmal', 11 => 'elfmal', 12 => 'zwölfmal',
    ];

    public function describe(SilvesterNight $night): string
    {
        $firstHour = $night->getHour(0);
        $hourBefore = $night->getHour(-1);

        if ($firstHour->isUsable() && $hourBefore->isUsable() && $hourBefore->median > 0) {
            return sprintf(
                'In der ersten Stunde des Jahres %d war %s Feinstaub in der Luft wie in der Stunde davor.',
                $night->year + 1,
                $this->compare($firstHour->median / $hourBefore->median),
            );
        }

        if ($firstHour->isUsable()) {
            return sprintf(
                'In der ersten Stunde des Jahres %d lag der mittlere Feinstaubwert bei %s µg/m³.',
                $night->year + 1,
                $this->formatValue($firstHour->median),
            );
        }

        $usableHours = $night->getUsableHours();
        $lastHour = $usableHours[array_key_last($usableHours)] ?? throw new \InvalidArgumentException('Ohne brauchbare Stunde gibt es keine Aussage.');

        return sprintf(
            'Am %s zwischen %d und %d Uhr lag der mittlere Feinstaubwert bei %s µg/m³.',
            $lastHour->hour < 0 ? 'Silvestertag' : 'Neujahrstag',
            $lastHour->getStartHour(),
            $lastHour->getEndHour(),
            $this->formatValue($lastHour->median),
        );
    }

    private function compare(float $factor): string
    {
        if ($factor < 0.9) {
            return 'nicht so viel';
        }

        if ($factor < 1.1) {
            return 'etwa genauso viel';
        }

        // Unter dem 1,75-Fachen klingt „x-mal so viel" stärker, als es ist: genaue Zahl nennen.
        if ($factor < 1.75) {
            return sprintf('etwa %s-mal so viel', number_format($factor, 1, ',', ''));
        }

        $whole = (int) floor($factor);
        $rest = $factor - $whole;

        return match (true) {
            $rest < 0.1 => sprintf('etwa %s so viel', $this->times($whole)),
            $rest < 0.35 => sprintf('gut %s so viel', $this->times($whole)),
            $rest < 0.65 => sprintf('etwa %s-mal so viel', number_format($factor, 1, ',', '')),
            $rest < 0.95 => sprintf('fast %s so viel', $this->times($whole + 1)),
            default => sprintf('etwa %s so viel', $this->times($whole + 1)),
        };
    }

    private function times(int $number): string
    {
        return self::TIMES[$number] ?? sprintf('%d-mal', $number);
    }

    private function formatValue(?float $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }
}
