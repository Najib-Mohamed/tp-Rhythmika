<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique une transition du workflow « order_process » depuis le back-office.
 *
 * Liste blanche : « checkout » et « pay » restent réservés au parcours client (le paiement
 * passe exclusivement par la passerelle). Le statut ne change que par WorkflowInterface::apply().
 */
final class OrderAdminTransitioner
{
    /** Transitions exécutables par un administrateur. */
    public const ALLOWED_TRANSITIONS = ['ship', 'cancel', 'refund'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly LoggerInterface $adminLogger,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    public static function isAllowed(string $transition): bool
    {
        return \in_array($transition, self::ALLOWED_TRANSITIONS, true);
    }

    /**
     * Libellé français de la transition (métadonnée « title » du workflow).
     */
    public function label(string $transition): string
    {
        foreach ($this->orderProcess->getDefinition()->getTransitions() as $candidate) {
            if ($candidate->getName() === $transition) {
                $title = $this->orderProcess->getMetadataStore()->getMetadata('title', $candidate);

                return \is_string($title) ? $title : $transition;
            }
        }

        return $transition;
    }

    /**
     * Transition proposable à l'administrateur : dans la liste blanche et applicable à l'état courant.
     */
    public function canApply(Order $order, string $transition): bool
    {
        return self::isAllowed($transition) && $this->orderProcess->can($order, $transition);
    }

    /**
     * @throws OrderTransitionException transition hors liste blanche ou refusée par le workflow
     */
    public function apply(Order $order, string $transition): void
    {
        if (!self::isAllowed($transition)) {
            throw OrderTransitionException::notAllowed($transition);
        }

        $label = $this->label($transition);

        $this->entityManager->wrapInTransaction(function () use ($order, $transition, $label): void {
            // Verrou pessimiste puis relecture : l'état est re-vérifié sous verrou (paiement concurrent, double clic).
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            $blockers = $this->orderProcess->buildTransitionBlockerList($order, $transition);
            if (!$this->orderProcess->can($order, $transition)) {
                $reason = $blockers->isEmpty()
                    ? \sprintf('la commande est à l\'état « %s ».', $order->getMarking()->label())
                    : [...$blockers][0]->getMessage();

                throw OrderTransitionException::blocked($label, $reason);
            }

            $from = $order->getMarking();
            $this->orderProcess->apply($order, $transition, ['source' => 'admin']);
            $this->entityManager->flush();

            $this->adminLogger->info('Transition de commande appliquée depuis le back-office.', [
                'admin' => $this->security->getUser()?->getUserIdentifier(),
                'order' => $order->getReference(),
                'order_id' => $order->getId()->toRfc4122(),
                'transition' => $transition,
                'from' => $from->value,
                'to' => $order->getMarking()->value,
            ]);
        });
    }
}
