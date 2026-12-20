<?php declare(strict_types=1);

namespace App\Breadcrumbs;

use Symfony\Contracts\Service\ResetInterface;

class Breadcrumbs implements ResetInterface
{
    /** @var list<array{text: string, url: ?string}> */
    private array $items = [];

    public function addItem(?string $text, ?string $url = null): self
    {
        $this->items[] = ['text' => (string) $text, 'url' => $url];

        return $this;
    }

    /** @return list<array{text: string, url: ?string}> */
    public function getItems(): array
    {
        return $this->items;
    }

    #[\Override]
    public function reset(): void
    {
        $this->items = [];
    }
}
