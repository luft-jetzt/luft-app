<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterHour;
use App\Air\Silvester\SilvesterNight;

final class SilvesterNightBuilder
{
    /** @param array<int, float> $medians abweichende Mediane je Stunde, sonst 15 bzw. 71 um 0 Uhr */
    public static function build(int $year, int $lastHour = 11, int $stationCount = 350, array $medians = [], array $missing = []): SilvesterNight
    {
        $hours = [];

        foreach (range(-12, $lastHour) as $hour) {
            if (in_array($hour, $missing, true)) {
                continue;
            }

            $median = $medians[$hour] ?? (0 === $hour ? 71.0 : 15.0);
            $hours[] = new SilvesterHour($hour, $stationCount, $median, $median * 3, $median * 10, 'Musterstadt');
        }

        return new SilvesterNight($year, $hours);
    }
}
