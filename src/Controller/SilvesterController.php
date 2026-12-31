<?php declare(strict_types=1);

namespace App\Controller;

use App\Air\SeoPage\SeoPage;
use App\Air\Silvester\SilvesterPageFactory;
use Symfony\Component\HttpFoundation\Response;

class SilvesterController extends AbstractController
{
    public function indexAction(SeoPage $seoPage, SilvesterPageFactory $pageFactory): Response
    {
        $page = $pageFactory->create();

        if (null === $page) {
            throw $this->createNotFoundException('Es liegen keine Silvesterwerte vor.');
        }

        $seoPage
            ->setStandardPreviewPhoto()
            ->setTitle(sprintf('Feinstaub an Silvester %s — luft.jetzt', $page->night->getLabel()))
            ->setDescription(sprintf('%s Stündliche Werte rund um Mitternacht, im Vergleich mit den Vorjahren.', $page->statement));

        return $this->render('Atmosphaere/silvester.html.twig', ['page' => $page]);
    }
}
