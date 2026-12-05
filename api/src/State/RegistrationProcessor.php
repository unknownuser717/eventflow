<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Payment\PaymentGateway;
use App\Payment\PaymentUnavailableException;
use App\Registration\SeatManager;
use App\Ticket\TicketRequester;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * POST /api/registrations : inscription avec gestion de la jauge, sûre en cas de requêtes simultanées.
 *
 * Déroulé SQL (PostgreSQL), pour deux personnes qui cliquent en même temps sur la dernière place :
 *   A: BEGIN                                 B: BEGIN
 *   A: SELECT ... FROM event WHERE id = 3 FOR UPDATE   -> A obtient le verrou sur la ligne
 *                                            B: SELECT ... FOR UPDATE -> B ATTEND (ligne verrouillée par A)
 *   A: registered_count (2) < capacity (3) -> INSERT registration, UPDATE event SET registered_count = 3
 *   A: COMMIT                                -> verrou libéré
 *                                            B: obtient enfin le verrou et lit la valeur À JOUR : 3
 *                                            B: 3 >= 3 -> complet -> ROLLBACK -> 409
 *
 * Sans verrou, A et B liraient tous les deux 2 et inscriraient chacun quelqu'un : 4 inscrits pour 3 places.
 *
 * Ticket 2 : événement payant -> inscription « en attente de paiement » (qui compte dans la jauge),
 * puis création de la page Stripe Checkout APRÈS le COMMIT : on ne garde jamais le verrou pendant
 * un appel réseau. Si Stripe est injoignable, la place est rendue et l'utilisateur reçoit un 503 lisible.
 *
 * Ticket 3 : événement gratuit -> billet demandé au worker APRÈS le COMMIT (le PDF et le mail ne
 * ralentissent pas la requête). Événement payant : c'est le webhook Stripe qui le demandera.
 */
final class RegistrationProcessor implements ProcessorInterface
{
    /**
     * Délai pour payer. Stripe impose une expiration de session entre 30 min et 24 h :
     * 35 min = le minimum + une marge (horloges, temps de la requête). Une place n'est bloquée
     * que le temps raisonnable d'un paiement, puis rendue (webhook checkout.session.expired
     * ou, à défaut, purge à la prochaine inscription).
     */
    public const PAYMENT_DELAY = '+35 minutes';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly SeatManager $seats,
        private readonly PaymentGateway $payments,
        private readonly LoggerInterface $logger,
        private readonly TicketRequester $tickets,
    ) {
    }

    /**
     * @param Registration $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Registration
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);
        $event = $data->getEvent();
        \assert($event instanceof Event);

        try {
            $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($data, $user, $event): void {
                // SELECT ... FOR UPDATE : relit l'événement depuis la base ET le verrouille jusqu'au COMMIT.
                // (refresh et pas find : l'événement est déjà en mémoire, find ne le relirait pas.)
                $em->refresh($event, LockMode::PESSIMISTIC_WRITE);

                if ($event->getStartsAt() <= new \DateTimeImmutable()) {
                    throw new UnprocessableEntityHttpException('Cet événement est déjà passé : les inscriptions sont closes.');
                }

                // Ticket 2 : les paiements abandonnés rendent leur place avant qu'on compte les places restantes.
                $this->seats->purgeAbandonedPayments($event);

                if (null !== $em->getRepository(Registration::class)->findOneBy(['user' => $user, 'event' => $event])) {
                    throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
                }

                if ($event->getRemainingPlaces() <= 0) {
                    throw new ConflictHttpException('Complet : il ne reste plus aucune place pour cet événement.');
                }

                $data->setUser($user);
                if (!$event->isFree()) {
                    $data->awaitPayment(new \DateTimeImmutable(self::PAYMENT_DELAY));
                }
                $event->incrementRegisteredCount();
                $em->persist($data); // wrapInTransaction fait le flush puis le COMMIT
            });
        } catch (UniqueConstraintViolationException) {
            // Filet de sécurité : la contrainte d'unicité (user, event) de la base a bloqué un doublon.
            throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
        }

        if ($data->isPendingPayment()) {
            $this->startCheckout($data);
        } else {
            // RabbitMQ injoignable : l'inscription reste valide, voir TicketRequester.
            $this->tickets->request($data);
        }

        return $data;
    }

    /** Hors transaction et hors verrou : l'appel à Stripe peut prendre quelques secondes. */
    private function startCheckout(Registration $registration): void
    {
        try {
            $session = $this->payments->createCheckout($registration);
        } catch (PaymentUnavailableException $e) {
            $this->logger->error('Paiement indisponible, place rendue', ['registration' => $registration->getId(), 'exception' => $e]);
            // État cohérent : pas de place bloquée par une inscription qui ne pourra jamais être payée.
            $this->seats->release($registration);

            throw new ServiceUnavailableHttpException(60, 'Le paiement en ligne est momentanément indisponible. Votre place n\'a pas été réservée : réessayez dans quelques minutes.', $e);
        }

        $registration->attachCheckout($session->id, $session->url);
        $this->em->flush();
    }
}
