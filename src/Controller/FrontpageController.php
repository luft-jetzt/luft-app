<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\SeoPage\SeoPage;
use App\Air\Silvester\SilvesterCalendar;
use App\Entity\City;
use Symfony\Component\HttpFoundation\Response;

class FrontpageController extends AbstractController
{
    private const array FREQUENT_CITIES = ['Hamburg', 'Berlin', 'Köln', 'München'];

    public function indexAction(SeoPage $seoPage, SilvesterCalendar $silvesterCalendar): Response
    {
        $seoPage
            ->setStandardPreviewPhoto()
            ->setTitle('Aktuelle Schadstoffwerte aus Luftmessstationen in deiner Umgebung: Stickstoffdioxid, Feinstaub und Ozon')
            ->setDescription('Luft.jetzt zeigt dir aktuelle Messwerte aus Luftmessstationen deiner Umgebung. Informiere dich über Stickstoffdioxid, Feinstaub und Ozon');

        return $this->render('Atmosphaere/start.html.twig', [
            'cities' => $this->findFrequentCities(),
            'showSilvesterLink' => $silvesterCalendar->isRunning($silvesterCalendar->getLatestYear()),
        ]);
    }

    /** @return list<City> in der Reihenfolge von FREQUENT_CITIES, nur vorhandene */
    private function findFrequentCities(): array
    {
        $cities = [];

        foreach ($this->managerRegistry->getRepository(City::class)->findBy(['name' => self::FREQUENT_CITIES]) as $city) {
            $cities[$city->getName()] ??= $city;
        }

        return array_values(array_filter(array_map(static fn (string $name): ?City => $cities[$name] ?? null, self::FREQUENT_CITIES)));
    }
}
