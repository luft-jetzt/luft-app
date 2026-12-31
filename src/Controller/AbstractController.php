<?php declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\Station;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController as FrameworkAbstractController;

abstract class AbstractController extends FrameworkAbstractController
{
    public function __construct(protected readonly ManagerRegistry $managerRegistry)
    {

    }

    protected function getStationListForCity(City $city): array
    {
        return $this->managerRegistry->getRepository(Station::class)->findActiveStationsForCity($city);
    }

    protected function getCityBySlug(string $citySlug): ?City
    {
        return $this->managerRegistry->getRepository(City::class)->findOneBySlug($citySlug);
    }

    protected function findCityForName(string $cityName): ?City
    {
        return $this->managerRegistry->getRepository(City::class)->findOneByName($cityName);
    }
}
