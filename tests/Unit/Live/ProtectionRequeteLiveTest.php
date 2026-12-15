<?php

declare(strict_types=1);

namespace App\Tests\Unit\Live;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\UX\LiveComponent\EventListener\LiveComponentSubscriber;

/**
 * Protection CSRF des requêtes Live (sans jeton) : seule une requête portant `X-Requested-With: XMLHttpRequest`
 * et `Accept: application/vnd.live-component+html` est traitée comme une requête Live.
 *
 * Dans le conteneur de test, Live active son « testMode » (en-têtes non exigés) : la vérification ne peut donc
 * pas être observée via le KernelBrowser. On teste le subscriber hors testMode, tel qu'en production.
 */
final class ProtectionRequeteLiveTest extends TestCase
{
    /**
     * @param array<string, string> $entetes
     */
    private function requeteTraitee(array $entetes): bool
    {
        $abonne = new LiveComponentSubscriber($this->createStub(ContainerInterface::class), false);
        $requete = Request::create('/_components/AddToCartButtonComponent/add', 'POST', server: $entetes);
        $requete->attributes->set('_live_component', 'AddToCartButtonComponent');
        $requete->attributes->set('_controller', 'deja.defini'); // évite la résolution du composant

        $abonne->onKernelRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), $requete, HttpKernelInterface::MAIN_REQUEST));

        return true === $requete->attributes->get(LiveComponentSubscriber::LIVE_REQUEST_ATTRIBUTE);
    }

    public function testRequeteSansXRequestedWithEstRefusee(): void
    {
        self::assertFalse($this->requeteTraitee(['HTTP_ACCEPT' => 'application/vnd.live-component+html']));
    }

    public function testRequeteSansAcceptLiveEstRefusee(): void
    {
        self::assertFalse($this->requeteTraitee(['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
    }

    public function testRequeteAvecAcceptHtmlSeulEstRefusee(): void
    {
        self::assertFalse($this->requeteTraitee(['HTTP_ACCEPT' => 'text/html']));
    }

    public function testRequeteLiveLegitimeEstAcceptee(): void
    {
        self::assertTrue($this->requeteTraitee([
            'HTTP_ACCEPT' => 'application/vnd.live-component+html',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]));
    }
}
