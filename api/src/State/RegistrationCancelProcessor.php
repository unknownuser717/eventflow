<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * DELETE /api/registrations/{id} : annulation, qui libère la place.
 * Même verrou que l'inscription : le compteur n'est jamais modifié sans lui.
 * (La vérification « c'est bien MON inscription » est faite avant, par l'attribut security de l'opération.).
 */
final class RegistrationCancelProcessor implements ProcessorInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @param Registration $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($data): void {
            $event = $data->getEvent();
            \assert($event instanceof Event);

            $em->refresh($event, LockMode::PESSIMISTIC_WRITE);
            $event->decrementRegisteredCount();
            $em->remove($data);
        });

        return null;
    }
}
