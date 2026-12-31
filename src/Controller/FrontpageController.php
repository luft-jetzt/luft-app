<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\SeoPage\SeoPage;
use App\Air\Silvester\SilvesterCalendar;
use Symfony\Component\HttpFoundation\Response;

class FrontpageController extends AbstractController
{
    public function indexAction(SeoPage $seoPage, SilvesterCalendar $silvesterCalendar): Response
    {
        $seoPage
            ->setStandardPreviewPhoto()
            ->setTitle('Aktuelle Schadstoffwerte aus Luftmessstationen in deiner Umgebung: Stickstoffdioxid, Feinstaub und Ozon')
            ->setDescription('Luft.jetzt zeigt dir aktuelle Messwerte aus Luftmessstationen deiner Umgebung. Informiere dich über Stickstoffdioxid, Feinstaub und Ozon');;

        return $this->render('Atmosphaere/start.html.twig', [
            'showSilvesterLink' => $silvesterCalendar->isRunning($silvesterCalendar->getLatestYear()),
        ]);
    }
}
