<?php declare(strict_types=1);

namespace App\Air\Verdict;

use App\Entity\Station;

/**
 * Lesbare Stationsnamen, reine Anzeige: Stationen von Sensor.Community haben keinen Titel und
 * hießen bisher wie ihr Code („LFTDTN1948"). Codes, Adressen und API bleiben unverändert.
 */
final class StationLabel
{
    public const string CITIZEN_PROVIDER = 'ld';

    private function __construct()
    {
    }

    public static function name(Station $station): string
    {
        return self::nameFor($station->getTitle(), (string) $station->getStationCode(), $station->getProvider());
    }

    public static function nameFor(?string $title, string $stationCode, ?string $provider): string
    {
        if (null !== $title && '' !== trim($title)) {
            return trim($title);
        }

        if (self::CITIZEN_PROVIDER === $provider) {
            return sprintf('Bürgersensor %s', preg_replace('/^\D+/', '', $stationCode) ?: $stationCode);
        }

        return sprintf('Messstation %s', $stationCode);
    }

    public static function kind(Station $station): string
    {
        return self::isCitizenSensor($station) ? 'Bürgersensor' : 'amtlich';
    }

    public static function isCitizenSensor(Station $station): bool
    {
        return self::CITIZEN_PROVIDER === $station->getProvider();
    }
}
