<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * File d'attente des emails de confirmation : la transition « pay » y inscrit la commande,
 * l'envoi n'a lieu qu'après le COMMIT (voir PaymentService), jamais sous les verrous de la transaction.
 */
final class OrderConfirmationMailer implements ResetInterface
{
    /** @var array<string, true> UUID (RFC 4122) des commandes à notifier */
    private array $pending = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        #[Autowire(param: 'app.mailer_from')]
        private readonly string $from,
    ) {
    }

    public function enqueue(Order $order): void
    {
        $this->pending[$order->getId()->toRfc4122()] = true;
    }

    /**
     * Envoie les emails en attente (une seule fois) ; un échec d'envoi est journalisé sans remettre en cause le paiement.
     */
    public function flushPending(): void
    {
        $uuids = array_keys($this->pending);
        $this->pending = [];

        foreach ($uuids as $uuid) {
            $order = $this->entityManager->find(Order::class, Uuid::fromString($uuid));
            if (null === $order) {
                continue;
            }
            $this->send($order);
        }
    }

    /**
     * Vide la file sans rien envoyer (transaction annulée, fin de requête).
     */
    public function reset(): void
    {
        $this->pending = [];
    }

    private function send(Order $order): void
    {
        $customer = $order->getCustomer();
        $email = (new TemplatedEmail())
            ->from(new Address($this->from, 'Rhythmika'))
            ->to(new Address($customer->getEmail(), trim($customer->getFirstName().' '.$customer->getLastName())))
            ->subject(\sprintf('Rhythmika : confirmation de votre commande %s', $order->getReference()))
            ->htmlTemplate('emails/order_confirmation.html.twig')
            ->textTemplate('emails/order_confirmation.txt.twig')
            ->context(['order' => $order, 'customer' => $customer]);

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Échec de l\'envoi de l\'email de confirmation de la commande {reference} : {message}', [
                'reference' => $order->getReference(),
                'message' => $e->getMessage(),
            ]);
        }
    }
}
