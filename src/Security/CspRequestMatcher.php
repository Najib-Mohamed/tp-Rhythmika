<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;

/**
 * Détermine les requêtes auxquelles la Content Security Policy s'applique : toutes, sauf la barre de debug
 * et le profiler Symfony (dev), dont les scripts et styles inline ne portent pas de nonce.
 */
final class CspRequestMatcher implements RequestMatcherInterface
{
    public function matches(Request $request): bool
    {
        return 1 !== preg_match('#^/(_wdt|_profiler)(/|$)#', $request->getPathInfo());
    }
}
