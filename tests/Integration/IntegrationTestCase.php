<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Base des tests d'intégration (base « app_test » réinitialisée à chaque test, session en mémoire).
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        static::getContainer()->get(RequestStack::class)->push($request);
    }

    protected function workflow(): WorkflowInterface
    {
        return static::getContainer()->get('state_machine.order_process');
    }

    protected function panier(): CartService
    {
        return static::getContainer()->get(CartService::class);
    }

    /**
     * @return list<string> noms des transitions possibles, triés
     */
    protected function transitionsPossibles(Order $commande): array
    {
        $noms = array_map(static fn ($t): string => $t->getName(), $this->workflow()->getEnabledTransitions($commande));
        sort($noms);

        return array_values(array_unique($noms));
    }
}
