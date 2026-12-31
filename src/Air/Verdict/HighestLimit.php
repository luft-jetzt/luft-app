<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Air\AirQuality\PollutionLevel\PollutionLevelInterface;

/**
 * Sechste Stufe des Luftqualitätsindex („sehr schlecht"), nur für die Anzeige.
 *
 * Fünf Grenzwerte trennen sechs Stufen, so steht es auch auf /grenzwerte. Der LevelCalculator endet
 * aber bei 5, und die API gibt diese Zahl aus; dort bleibt sie unverändert. UV-Index und Temperatur
 * haben weniger Grenzwerte und keine sechste Stufe.
 */
final class HighestLimit
{
    public const int LEVEL = 6;

    private const int LIMIT_COUNT = 5;

    private function __construct()
    {
    }

    /** Der oberste Grenzwert, null bei Skalen ohne sechste Stufe. */
    private static function of(PollutionLevelInterface $pollutionLevel): ?float
    {
        $limits = $pollutionLevel->getLevels();

        return self::LIMIT_COUNT === count($limits) ? (float) max($limits) : null;
    }

    public static function isExceeded(PollutionLevelInterface $pollutionLevel, float $value): bool
    {
        $limit = self::of($pollutionLevel);

        return null !== $limit && $value > $limit;
    }
}
