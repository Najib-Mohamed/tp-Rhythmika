<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Admin\OrderAdminTransitioner;
use App\Tests\Integration\IntegrationTestCase;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Journal d'audit (canal Monolog « admin ») des transitions de commande exécutées depuis le back-office.
 */
final class JournalTransitionAdminTest extends IntegrationTestCase
{
    private TestHandler $journal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = new TestHandler();
        static::getContainer()->get('monolog.logger.admin')->pushHandler($this->journal);
    }

    protected function tearDown(): void
    {
        /** @var Logger $logger */
        $logger = static::getContainer()->get('monolog.logger.admin');
        $logger->popHandler();
        parent::tearDown();
    }

    /**
     * @param list<string> $transitions
     */
    private function commande(array $transitions): Order
    {
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 5_000, 'stock' => 10, 'imageFilename' => null]);
        $commande = OrderFactory::createOne(['reference' => 'RHY-2026-000007', 'lines' => [[$produit, 1]]]);
        foreach ($transitions as $transition) {
            $this->workflow()->apply($commande, $transition, 'pay' === $transition ? ['payment_reference' => 'FAKE-TEST-1'] : []);
        }
        static::getContainer()->get('doctrine.orm.entity_manager')->flush();

        return $commande;
    }

    private function connecterAdmin(string $email): void
    {
        $admin = UserFactory::new()->admin()->create(['email' => $email]);
        static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($admin, 'main', $admin->getRoles()));
    }

    public function testUneTransitionAppliqueeEstJournalisee(): void
    {
        $this->connecterAdmin('admin@rhythmika.test');
        $commande = $this->commande(['checkout', 'pay']);

        static::getContainer()->get(OrderAdminTransitioner::class)->apply($commande, 'ship');

        self::assertCount(1, $this->journal->getRecords(), 'Une seule entrée de journal est attendue.');
        $entree = $this->journal->getRecords()[0];
        self::assertSame('INFO', $entree->level->getName());
        self::assertSame('admin', $entree->channel);
        self::assertSame('admin@rhythmika.test', $entree->context['admin']);
        self::assertSame('RHY-2026-000007', $entree->context['order']);
        self::assertSame($commande->getId()->toRfc4122(), $entree->context['order_id']);
        self::assertSame('ship', $entree->context['transition']);
        self::assertSame('paid', $entree->context['from']);
        self::assertSame('shipped', $entree->context['to']);
    }

    public function testUneTransitionRefuseeNEstPasJournalisee(): void
    {
        $this->connecterAdmin('admin@rhythmika.test');
        $commande = $this->commande(['checkout', 'pay']);

        try {
            static::getContainer()->get(OrderAdminTransitioner::class)->apply($commande, 'cancel');
            self::fail('L\'annulation d\'une commande payée doit être refusée.');
        } catch (OrderTransitionException) {
        }

        self::assertCount(0, $this->journal->getRecords(), 'Un refus ne doit laisser aucune trace de succès.');
    }

    public function testUneTransitionHorsListeBlancheNEstPasJournalisee(): void
    {
        $this->connecterAdmin('admin@rhythmika.test');
        $commande = $this->commande(['checkout']);

        try {
            static::getContainer()->get(OrderAdminTransitioner::class)->apply($commande, 'pay');
            self::fail('La transition « pay » est réservée au parcours client.');
        } catch (OrderTransitionException) {
        }

        self::assertCount(0, $this->journal->getRecords());
    }
}
