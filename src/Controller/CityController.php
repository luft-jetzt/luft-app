<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\Geocoding\Geocoder\GeocoderInterface;
use App\Air\SeoPage\SeoPage;
use App\Air\Verdict\AirVerdict;
use App\Air\Verdict\AirVerdictFactory;
use App\Breadcrumbs\Breadcrumbs;
use App\Entity\City;
use App\Entity\Data;
use App\Geo\Coordinate\Coordinate;
use App\Geo\Coordinate\CoordinateInterface;
use App\Repository\DataRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

class CityController extends AbstractController
{
    /** So viele nächstgelegene Stationen stehen auf der Stadtseite mindestens in der Liste. */
    private const int NEARBY_STATIONS = 6;

    public function __construct(
        ManagerRegistry $managerRegistry,
        private readonly GeocoderInterface $geocoder,
        private readonly ?LoggerInterface $logger = null,
    ) {
        parent::__construct($managerRegistry);
    }

    public function showAction(#[MapEntity(expr: 'repository.findOneBySlug(citySlug)')] City $city, SeoPage $seoPage, AirVerdictFactory $verdictFactory, Breadcrumbs $breadcrumbs, RouterInterface $router): Response
    {
        $seoPage
            ->setTitle(sprintf('Luftmesswerte aus %s: Stickstoffdioxid, Feinstaub und Ozon', $city->getName()))
            ->setDescription(sprintf('Aktuelle Schadstoffwerte aus Luftmessstationen in %s: Stickstoffdioxid, Feinstaub und Ozon', $city->getName()))
            ->setStandardPreviewPhoto();

        $breadcrumbs
            ->addItem('Luft', $router->generate('display'))
            ->addItem($city->getName(), $router->generate('show_city', ['citySlug' => $city->getSlug()]));

        return $this->render('Atmosphaere/city.html.twig', [
            'city' => $city,
            'verdict' => $this->createVerdict($city, $verdictFactory),
        ]);
    }

    private function createVerdict(City $city, AirVerdictFactory $verdictFactory): AirVerdict
    {
        $dataRepository = $this->managerRegistry->getRepository(Data::class);
        \assert($dataRepository instanceof DataRepository);

        $stationList = $this->getStationListForCity($city);

        $verdict = $verdictFactory->createForStations(array_map($dataRepository->findCurrentDataForStation(...), $stationList));

        if ($verdict->level > 0) {
            return $verdict;
        }

        // Datenlücke: Fast keine Station ist per FK mit einer Stadt verknüpft. Dann den Stadtnamen
        // geocoden und wie auf der Ergebnisseite die Stationen im Umkreis nehmen.
        $coord = $this->findCoordForCity($city);

        if (!$coord) {
            return $verdict;
        }

        return $verdictFactory->createForCoord($coord, $dataRepository->findCurrentDataAroundCoord($coord, self::NEARBY_STATIONS));
    }

    private function findCoordForCity(City $city): ?CoordinateInterface
    {
        try {
            $results = $this->geocoder->query(sprintf('%s, Deutschland', $city->getName()));
        } catch (\Throwable $exception) {
            $this->logger?->warning('Geocoding der Stadt für den Stationsumkreis fehlgeschlagen.', [
                'city' => $city->getName(),
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }

        foreach ($results as $result) {
            $value = $result['value'] ?? [];

            if (isset($value['latitude'], $value['longitude'])) {
                return new Coordinate((float) $value['latitude'], (float) $value['longitude']);
            }
        }

        return null;
    }
}
