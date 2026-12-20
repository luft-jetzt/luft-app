<?php declare(strict_types=1);

namespace App\Breadcrumbs;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class BreadcrumbsExtension extends AbstractExtension
{
    public function __construct(private readonly Breadcrumbs $breadcrumbs)
    {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('breadcrumbs', $this->breadcrumbs->getItems(...)),
        ];
    }
}
