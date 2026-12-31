<?php declare(strict_types=1);

namespace App\Air\Silvester;

final class SilvesterStatistics
{
    /** @param list<int|float> $values */
    public static function median(array $values): ?float
    {
        $count = count($values);

        if (0 === $count) {
            return null;
        }

        sort($values);
        $middle = intdiv($count, 2);

        return 1 === $count % 2
            ? (float) $values[$middle]
            : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /**
     * Perzentil nach dem Nearest-Rank-Verfahren: immer ein tatsächlich gemessener Wert.
     *
     * @param list<int|float> $values
     */
    public static function percentile(array $values, int $percent): ?float
    {
        $count = count($values);

        if (0 === $count) {
            return null;
        }

        sort($values);
        $rank = max(1, (int) ceil($percent * $count / 100));

        return (float) $values[$rank - 1];
    }
}
