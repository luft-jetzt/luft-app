<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\History\HistoryPeriod;
use App\Air\History\StationHistoryFactory;
use App\Air\SeoPage\SeoPageInterface;
use App\Air\Verdict\AirVerdictFactory;
use App\Breadcrumbs\Breadcrumbs;
use App\Entity\Data;
use App\Entity\Station;
use App\Repository\DataRepository;
use Flagception\Bundle\FlagceptionBundle\Annotations\Feature;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

class StationController extends AbstractController
{
    public function stationAction(#[MapEntity(expr: 'repository.findOneByStationCode(stationCode)')] Station $station, SeoPageInterface $seoPage, DataRepository $dataRepository, AirVerdictFactory $verdictFactory, Breadcrumbs $breadcrumbs, RouterInterface $router): Response
    {
        $verdict = $verdictFactory->createForStation($station, $dataRepository->findCurrentDataForStation($station));

        $stationName = str_replace('Messstation ', '', $station->getTitle() ?: $station->getStationCode());

        if ($station->getCity()) {
            $seoPage
                ->setTitle(sprintf('Luftmesswerte für die Station %s — Feinstaub, Stickstoffdioxid und Ozon in %s', $station->getStationCode(), $station->getCity()->getName()))
                ->setDescription(sprintf('Aktuelle Luftqualität an der Messstation %s in %s: Feinstaub, Stickstoffdioxid und Ozon mit Bewertung nach Umweltbundesamt-Grenzwerten.', $stationName, $station->getCity()->getName()))
                ->setStandardPreviewPhoto();

            $breadcrumbs
                ->addItem('Luft', $router->generate('display'))
                ->addItem($station->getCity()->getName(), $router->generate('show_city', ['citySlug' => $station->getCity()->getSlug()]))
                ->addItem($station->getStationCode(), $router->generate('station', ['stationCode' => $station->getStationCode()]));
        } else {
            $seoPage
                ->setTitle(sprintf('Luftmesswerte für die Station %s', $station->getStationCode()))
                ->setDescription(sprintf('Aktuelle Luftqualität an der Messstation %s: Feinstaub, Stickstoffdioxid und Ozon mit Bewertung nach Umweltbundesamt-Grenzwerten.', $stationName))
                ->setStandardPreviewPhoto();
        }

        return $this->render('Atmosphaere/station.html.twig', [
            'station' => $station,
            'verdict' => $verdict,
        ]);
    }

    /**
     * @Feature("station_history")
     */
    public function historyAction(#[MapEntity(expr: 'repository.findOneByStationCode(stationCode)')] Station $station, Request $request, SeoPageInterface $seoPage, StationHistoryFactory $historyFactory, DataRepository $dataRepository, ClockInterface $clock, RouterInterface $router): Response
    {
        // all() statt get(): Listen wie ?from[]=1 sollen wie eine fehlende Angabe wirken, nicht als Fehler enden.
        $query = $request->query->all();
        $history = $historyFactory->create($station, HistoryPeriod::fromQuery($query['from'] ?? null, $query['until'] ?? null, $clock->now()));

        $stationName = str_replace('Messstation ', '', $station->getTitle() ?: $station->getStationCode());

        if ($station->getCity()) {
            $seoPage
                ->setTitle(sprintf('Frühere Luftmesswerte für die Station %s — Feinstaub, Stickstoffdioxid und Ozon in %s', $station->getStationCode(), $station->getCity()->getName()))
                ->setDescription(sprintf('Frühere Luftmesswerte der Station %s in %s: Feinstaub, Stickstoffdioxid und Ozon im zeitlichen Verlauf.', $stationName, $station->getCity()->getName()))
                ->setStandardPreviewPhoto();
        } else {
            $seoPage
                ->setTitle(sprintf('Frühere Luftmesswerte für die Station %s', $station->getStationCode()))
                ->setDescription(sprintf('Frühere Luftmesswerte der Station %s: Feinstaub, Stickstoffdioxid und Ozon im zeitlichen Verlauf.', $stationName))
                ->setStandardPreviewPhoto();
        }

        // Der Zeitraum steht in der Adresse; für Suchmaschinen ist es immer dieselbe Seite.
        $seoPage->setCanonicalLink($router->generate('station_history', ['stationCode' => $station->getStationCode()], UrlGeneratorInterface::ABSOLUTE_URL));

        return $this->render('Atmosphaere/history.html.twig', [
            'station' => $station,
            'history' => $history,
            'today' => $clock->now()->setTimezone($history->period->from->getTimezone()),
            'lastMeasuredAt' => $history->isEmpty() ? $this->findLastMeasuredAt($station, $dataRepository, $clock->now()->setTimezone($history->period->from->getTimezone())) : null,
        ]);
    }

    /**
     * Zeitpunkt der jüngsten Messung in deutscher Zeit, damit eine leere Seite zu vorhandenen Werten führen kann.
     * Werte mit einem Zeitpunkt in der Zukunft zählen nicht: Der Zeitraum endet jetzt, der Link führte wieder ins Leere.
     */
    private function findLastMeasuredAt(Station $station, DataRepository $dataRepository, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $timestamps = array_map(static fn (Data $data): int => $data->getDateTime()->getTimestamp(), $dataRepository->findCurrentDataForStation($station));
        $timestamps = array_filter($timestamps, static fn (int $timestamp): bool => $timestamp <= $now->getTimestamp());

        return $timestamps ? $now->setTimestamp(max($timestamps)) : null;
    }
}
