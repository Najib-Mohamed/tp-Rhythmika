<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber\Admin;

use App\EventSubscriber\Admin\AdminOptimisticLockSubscriber;
use App\Tests\Unit\Entity\Fabrique;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class AdminOptimisticLockSubscriberTest extends TestCase
{
    private Session $session;

    private function sujet(Request $requete): AdminOptimisticLockSubscriber
    {
        $this->session = new Session(new MockArraySessionStorage());
        $requete->setSession($this->session);
        $pile = new RequestStack();
        $pile->push($requete);

        return new AdminOptimisticLockSubscriber($pile);
    }

    private function evenement(Request $requete, \Throwable $erreur): ExceptionEvent
    {
        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), $requete, HttpKernelInterface::MAIN_REQUEST, $erreur);
    }

    public function testLeSubscriberEcouteLEvenementException(): void
    {
        self::assertArrayHasKey(KernelEvents::EXCEPTION, AdminOptimisticLockSubscriber::getSubscribedEvents());
    }

    public function testUnConflitSousAdminDevientUneRedirection303AvecFlash(): void
    {
        $requete = Request::create('/admin?crudAction=edit&entityId=abc', 'POST');
        $sujet = $this->sujet($requete);
        $event = $this->evenement($requete, OptimisticLockException::lockFailed(Fabrique::produit()));

        $sujet->onException($event);

        $reponse = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $reponse, 'Une redirection est attendue à la place de l\'erreur 500.');
        self::assertSame(303, $reponse->getStatusCode());
        self::assertSame($requete->getUri(), $reponse->getTargetUrl());
        self::assertSame(['Le produit a été modifié entre-temps, rechargez la page.'], $this->session->getFlashBag()->peek('danger'));
    }

    public function testUnConflitEnveloppeDansUneAutreExceptionEstDetecte(): void
    {
        $requete = Request::create('/admin/product/1/edit', 'POST');
        $sujet = $this->sujet($requete);
        $event = $this->evenement($requete, new \RuntimeException('enveloppe', 0, OptimisticLockException::lockFailed(Fabrique::produit())));

        $sujet->onException($event);

        self::assertNotNull($event->getResponse(), 'L\'exception précédente doit être inspectée.');
    }

    public function testLeSubscriberNeReagitPasHorsAdmin(): void
    {
        $requete = Request::create('/produits', 'POST');
        $sujet = $this->sujet($requete);
        $event = $this->evenement($requete, OptimisticLockException::lockFailed(Fabrique::produit()));

        $sujet->onException($event);

        self::assertNull($event->getResponse(), 'Hors /admin, l\'exception n\'est pas interceptée.');
        self::assertSame([], $this->session->getFlashBag()->peekAll());
    }

    public function testLeSubscriberIgnoreLesAutresExceptionsSousAdmin(): void
    {
        $requete = Request::create('/admin', 'GET');
        $sujet = $this->sujet($requete);
        $event = $this->evenement($requete, new \RuntimeException('autre'));

        $sujet->onException($event);

        self::assertNull($event->getResponse(), 'Seul le conflit de verrou optimiste est converti.');
        self::assertSame([], $this->session->getFlashBag()->peekAll());
    }
}
