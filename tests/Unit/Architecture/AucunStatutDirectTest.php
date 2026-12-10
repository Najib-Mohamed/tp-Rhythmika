<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Le statut d'une commande ne change que par le workflow « order_process » (CLAUDE.md §4.3).
 */
final class AucunStatutDirectTest extends TestCase
{
    public function testAucunAppelDirectASetMarkingOuSetStatusDansSrc(): void
    {
        $racine = \dirname(__DIR__, 3).'/src';
        $violations = [];

        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            if ('php' !== $fichier->getExtension()) {
                continue;
            }
            foreach (file($fichier->getPathname()) as $numero => $ligne) {
                if (1 !== preg_match('/\b(setMarking|setStatus)\s*\(/', $ligne)) {
                    continue;
                }
                // Seule la déclaration de setMarking dans Order.php est autorisée.
                if ('Order.php' === $fichier->getFilename() && str_contains($ligne, 'function setMarking(')) {
                    continue;
                }
                $violations[] = \sprintf('%s:%d', substr($fichier->getPathname(), \strlen($racine) + 1), $numero + 1);
            }
        }

        self::assertSame([], $violations, 'Statut modifié hors workflow : '.implode(', ', $violations));
    }
}
