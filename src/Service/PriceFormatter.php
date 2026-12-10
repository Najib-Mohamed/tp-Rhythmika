<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Formate un montant en centimes (int) en chaîne monétaire française, sans float.
 * Ex. : 129900 => « 1 299,00 € » (espaces insécables).
 */
final class PriceFormatter
{
    private const NBSP = "\u{202F}"; // espace fine insécable (milliers)
    private const NBSP_CURRENCY = "\u{00A0}";

    public function format(int $cents, string $currency = '€'): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = intdiv($abs, 100);
        $rest = $abs % 100;

        $integer = implode(self::NBSP, array_reverse(array_map(strrev(...), str_split(strrev((string) $euros), 3))));

        return \sprintf('%s%s,%02d%s%s', $sign, $integer, $rest, self::NBSP_CURRENCY, $currency);
    }
}
