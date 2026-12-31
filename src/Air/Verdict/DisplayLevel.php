<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Air\AirQuality\LevelCalculator\LevelCalculator;
use App\Air\AirQuality\PollutionLevel\PollutionLevelInterface;
use App\Air\Pollutant\PollutantInterface;
use App\Entity\Data;

/**
 * Interne Stufe (0–6) eines Messwerts für die HTML-Seiten: 0 für alles, was kein Luftschadstoff vor Ort ist,
 * über dem obersten Grenzwert die sechste Stufe {@see HighestLimit}. Die API rechnet weiter ohne beides.
 */
final class DisplayLevel
{
    /** Werte ohne Stufe: Sie werden gezeigt, aber nicht bewertet. */
    public const array UNRATED = [
        PollutantInterface::POLLUTANT_CO2 => 'co2',
        PollutantInterface::POLLUTANT_UVINDEX => 'uvindex',
        PollutantInterface::POLLUTANT_UVINDEXMAX => 'uvindex_max',
        PollutantInterface::POLLUTANT_TEMPERATURE => 'temperature',
    ];

    private function __construct()
    {
    }

    public static function calculate(PollutionLevelInterface $pollutionLevel, Data $data): int
    {
        return in_array($pollutionLevel->getPollutionIdentifier(), self::UNRATED, true) ? 0 : self::onOwnScale($pollutionLevel, $data);
    }

    /** Stufe 1–6 auf der eigenen Skala, auch für unbewertete Größen (Karte bei Auswahl von UV-Index oder Temperatur). */
    public static function onOwnScale(PollutionLevelInterface $pollutionLevel, Data $data): int
    {
        return HighestLimit::isExceeded($pollutionLevel, $data->getValue()) ? HighestLimit::LEVEL : LevelCalculator::calculate($pollutionLevel, $data);
    }
}
