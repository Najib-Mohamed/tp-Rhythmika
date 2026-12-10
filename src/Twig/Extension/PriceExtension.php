<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Service\PriceFormatter;
use Twig\Attribute\AsTwigFilter;

/**
 * Filtre Twig `price` : {{ product.priceInCents|price }}.
 */
final readonly class PriceExtension
{
    public function __construct(private PriceFormatter $formatter)
    {
    }

    #[AsTwigFilter('price')]
    public function price(int $cents): string
    {
        return $this->formatter->format($cents);
    }
}
