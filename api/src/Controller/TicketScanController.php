<?php

namespace App\Controller;

use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Ticket 4A : POST /api/tickets/{uuid}/scan, contrôle d'un billet à l'entrée (QR code = UUID du billet).
 *
 *   200 {"status": "valid", "event": "...", "participant": "...", "scannedAt": "..."}
 *   409 {"status": "already_used", "firstScanAt": "2026-12-12T19:02:11+00:00", ...}
 *   404 {"status": "unknown"}   billet inexistant, UUID mal formé, inscription non confirmée
 *
 * Un billet n'est validé qu'UNE fois, même avec deux scanners simultanés, grâce à un UPDATE conditionnel :
 *   UPDATE ticket SET used_at = :now, used_by = :scanner WHERE id = :id AND used_at IS NULL
 * puis on regarde le nombre de lignes modifiées : 1 = c'est nous qui l'avons validé, 0 = déjà utilisé.
 *
 * Déroulé SQL (PostgreSQL), deux bénévoles A et B scannent le même billet au même instant :
 *   A: UPDATE ticket SET used_at = '19:02:11' WHERE id = 'X' AND used_at IS NULL
 *      -> la ligne correspond, A pose un verrou d'écriture sur la ligne et la modifie
 *                                     B: UPDATE ... WHERE id = 'X' AND used_at IS NULL
 *                                        -> la ligne est verrouillée par A : B ATTEND
 *   A: COMMIT (fin de l'instruction, auto-commit) -> 1 ligne modifiée -> 200 « valid »
 *                                     B: obtient le verrou, PostgreSQL RÉÉVALUE le WHERE sur la version
 *                                        à jour de la ligne : used_at n'est plus NULL -> 0 ligne
 *                                     B: relit used_at -> 409 « already_used » (premier scan à 19:02:11)
 *
 * Pas de SELECT puis UPDATE séparés (le « lire, vérifier, écrire » laisserait A et B lire tous deux
 * used_at = NULL) : la vérification et l'écriture sont une seule instruction atomique.
 *
 * Sur SQLite (tests, branche sqlite) : la base entière n'accepte qu'un écrivain à la fois (verrou au niveau
 * du fichier). Les deux UPDATE sont donc exécutés l'un APRÈS l'autre : le second voit used_at déjà rempli
 * et ne modifie aucune ligne. Le résultat est le même, sans verrou de ligne.
 */
#[AsController]
final class TicketScanController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/tickets/{uuid}/scan', name: 'ticket_scan', methods: ['POST'])]
    #[IsGranted('ROLE_SCANNER')]
    public function __invoke(string $uuid): JsonResponse
    {
        // UUID mal formé (QR code d'un autre site, saisie manuelle erronée) : « inconnu », jamais une 500.
        if (!Uuid::isValid($uuid)) {
            return $this->unknown();
        }
        $id = Uuid::fromString($uuid);

        $ticket = $this->em->find(Ticket::class, $id);
        // Seuls les billets d'une inscription confirmée (gratuite) ou payée ouvrent la porte.
        if (null === $ticket || !$ticket->getRegistration()->isConfirmed()) {
            return $this->unknown();
        }

        $scanner = $this->security->getUser();
        \assert($scanner instanceof User);
        $now = new \DateTimeImmutable();

        $updated = $this->em->createQuery(
            'UPDATE '.Ticket::class.' t SET t.usedAt = :now, t.usedBy = :scanner WHERE t.id = :id AND t.usedAt IS NULL'
        )
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setParameter('scanner', $scanner->getUserIdentifier())
            ->setParameter('id', $id, UuidType::NAME)
            ->execute();

        $registration = $ticket->getRegistration();
        $details = [
            'event' => $registration->getEvent()?->getTitle(),
            'participant' => $registration->getUser()?->getUserIdentifier(),
        ];

        if (1 === $updated) {
            return new JsonResponse(['status' => 'valid', ...$details, 'scannedAt' => $now->format(\DATE_ATOM)]);
        }

        // 0 ligne : quelqu'un l'a validé avant nous. On relit l'heure du premier scan EN BASE
        // (requête scalaire : l'entité $ticket chargée plus haut est périmée).
        $first = $this->em->createQuery('SELECT t.usedAt, t.usedBy FROM '.Ticket::class.' t WHERE t.id = :id')
            ->setParameter('id', $id, UuidType::NAME)
            ->getOneOrNullResult();
        if (null === $first || null === $first['usedAt']) {
            // Billet supprimé entre-temps (inscription annulée) : il n'ouvre plus la porte.
            return $this->unknown();
        }

        return new JsonResponse([
            'status' => 'already_used',
            'firstScanAt' => $first['usedAt']->format(\DATE_ATOM),
            'firstScanBy' => $first['usedBy'],
            ...$details,
        ], Response::HTTP_CONFLICT);
    }

    private function unknown(): JsonResponse
    {
        return new JsonResponse(['status' => 'unknown'], Response::HTTP_NOT_FOUND);
    }
}
