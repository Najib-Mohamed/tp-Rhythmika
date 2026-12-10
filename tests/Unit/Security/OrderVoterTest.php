<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use App\Tests\Unit\Entity\Fabrique;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class OrderVoterTest extends TestCase
{
    private function voter(): OrderVoter
    {
        // Simule le gestionnaire de décision : « ROLE_ADMIN » est accordé si le jeton porte ce rôle.
        $manager = $this->createStub(AccessDecisionManagerInterface::class);
        $manager->method('decide')->willReturnCallback(
            static fn ($token, array $attributes): bool => \in_array('ROLE_ADMIN', $token->getRoleNames(), true) && ['ROLE_ADMIN'] === $attributes,
        );

        return new OrderVoter($manager);
    }

    private function vote(OrderVoter $voter, User $user, string $attribut, Order $commande): int
    {
        return $voter->vote(new UsernamePasswordToken($user, 'main', $user->getRoles()), $commande, [$attribut]);
    }

    private function admin(): User
    {
        $admin = Fabrique::utilisateur('admin@rhythmika.test');
        $admin->setRoles(['ROLE_ADMIN']);

        return $admin;
    }

    public function testLeProprietairePeutConsulterSaCommande(): void
    {
        $client = Fabrique::utilisateur();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(), $client, OrderVoter::VIEW, new Order($client)));
    }

    public function testUnAdminPeutConsulterLaCommandeDUnAutre(): void
    {
        $commande = new Order(Fabrique::utilisateur());

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(), $this->admin(), OrderVoter::VIEW, $commande));
    }

    public function testUnTiersNePeutPasConsulterLaCommande(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $tiers = Fabrique::utilisateur('tiers@rhythmika.test');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(), $tiers, OrderVoter::VIEW, $commande), 'Un tiers ne doit pas voir la commande.');
    }

    public function testLePaiementEstAccordeAuProprietaireEnAttenteDePaiement(): void
    {
        $client = Fabrique::utilisateur();
        $commande = new Order($client);
        // Le statut est posé via le marking store (équivalent d'une transition du workflow) : pas de base nécessaire ici.
        $commande->setMarking(OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(), $client, OrderVoter::PAY, $commande));
    }

    public function testLePaiementEstRefuseHorsStatutEnAttenteDePaiement(): void
    {
        $client = Fabrique::utilisateur();

        foreach ([OrderStatus::Cart, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            $commande = new Order($client);
            $commande->setMarking($statut);
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(), $client, OrderVoter::PAY, $commande), \sprintf('Paiement refusé au statut %s.', $statut->value));
        }
    }

    public function testLePaiementEstRefuseAuxTiersEtAuxAdmins(): void
    {
        $commande = new Order(Fabrique::utilisateur());
        $commande->setMarking(OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(), Fabrique::utilisateur('tiers@rhythmika.test'), OrderVoter::PAY, $commande));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(), $this->admin(), OrderVoter::PAY, $commande), 'Seul le propriétaire paie.');
    }

    public function testLeVoteSAbstientPourUnAttributInconnu(): void
    {
        $client = Fabrique::utilisateur();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->voter(), $client, 'AUTRE', new Order($client)));
    }
}
