<?php

namespace App\Registration;

use App\Entity\Event;
use App\Entity\Registration;
use App\Enum\RegistrationStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ticket 2 : seul endroit (avec RegistrationProcessor) qui rend des places.
 * Le compteur registeredCount n'est jamais modifié sans le verrou PESSIMISTIC_WRITE sur l'événement :
 * annulation, session Stripe expirée et purge des paiements abandonnés passent tous par ici.
 */
final class SeatManager
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Annulation (ou échec de paiement) : supprime l'inscription et rend sa place, dans sa propre transaction. */
    public function release(Registration $registration): void
    {
        $this->em->wrapInTransaction(fn (): bool => $this->releaseLocked($registration));
    }

    /**
     * Même chose, à appeler dans une transaction déjà ouverte (webhook) : le flush est fait par l'appelant.
     *
     * @return bool false si l'inscription avait déjà disparu (annulée en même temps) : rien n'est rendu deux fois
     */
    public function releaseLocked(Registration $registration): bool
    {
        $event = $registration->getEvent();
        \assert($event instanceof Event);

        // SELECT ... FOR UPDATE : les autres libérations / inscriptions de cet événement attendent le COMMIT.
        $this->em->refresh($event, LockMode::PESSIMISTIC_WRITE);

        // Relue APRÈS le verrou : une annulation concurrente a pu la supprimer entre-temps.
        $stillExists = (int) $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(Registration::class, 'r')
            ->where('r.id = :id')
            ->setParameter('id', $registration->getId())
            ->getQuery()
            ->getSingleScalarResult();
        if (0 === $stillExists) {
            return false;
        }

        $event->decrementRegisteredCount();
        $this->em->remove($registration);

        return true;
    }

    /**
     * Libère les places des paiements abandonnés (session Checkout expirée), au cas où le webhook
     * checkout.session.expired ne serait pas arrivé. L'événement DOIT déjà être verrouillé par l'appelant.
     *
     * @return int nombre de places rendues
     */
    public function purgeAbandonedPayments(Event $event, \DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        /** @var list<Registration> $abandoned */
        $abandoned = $this->em->createQueryBuilder()
            ->select('r')
            ->from(Registration::class, 'r')
            ->where('r.event = :event')
            ->andWhere('r.status = :pending')
            ->andWhere('r.paymentExpiresAt <= :now')
            ->setParameter('event', $event)
            ->setParameter('pending', RegistrationStatus::PendingPayment->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        foreach ($abandoned as $registration) {
            $event->decrementRegisteredCount();
            $this->em->remove($registration);
        }

        if ([] !== $abandoned) {
            // Flush immédiat : Doctrine exécute les DELETE après les INSERT, or l'utilisateur dont le
            // paiement a été abandonné doit pouvoir se réinscrire (contrainte unique user/event).
            $this->em->flush();
        }

        return \count($abandoned);
    }
}
