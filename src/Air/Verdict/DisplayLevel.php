<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Air\AirQuality\LevelCalculator\LevelCalculator;
use App\Air\AirQuality\PollutionLevel\PollutionLevelInterface;
use App\Entity\Data;

/**
 * Interne Stufe (0–6) eines Messwerts für die HTML-Seiten: 0 für alles, was kein Luftschadstoff vor Ort ist,
 * über dem obersten Grenzwert die sechste Stufe {@see HighestLimit}. Die API rechnet weiter ohne beides.
 */
final class DisplayLevel
{
    /** Werte ohne Stufe: Sie werden gezeigt, aber nicht bewertet. */
    private const array UNRATED = ['co2', 'uvindex', 'uvindex_max', 'temperature'];

    private function __construct()
    {
    }

    public static function calculate(PollutionLevelInterface $pollutionLevel, Data $data): int
    {
        return match (true) {
            in_array($pollutionLevel->getPollutionIdentifier(), self::UNRATED, true) => 0,
            HighestLimit::isExceeded($pollutionLevel, $data->getValue()) => HighestLimit::LEVEL,
            default => LevelCalculator::calculate($pollutionLevel, $data),
        };
    }
}
