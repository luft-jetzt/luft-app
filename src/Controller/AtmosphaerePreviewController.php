<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\Geocoding\Guesser\CityGuesserInterface;
use App\Air\Geocoding\RequestConverter\RequestConverterInterface;
use App\Air\Verdict\AirVerdictFactory;
use App\Entity\City;
use App\Entity\Station;
use App\Repository\DataRepository;
use Sonata\SeoBundle\Seo\SeoPageInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Nicht-öffentliche Vorschau des Seitengerüsts: alle fünf Stufen mit Beispieltext und die echten
 * Seiten unter eigener Adresse. Bewusst noindex.
 */
final class AtmosphaerePreviewController extends AbstractController
{
    #[Route('/vorschau/atmosphaere', name: 'atmosphaere_preview', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->noindex($this->render('Atmosphaere/preview.html.twig', [
            'stufe' => max(1, min(5, (int) $request->query->get('stufe', '2'))),
        ]));
    }

    #[Route('/vorschau/start', name: 'atmosphaere_preview_start', methods: ['GET'])]
    public function start(): Response
    {
        return $this->noindex($this->render('Atmosphaere/start.html.twig'));
    }

    #[Route('/vorschau/station/{stationCode}', name: 'atmosphaere_preview_station', methods: ['GET'])]
    public function station(
        #[MapEntity(expr: 'repository.findOneByStationCode(stationCode)')] Station $station,
        DataRepository $dataRepository,
        AirVerdictFactory $verdictFactory,
        SeoPageInterface $seoPage,
    ): Response {
        $seoPage->setTitle(sprintf('Luftqualität an der Station %s — luft.jetzt', $station->getStationCode()));

        return $this->noindex($this->render('Atmosphaere/station.html.twig', [
            'station' => $station,
            'verdict' => $verdictFactory->createForStation($station, $dataRepository->findCurrentDataForStation($station)),
        ]));
    }

    #[Route('/vorschau/city/{citySlug}', name: 'atmosphaere_preview_city', methods: ['GET'])]
    public function city(
        #[MapEntity(expr: 'repository.findOneBySlug(citySlug)')] City $city,
        DataRepository $dataRepository,
        AirVerdictFactory $verdictFactory,
        SeoPageInterface $seoPage,
    ): Response {
        $stationList = $this->getStationListForCity($city);
        $seoPage->setTitle(sprintf('Luftqualität in %s — luft.jetzt', $city->getName()));

        return $this->noindex($this->render('Atmosphaere/city.html.twig', [
            'city' => $city,
            'verdict' => $verdictFactory->createForStations(array_map($dataRepository->findCurrentDataForStation(...), $stationList)),
        ]));
    }

    #[Route('/vorschau/result', name: 'atmosphaere_preview_result', methods: ['GET'])]
    public function result(
        Request $request,
        RequestConverterInterface $requestConverter,
        DataRepository $dataRepository,
        AirVerdictFactory $verdictFactory,
        CityGuesserInterface $cityGuesser,
        SeoPageInterface $seoPage,
    ): Response {
        $coord = $requestConverter->getCoordByRequest($request);
        if (!$coord) {
            return $this->redirectToRoute('atmosphaere_preview_start');
        }

        $cityName = $cityGuesser->guess($coord);
        $city = $cityName ? $this->findCityForName($cityName) : null;
        $seoPage->setTitle('Aktuelle Luftmesswerte aus deiner Umgebung — luft.jetzt');

        return $this->noindex($this->render('Atmosphaere/result.html.twig', [
            'verdict' => $verdictFactory->createForCoord($coord, $dataRepository->findCurrentDataAroundCoord($coord)),
            'cityName' => $cityName,
            'coord' => $coord,
            'city' => $city,
        ]));
    }

    private function noindex(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
