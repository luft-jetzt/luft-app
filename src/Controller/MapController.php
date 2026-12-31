<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\AirQuality\Calculator\AirQualityCalculatorInterface;
use App\Air\SeoPage\SeoPage;
use App\Air\Verdict\HighestLimit;
use Symfony\Component\HttpFoundation\Response;

class MapController extends AbstractController
{
    /**
     * Schadstoffauswahl der Übersichtskarte: identifier = API-Parameter `pollutant`
     * von /api/map/stations.geojson, Label = Beschriftung. Die gefragtesten stehen vorn.
     */
    private const array POLLUTANT_CHIPS = [
        ['identifier' => 'all', 'label' => 'Gesamt'],
        ['identifier' => 'pm10', 'label' => 'PM10'],
        ['identifier' => 'pm25', 'label' => 'PM2,5'],
        ['identifier' => 'no2', 'label' => 'NO₂'],
        ['identifier' => 'o3', 'label' => 'O₃'],
        ['identifier' => 'uvindex', 'label' => 'UV'],
        ['identifier' => 'so2', 'label' => 'SO₂'],
        ['identifier' => 'co', 'label' => 'CO'],
        ['identifier' => 'temperature', 'label' => 'Temperatur'],
    ];

    public function indexAction(SeoPage $seoPage, AirQualityCalculatorInterface $airQualityCalculator): Response
    {
        $seoPage
            ->setStandardPreviewPhoto()
            ->setTitle('Luftqualitäts-Karte Deutschland — luft.jetzt')
            ->setDescription('Alle Luftmessstationen auf einer Karte: Feinstaub, Stickstoffdioxid, Ozon, UV-Index und Temperatur in Echtzeit — amtliche Stationen und Sensor.Community.');

        return $this->render('Atmosphaere/map.html.twig', [
            'pollutants' => self::POLLUTANT_CHIPS,
            // Die API endet bei Stufe 4; darüber hebt die Karte den angezeigten Wert selbst auf 5.
            'highestLimits' => array_filter(array_map(HighestLimit::of(...), $airQualityCalculator->getPollutionLevels())),
        ]);
    }
}
