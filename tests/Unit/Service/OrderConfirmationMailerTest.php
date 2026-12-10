<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Order;
use App\Service\OrderConfirmationMailer;
use App\Tests\Unit\Entity\Fabrique;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;

final class OrderConfirmationMailerTest extends TestCase
{
    private function mailer(MailerInterface $transport, Order $commande): OrderConfirmationMailer
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($commande);

        return new OrderConfirmationMailer($transport, $em, new NullLogger(), 'no-reply@rhythmika.test');
    }

    public function testRienNePartAvantLeFlush(): void
    {
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::never())->method('send');
        $commande = new Order(Fabrique::utilisateur());

        $this->mailer($transport, $commande)->enqueue($commande);
    }

    public function testUneCommandeMiseDeuxFoisEnFileNEnvoieQuUnEmailEtLaFileEstVidee(): void
    {
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::once())->method('send');
        $commande = new Order(Fabrique::utilisateur());
        $mailer = $this->mailer($transport, $commande);

        $mailer->enqueue($commande);
        $mailer->enqueue($commande);
        $mailer->flushPending();
        $mailer->flushPending();
    }

    public function testLeResetVideLaFileSansRienEnvoyer(): void
    {
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::never())->method('send');
        $commande = new Order(Fabrique::utilisateur());
        $mailer = $this->mailer($transport, $commande);

        $mailer->enqueue($commande);
        $mailer->reset();
        $mailer->flushPending();
    }

    public function testUnEchecDEnvoiNeRemonteJamais(): void
    {
        $transport = $this->createStub(MailerInterface::class);
        $transport->method('send')->willThrowException(new \RuntimeException('SMTP indisponible'));
        $commande = new Order(Fabrique::utilisateur());
        $mailer = $this->mailer($transport, $commande);

        $mailer->enqueue($commande);
        $mailer->flushPending();

        $this->addToAssertionCount(1);
    }
}
