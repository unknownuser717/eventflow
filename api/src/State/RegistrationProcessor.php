<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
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
 */
final class RegistrationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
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
            return $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($data, $user, $event): Registration {
                // SELECT ... FOR UPDATE : relit l'événement depuis la base ET le verrouille jusqu'au COMMIT.
                // (refresh et pas find : l'événement est déjà en mémoire, find ne le relirait pas.)
                $em->refresh($event, LockMode::PESSIMISTIC_WRITE);

                if ($event->getStartsAt() <= new \DateTimeImmutable()) {
                    throw new UnprocessableEntityHttpException('Cet événement est déjà passé : les inscriptions sont closes.');
                }

                if (null !== $em->getRepository(Registration::class)->findOneBy(['user' => $user, 'event' => $event])) {
                    throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
                }

                if ($event->getRemainingPlaces() <= 0) {
                    throw new ConflictHttpException('Complet : il ne reste plus aucune place pour cet événement.');
                }

                $data->setUser($user);
                $event->incrementRegisteredCount();
                $em->persist($data);

                return $data; // wrapInTransaction fait le flush puis le COMMIT
            });
        } catch (UniqueConstraintViolationException) {
            // Filet de sécurité : la contrainte d'unicité (user, event) de la base a bloqué un doublon.
            throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
        }
    }
}
